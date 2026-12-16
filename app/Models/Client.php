<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'contact_person', 'email', 'phone', 'pricing_tier_id', 'payment_terms', 'term_days', 'terms', 'notes', 'is_active',
    ];

    public function pricingTier(): BelongsTo
    {
        return $this->belongsTo(PricingTier::class);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'term_days' => 'integer'];
    }

    /** Delivery / pickup locations, default first. */
    public function addresses(): HasMany
    {
        return $this->hasMany(ClientAddress::class)->orderByDesc('is_default')->orderBy('label');
    }

    public function defaultAddress(): HasOne
    {
        return $this->hasOne(ClientAddress::class)->where('is_default', true);
    }

    /**
     * Replace the client's addresses with the submitted rows.
     * Rows with an id are updated, rows without are created, missing ones are deleted.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     */
    public function syncAddresses(array $rows, int|string|null $defaultKey): void
    {
        $rows = array_filter($rows, fn ($row) => filled($row['label'] ?? null) || filled($row['address'] ?? null));

        if ($rows && ($defaultKey === null || ! array_key_exists($defaultKey, $rows))) {
            $defaultKey = array_key_first($rows); // always keep one default
        }

        $keepIds = [];

        foreach ($rows as $key => $row) {
            $attributes = [
                'label' => $row['label'],
                'address' => $row['address'],
                'contact_person' => $row['contact_person'] ?? null,
                'phone' => $row['phone'] ?? null,
                'is_default' => (string) $key === (string) $defaultKey,
            ];

            $address = filled($row['id'] ?? null)
                ? $this->addresses()->whereKey($row['id'])->first()
                : null;

            if ($address) {
                $address->update($attributes);
            } else {
                $address = $this->addresses()->create($attributes);
            }

            $keepIds[] = $address->id;
        }

        $this->addresses()->whereNotIn('id', $keepIds)->delete();
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Default credit term for new clients, in days. */
    public const DEFAULT_TERM_DAYS = 30;

    public function termLabel(): string
    {
        return $this->term_days > 0 ? "{$this->term_days} days" : 'Due on start date';
    }

    /**
     * Sets billed, paid, balance and overdue on each client (accepted bookings only).
     * One grouped query for the clients on screen; quotations.amount_paid keeps it index-only.
     *
     * @param  iterable<Client>  $clients
     */
    public static function attachBalances(iterable $clients): void
    {
        $clients = collect($clients instanceof \Illuminate\Pagination\AbstractPaginator ? $clients->items() : $clients);
        if ($clients->isEmpty()) {
            return;
        }

        $rows = Quotation::query()
            ->whereIn('client_id', $clients->pluck('id'))
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->selectRaw('client_id, COALESCE(SUM(total), 0) AS billed, COALESCE(SUM(amount_paid), 0) AS paid')
            ->selectRaw('COALESCE(SUM(CASE WHEN total > amount_paid THEN total - amount_paid ELSE 0 END), 0) AS balance')
            ->selectRaw('COALESCE(SUM(CASE WHEN total > amount_paid AND due_date < ? THEN total - amount_paid ELSE 0 END), 0) AS overdue', [today()->toDateString()])
            ->groupBy('client_id')
            ->toBase()->get()->keyBy('client_id');

        foreach ($clients as $client) {
            $row = $rows[$client->id] ?? null;
            foreach (['billed', 'paid', 'balance', 'overdue'] as $field) {
                $client->setAttribute($field, (float) ($row->{$field} ?? 0));
            }
        }
    }

    /** Only clients that owe money (balance) or are past due (overdue). */
    public function scopeOwing(Builder $query, bool $overdueOnly = false): void
    {
        $query->whereExists(fn ($q) => $q->from('quotations')
            ->whereColumn('quotations.client_id', 'clients.id')
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->whereNull('quotations.deleted_at')
            ->whereColumn('total', '>', 'amount_paid')
            ->when($overdueOnly, fn ($q) => $q->where('due_date', '<', today()->toDateString())));
    }

    public function productPrices(): HasMany
    {
        return $this->hasMany(ClientProductPrice::class);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q) => $q->where(fn ($q) => $q
            ->where('name', 'like', "%{$term}%")
            ->orWhere('contact_person', 'like', "%{$term}%")
            ->orWhere('email', 'like', "%{$term}%")
            ->orWhere('phone', 'like', "%{$term}%")
            ->orWhereHas('addresses', fn ($q) => $q
                ->where('address', 'like', "%{$term}%")
                ->orWhere('label', 'like', "%{$term}%"))));
    }

    /** Final daily price for a product. See priceBreakdown() for the rule order. */
    public function priceFor(Product $product): float
    {
        return $this->priceBreakdown($product)['price'];
    }

    /**
     * Daily price and where it came from:
     *   1. client's special price for this product   (source: special)
     *   2. client's pricing tier rule (active tiers)  (source: tier)
     *   3. product base price                         (source: base)
     *
     * @return array{price: float, source: string, tier_price: float|null}
     */
    public function priceBreakdown(Product $product): array
    {
        $tier = $this->pricingTier?->is_active ? $this->pricingTier : null;
        $tierPrice = $tier?->apply($product->base_price);

        $special = $this->productPrices->firstWhere('product_id', $product->id)?->price;

        return match (true) {
            $special !== null => ['price' => (float) $special, 'source' => 'special', 'tier_price' => $tierPrice],
            $tierPrice !== null => ['price' => $tierPrice, 'source' => 'tier', 'tier_price' => $tierPrice],
            default => ['price' => (float) $product->base_price, 'source' => 'base', 'tier_price' => null],
        };
    }
}
