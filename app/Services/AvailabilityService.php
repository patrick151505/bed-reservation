<?php

namespace App\Services;

use App\Models\BedMovementItem;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How many beds of a product are free for a date range.
 *
 * A booking blocks beds from its start date until end date + the product's buffer days.
 * Beds still at a client after that (return overdue) keep blocking every day until the return is recorded.
 * A new request is checked over [start, end + buffer] too, and the busiest day decides
 * availability (two bookings that don't overlap each other don't add up).
 */
class AvailabilityService
{
    /**
     * @param  int|list<int>|null  $exclude  quotation id(s) to ignore (the one being edited, and the one it revises)
     * @return Collection<int, array{product_id:int, rentable:int, booked:int, available:int, peak_date:?string}>
     */
    public function check(iterable $productIds, Carbon|string $start, Carbon|string $end, int|array|null $exclude = null): Collection
    {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();
        $products = Product::whereIn('id', collect($productIds)->unique()->all())->get()->keyBy('id');

        if ($products->isEmpty()) {
            return collect();
        }

        $maxBuffer = (int) $products->max('buffer_days');
        $usage = $this->usage($products, $start, $end->copy()->addDays($maxBuffer), array_filter((array) $exclude), withOpen: false);

        return $products->map(function (Product $product) use ($usage, $start, $end) {
            $peak = 0;
            $peakDate = null;

            for ($day = $start->copy(); $day->lte($end->copy()->addDays($product->buffer_days)); $day->addDay()) {
                $used = $usage($product, $day);
                $qty = $used['booked'] + $used['buffer'] + $used['overdue'];

                if ($qty > $peak) {
                    $peak = $qty;
                    $peakDate = $day->toDateString();
                }
            }

            $rentable = $product->rentableQuantity();

            return [
                'product_id' => $product->id,
                'rentable' => $rentable,
                'booked' => $peak,
                'available' => max(0, $rentable - $peak),
                'peak_date' => $peakDate,
            ];
        });
    }

    /**
     * Day-by-day picture for the availability calendar.
     *
     * Per product and day: beds out on a booking, beds resting in their buffer days, beds not returned
     * after their due date (overdue), beds asked for by open quotations (draft/sent, not expired: not booked yet)
     * and what is free.
     *
     * @param  Collection<int, Product>  $products
     * @return array{days: list<Carbon>, rows: Collection, entries: array<int, array<string, list<array>>>}
     */
    public function calendar(Collection $products, Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $days = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $days[] = $day->copy();
        }

        $usage = $this->usage($products, $from, $to, [], withOpen: true);
        $entries = [];

        $rows = $products->map(function (Product $product) use ($days, $usage, &$entries) {
            $rentable = $product->rentableQuantity();
            $cells = [];

            foreach ($days as $day) {
                $date = $day->toDateString();
                $used = $usage($product, $day, withEntries: true);
                if ($used['entries']) {
                    $entries[$product->id][$date] = $used['entries'];
                }
                unset($used['entries']);

                $cells[$date] = $used + ['free' => $rentable - $used['booked'] - $used['buffer'] - $used['overdue']]; // negative = overbooked
            }

            $lowest = collect($cells)->sortBy('free')->keys()->first();

            return [
                'product' => $product,
                'rentable' => $rentable,
                'cells' => $cells,
                'min_free' => $lowest ? $cells[$lowest]['free'] : $rentable,
                'min_date' => $lowest,
            ];
        })->values();

