<?php

namespace App\Http\Controllers;

use App\Models\BedMovementItem;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Warehouse;
use App\Services\BedTracking;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Where every bed is right now: in which warehouse, or at which client. */
class LocationController extends Controller
{
    public function __construct(private readonly BedTracking $tracking) {}

    public function index(Request $request): View
    {
        $products = Product::orderBy('name')->get(['id', 'name', 'sku', 'total_quantity', 'maintenance_quantity', 'is_active']);
        $productId = $request->integer('product') ?: null;
        $productIds = $productId ? [$productId] : $products->pluck('id')->all();

        // Warehouses with their stock of the chosen products.
        $warehouses = Warehouse::orderByDesc('is_default')->orderBy('name')
            ->with(['stocks' => fn ($q) => $q->whereIn('product_id', $productIds)->where('quantity', '>', 0)->with('product:id,name')])
            ->get()
            ->filter(fn (Warehouse $w) => $w->is_active || $w->stocks->isNotEmpty());

        // Beds out at clients: one row per booking, with how long they have been parked there.
        $out = BedMovementItem::outstanding($productIds);
        $bookings = Quotation::withTrashed()->with(['client:id,name,phone', 'movements' => fn ($q) => $q->where('type', 'delivery')])
            ->whereIn('id', $out->pluck('quotation_id')->unique())->get()
            ->map(function (Quotation $q) use ($out, $products) {
                $beds = $out->where('quotation_id', $q->id)
                    ->map(fn ($row) => ['product' => $products->firstWhere('id', $row->product_id)?->name, 'qty' => $row->outstanding])->values();
                $since = $q->movements->min('moved_at');

                return [
                    'quotation' => $q,
                    'beds' => $beds,
                    'total' => $beds->sum('qty'),
                    'since' => $since,
                    'days_parked' => $since ? (int) $since->copy()->startOfDay()->diffInDays(today()) : 0,
                    'overdue' => $q->end_date->lt(today()),
                    'days_overdue' => $q->end_date->lt(today()) ? (int) $q->end_date->diffInDays(today()) : 0,
                    'days_left' => $q->end_date->lt(today()) ? 0 : (int) today()->diffInDays($q->end_date),
                ];
            });

        // Grouped by hotel / client.
        $search = $request->string('search')->trim()->lower()->value();
        $sort = in_array($request->sort, ['overdue', 'longest', 'beds', 'name'], true) ? $request->sort : 'overdue';
        $hotels = $bookings->groupBy(fn ($row) => $row['quotation']->client_id)
            ->map(fn ($rows) => [
                'client' => $rows->first()['quotation']->client,
                'bookings' => $rows->sortByDesc('days_parked')->values(),
                'total' => $rows->sum('total'),
                'overdue_beds' => $rows->where('overdue', true)->sum('total'),
                'max_overdue' => $rows->max('days_overdue'),
                'longest' => $rows->max('days_parked'),
                'since' => $rows->min('since'),
                'beds' => $rows->flatMap->beds->groupBy('product')->map->sum('qty'),
            ])
            ->when($search !== '', fn ($c) => $c->filter(fn ($h) => str_contains(mb_strtolower($h['client']?->name ?? ''), $search)))
            ->when($request->boolean('overdue'), fn ($c) => $c->filter(fn ($h) => $h['overdue_beds'] > 0))
            ->sortBy(fn ($h) => match ($sort) {
                'longest' => -$h['longest'],
                'beds' => -$h['total'],
                'name' => mb_strtolower($h['client']?->name ?? ''),
                default => [$h['overdue_beds'] > 0 ? 0 : 1, -$h['max_overdue'], -$h['longest']],
            })
            ->values();

        // Every bed type: how many in each warehouse, in repair, at hotels.
        $outByProduct = $out->groupBy('product_id')->map->sum('outstanding');
        $fleet = $products->whereIn('id', $productIds)->map(function (Product $p) use ($warehouses, $outByProduct) {
            $stocks = $warehouses->flatMap->stocks->where('product_id', $p->id);
            $atHotels = (int) ($outByProduct[$p->id] ?? 0);
            $inWarehouses = (int) $stocks->sum(fn ($s) => $s->goodQuantity());
            $repair = (int) $stocks->sum('maintenance_quantity');

            return [
                'product' => $p,
                'per_warehouse' => $stocks->mapWithKeys(fn ($s) => [$s->warehouse_id => $s->goodQuantity()]),
                'warehouses' => $inWarehouses,
                'repair' => $repair,
                'at_hotels' => $atHotels,
                'total' => $inWarehouses + $repair + $atHotels,
            ];
        })->filter(fn ($row) => $row['total'] > 0)->values();

        // Bookings due to go out within a week (or late) that still have beds to dispatch.
        $toDeliver = Quotation::with('client:id,name', 'items', 'movements.items')
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('start_date', '<', today()->addDays(8)->toDateString())
            ->where('end_date', '>=', today()->subDays(30)->toDateString())
            ->when($productId, fn ($q) => $q->whereHas('items', fn ($i) => $i->where('product_id', $productId)))
            ->orderBy('start_date')->get()
            ->map(fn (Quotation $q) => ['quotation' => $q, 'status' => $this->tracking->status($q)])
            ->filter(fn ($row) => $row['status']['to_deliver'] > 0)
            ->values();

        $stocks = $warehouses->flatMap->stocks;
        $summary = [
            'good' => $stocks->sum(fn ($s) => $s->goodQuantity()),
            'maintenance' => $stocks->sum('maintenance_quantity'),
            'at_clients' => $bookings->sum('total'),
            'overdue' => $bookings->where('overdue', true)->sum('total'),
            'bookings_out' => $bookings->count(),
            'hotels' => $bookings->pluck('quotation.client_id')->unique()->count(),
            'avg_days' => $bookings->sum('total') > 0 ? round($bookings->sum(fn ($b) => $b['days_parked'] * $b['total']) / $bookings->sum('total'), 1) : 0,
        ];

        $hotels = \App\Support\Pagination::collection($hotels, \App\Support\Pagination::perPage(10));

        return view('locations.index', compact('products', 'productId', 'warehouses', 'hotels', 'fleet', 'toDeliver', 'summary', 'sort', 'search'));
    }
}
