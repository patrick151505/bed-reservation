<?php

namespace App\Services;

use App\Models\Quotation;
use App\Models\QuotationActivity;

/**
 * Records what happened to a quotation and, for edits, exactly what changed (before → after).
 */
class QuotationHistory
{
    /**
     * Flat, human-readable picture of a quotation used to compare before/after an edit.
     *
     * @return array<string, string>
     */
    public function snapshot(Quotation $quotation): array
    {
        $quotation->loadMissing(['client', 'items', 'addons']);
        $date = fn ($d) => $d?->format('M d, Y') ?? '—';

        $fields = [
            'Client' => $quotation->client?->name ?? '—',
            'Delivery address' => $quotation->delivery_address ?: '—',
            'Start date' => $date($quotation->start_date),
            'End date' => $date($quotation->end_date),
            'Valid until' => $date($quotation->valid_until),
            'Discount' => money($quotation->discount),
            'VAT %' => rtrim(rtrim(number_format((float) $quotation->tax_rate, 2), '0'), '.').'%',
            'Payment terms' => $quotation->payment_terms ?: '—',
            'Terms & conditions' => $quotation->terms ?: '—',
            'Notes' => $quotation->notes ?: '—',
        ];

        foreach ($quotation->items as $item) {
            $fields["Bed: {$item->product_name}"] = number_format($item->quantity).' × '.money($item->unit_price).'/day';
        }

        foreach ($quotation->addons as $addon) {
            $per = $addon->charge_type === 'per_day' ? '/day' : '';
            $fields["Add-on: {$addon->name}"] = number_format($addon->quantity).' × '.money($addon->unit_price).$per;
        }

        $fields['Total'] = money($quotation->total);

        return $fields;
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     * @return list<array{field: string, before: string, after: string}>
     */
    public function diff(array $before, array $after): array
    {
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $old = $before[$field] ?? 'Not included';
            $new = $after[$field] ?? 'Removed';

            if ($old !== $new) {
                $changes[] = ['field' => $field, 'before' => $old, 'after' => $new];
            }
        }

        // Keep Total last so the money impact is easy to spot.
        usort($changes, fn ($a, $b) => ($a['field'] === 'Total') <=> ($b['field'] === 'Total'));

        return $changes;
    }

    /** @param  list<array{field: string, before: string, after: string}>|null  $changes */
    public function log(Quotation $quotation, string $event, string $description, ?int $userId, ?array $changes = null): QuotationActivity
    {
        return $quotation->activities()->create([
            'user_id' => $userId,
            'event' => $event,
            'description' => $description,
            'changes' => $changes ?: null,
        ]);
    }
}
