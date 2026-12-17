<?php

namespace App\Services;

use App\Models\Addon;
use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use Illuminate\Support\Facades\DB;

/**
 * Builds quotation lines and totals on the server (never trusts totals from the browser).
 */
class QuotationCalculator
{
    /**
     * @param  array<string, mixed>  $data  validated form data
     */
    public function save(Quotation $quotation, array $data, int $userId): Quotation
    {
        return DB::transaction(function () use ($quotation, $data, $userId) {
            $client = Client::with(['productPrices', 'pricingTier', 'addresses'])->findOrFail($data['client_id']);
            $days = Quotation::daysBetween($data['start_date'], $data['end_date']);

            $address = $client->addresses->firstWhere('id', (int) ($data['client_address_id'] ?? 0));

            // "New address" with "Save to client" ticked: add it to the client's address book and use it.
            if (! $address && ! empty($data['save_address']) && filled($data['delivery_address'] ?? null)) {
                $address = $client->addresses()->create([
                    'label' => filled($data['new_address_label'] ?? null)
                        ? $data['new_address_label']
                        : 'Address '.($client->addresses->count() + 1),
                    'address' => trim($data['delivery_address']),
                    'contact_person' => $data['new_address_contact'] ?? null,
                    'phone' => $data['new_address_phone'] ?? null,
                    'is_default' => $client->addresses->isEmpty(),
                ]);
            }

            $quotation->fill([
                'client_id' => $client->id,
                'client_address_id' => $address?->id,
                'delivery_address' => $data['delivery_address'] ?? $address?->address,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'days' => $days,
                'valid_until' => $data['valid_until'] ?? null,
                'discount' => $data['discount'] ?? 0,
                'tax_rate' => $data['tax_rate'] ?? 0,
                'notes' => $data['notes'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'terms' => $data['terms'] ?? null,
            ]);

            if (! $quotation->exists) {
                $quotation->assignNumber();
                $quotation->status = 'draft';
                $quotation->created_by = $userId;
            }

            $quotation->save();

            // Bed lines
            $products = Product::whereIn('id', collect($data['items'])->pluck('product_id'))->get()->keyBy('id');
            $quotation->items()->delete();

            foreach ($data['items'] as $row) {
                $product = $products[$row['product_id']];
                $calc = $client->priceBreakdown($product);
                $submitted = isset($row['unit_price']) && $row['unit_price'] !== '' ? round((float) $row['unit_price'], 2) : null;
                $manual = $submitted !== null && abs($submitted - $calc['price']) > 0.004;
                $price = $manual ? $submitted : $calc['price'];

                $quotation->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => (int) $row['quantity'],
                    'unit_price' => $price,
                    'price_source' => $manual ? 'manual' : $calc['source'],
                    'line_total' => round($price * (int) $row['quantity'] * $days, 2),
                ]);
            }

            // Add-on / fee lines
            $catalog = Addon::whereIn('id', collect($data['addons'] ?? [])->pluck('addon_id')->filter())->get()->keyBy('id');
            $quotation->addons()->delete();

            foreach ($data['addons'] ?? [] as $row) {
                $addon = $catalog->get((int) ($row['addon_id'] ?? 0));
                $chargeType = in_array($row['charge_type'] ?? null, ['flat', 'per_day'], true)
                    ? $row['charge_type']
                    : ($addon?->charge_type ?? 'flat');
                $price = round((float) $row['unit_price'], 2);
                $qty = (int) $row['quantity'];

                $quotation->addons()->create([
                    'addon_id' => $addon?->id,
                    'name' => $row['name'] ?: $addon?->name,
                    'charge_type' => $chargeType,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'line_total' => round($price * $qty * ($chargeType === 'per_day' ? $days : 1), 2),
                ]);
            }

            return $this->recalculate($quotation);
        });
    }

    public function recalculate(Quotation $quotation): Quotation
    {
        $quotation->load(['items', 'addons']);

        $items = round((float) $quotation->items->sum('line_total'), 2);
        $addons = round((float) $quotation->addons->sum('line_total'), 2);
        $discount = min((float) $quotation->discount, $items + $addons);
        $taxable = $items + $addons - $discount;
        $tax = round($taxable * (float) $quotation->tax_rate / 100, 2);

        $quotation->forceFill([
            'items_total' => $items,
            'addons_total' => $addons,
            'discount' => $discount,
            'tax_amount' => $tax,
            'total' => round($taxable + $tax, 2),
        ])->save();

        return $quotation;
    }
}