        return ['days' => $days, 'rows' => $rows, 'entries' => $entries];
    }

    /**
     * Loads everything that can hold beds between $from and $to and returns a function
     * that tells, for a product and a day, how many beds are booked / in buffer / overdue / asked for.
     *
     * @return \Closure(Product, Carbon, bool=): array{booked:int, buffer:int, overdue:int, pending:int, entries?:list<array>}
     */
    private function usage(Collection $products, Carbon $from, Carbon $to, array $exclude, bool $withOpen): \Closure
    {
        $maxBuffer = (int) $products->max('buffer_days');

        // Find the overlapping quotations first (uses the status + start_date + end_date index),
        // then load only their lines. Plain date comparisons (no DATE()) so indexes are used:
        // "<= day" is written "< next day" because some drivers store dates with a time part.
        $statuses = $withOpen ? [...Quotation::BOOKED_STATUSES, ...Quotation::OPEN_STATUSES] : Quotation::BOOKED_STATUSES;
        $quotationIds = Quotation::query()
            ->whereIn('status', $statuses)
            ->where('start_date', '<', $to->copy()->addDay()->toDateString())
            ->where('end_date', '>=', $from->copy()->subDays($maxBuffer)->toDateString())
            ->when($exclude, fn ($q) => $q->whereNotIn('id', $exclude))
            ->when($withOpen, fn ($q) => $q->where(fn ($q) => $q
                ->whereIn('status', Quotation::BOOKED_STATUSES)
                ->orWhere(fn ($q) => $q
                    ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', today()->toDateString()))
                    // A revision of a booking is already counted through the booking it revises.
                    ->where(fn ($q) => $q->whereNull('parent_id')->orWhereDoesntHave('parent', fn ($p) => $p->whereIn('status', Quotation::BOOKED_STATUSES))))))
            ->pluck('id');

        $lines = $quotationIds->isEmpty() ? collect() : $quotationIds->chunk(5000)->flatMap(fn ($ids) => QuotationItem::query()
            ->whereIn('quotation_id', $ids->all())
            ->whereIn('product_id', $products->pluck('id'))
            ->with('quotation:id,quote_no,client_id,status,start_date,end_date', 'quotation.client:id,name')
            ->get())
            ->groupBy('product_id');

        // Beds still at a client after the booking ended.
        $outstanding = BedMovementItem::outstanding($products->pluck('id'));
        $late = Quotation::with('client:id,name')
            ->whereIn('id', $outstanding->pluck('quotation_id')->unique())
            ->when($exclude, fn ($q) => $q->whereNotIn('id', $exclude))
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('end_date', '<', today()->toDateString())
            ->get()->keyBy('id');
        $overdue = $outstanding->filter(fn ($row) => $late->has($row->quotation_id))
            ->map(fn ($row) => ['product_id' => $row->product_id, 'outstanding' => $row->outstanding, 'quotation' => $late[$row->quotation_id]])
            ->groupBy('product_id');

        $entry = fn (string $kind, Quotation $q, int $qty) => [
            'kind' => $kind,
            'quote_no' => $q->quote_no,
            'client' => $q->client?->name,
            'qty' => $qty,
            'dates' => $q->start_date->format('M j').' – '.$q->end_date->format('M j, Y'),
            'url' => route('quotations.show', $q->id),
        ];

        return function (Product $product, Carbon $day, bool $withEntries = false) use ($lines, $overdue, $entry): array {
            $buffer = (int) $product->buffer_days;
            $used = ['booked' => 0, 'buffer' => 0, 'overdue' => 0, 'pending' => 0];
            $entries = [];

            foreach ($lines->get($product->id, []) as $line) {
                $q = $line->quotation;
                $booked = in_array($q->status, Quotation::BOOKED_STATUSES, true);
                $kind = match (true) {
                    $day->between($q->start_date, $q->end_date) => $booked ? 'booked' : 'pending',
                    $booked && $buffer > 0 && $day->gt($q->end_date) && $day->lte($q->end_date->copy()->addDays($buffer)) => 'buffer',
                    default => null,
                };
                if ($kind) {
                    $used[$kind] += $line->quantity;
                    $withEntries && $entries[] = $entry($kind, $q, (int) $line->quantity);
                }
            }

            foreach ($overdue->get($product->id, []) as $row) {
                if ($day->gt($row['quotation']->end_date->copy()->addDays($buffer))) {
                    $used['overdue'] += $row['outstanding'];
                    $withEntries && $entries[] = $entry('overdue', $row['quotation'], $row['outstanding']);
                }
            }

            return $withEntries ? $used + ['entries' => $entries] : $used;
        };
    }

    /**
     * Lines of a quotation that need more beds than are free.
     *
     * @return Collection<int, array{product:string, requested:int, available:int, short:int}>
     */
    public function shortages(Quotation $quotation): Collection
    {
        $requested = $quotation->items->groupBy('product_id')->map->sum('quantity');
        $availability = $this->check($requested->keys(), $quotation->start_date, $quotation->end_date, $quotation->availabilityExclusions());

        return $requested
            ->map(fn ($qty, $productId) => [
                'product' => $quotation->items->firstWhere('product_id', $productId)->product_name,
                'requested' => (int) $qty,
                'available' => $availability[$productId]['available'] ?? 0,
                'short' => max(0, $qty - ($availability[$productId]['available'] ?? 0)),
            ])
            ->filter(fn ($row) => $row['short'] > 0)
            ->values();
    }
}
