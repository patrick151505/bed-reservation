<?php

namespace App\Http\Controllers;

use App\Models\BedMovementItem;
use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\StockAdjustment;
use App\Services\AvailabilityService;
use App\Services\BedTracking;
use App\Services\Notifications;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly BedTracking $tracking,
        private readonly Notifications $notifications,
    ) {}

    public function __invoke(Request $request): View
    {
        $today = today();
        $products = Product::active()->orderBy('name')->get();
        $rentable = $products->sum(fn (Product $p) => $p->rentableQuantity());

        // Booked revenue counts accepted bookings by the month their rental starts.
        $booked = fn () => Quotation::whereIn('status', Quotation::BOOKED_STATUSES);
        $monthRevenue = fn (Carbon $month) => (float) $booked()
            ->where('start_date', '>=', $month->copy()->startOfMonth()->toDateString())
            ->where('start_date', '<', $month->copy()->startOfMonth()->addMonth()->toDateString())->sum('total');
        $thisMonth = $monthRevenue($today);
        $lastMonth = $monthRevenue($today->copy()->subMonthNoOverflow());

        // Beds physically out right now, and which of them are overdue.
        $outstanding = BedMovementItem::outstanding();
        $overdueIds = Quotation::whereIn('id', $outstanding->pluck('quotation_id')->unique())
            ->whereIn('status', Quotation::BOOKED_STATUSES)->where('end_date', '<', $today->toDateString())->pluck('id');
        $bedsOut = (int) $outstanding->sum('outstanding');

        // Quote outcomes, last 90 days (original quotes only: revisions would count twice).
        // Counted in SQL so it stays fast however many quotes there are.
        $outcomes = Quotation::whereNull('parent_id')->where('created_at', '>=', $today->copy()->subDays(90))
            ->selectRaw('SUM(CASE WHEN accepted_at IS NOT NULL THEN 1 ELSE 0 END) AS won')
            ->selectRaw("SUM(CASE WHEN accepted_at IS NULL AND status = 'rejected' THEN 1 ELSE 0 END) AS rejected")
            ->selectRaw("SUM(CASE WHEN accepted_at IS NULL AND status IN ('draft', 'sent') AND valid_until < ? THEN 1 ELSE 0 END) AS expired", [$today->toDateString()])
            ->toBase()->first();
        $outcomes = ['Won' => (int) $outcomes->won, 'Rejected' => (int) $outcomes->rejected, 'Expired' => (int) $outcomes->expired];
        $decided = ($outcomes['Won'] ?? 0) + ($outcomes['Rejected'] ?? 0) + ($outcomes['Expired'] ?? 0);

        $pipeline = Quotation::whereIn('status', Quotation::OPEN_STATUSES)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today->toDateString()));

        // Average booking value and length, one pass over the (indexed) accepted_at range.
        $wonRecent = Quotation::where('accepted_at', '>=', $today->copy()->subDays(90))
            ->selectRaw('AVG(total) AS avg_total, AVG(days) AS avg_days')->toBase()->first();

        $lost = (int) StockAdjustment::where('type', 'lost')->whereYear('created_at', $today->year)->sum('quantity')
            - (int) StockAdjustment::where('type', 'lost_undo')->whereYear('created_at', $today->year)->sum('quantity');

        $kpi = [
            'revenue_month' => $thisMonth,
            'revenue_change' => $lastMonth > 0 ? (int) round(($thisMonth - $lastMonth) / $lastMonth * 100) : null,
            'revenue_last' => $lastMonth,
            'beds_out' => $bedsOut,
            'utilization' => $rentable > 0 ? (int) round($bedsOut / $rentable * 100) : 0,
            'rentable' => $rentable,
            'active_bookings' => $booked()->where('end_date', '>=', $today->toDateString())->count(),
            'win_rate' => $decided > 0 ? (int) round(($outcomes['Won'] ?? 0) / $decided * 100) : null,
            'won' => $outcomes['Won'] ?? 0,
            'decided' => $decided,
            'pipeline_value' => (float) (clone $pipeline)->sum('total'),
            'pipeline_count' => (clone $pipeline)->count(),
            'avg_booking' => (float) $wonRecent->avg_total,
            'avg_days' => round((float) $wonRecent->avg_days, 1),
            'overdue_beds' => (int) $outstanding->whereIn('quotation_id', $overdueIds)->sum('outstanding'),
            'overdue_bookings' => $overdueIds->count(),
            'in_repair' => (int) $products->sum('maintenance_quantity'),
            'lost_year' => max(0, $lost),
            'clients' => Client::where('is_active', true)->count(),
        ] + $this->receivables($today);

        return view('dashboard', [
            'kpi' => $kpi,
            'revenueChart' => $this->revenueByMonth($today),
            'capacityChart' => $this->capacity($products, $today, $rentable),
            'topClients' => $this->topClients($today),
            'schedule' => $this->schedule($today),
            'alerts' => $this->notifications->for($request->user())->take(5),
        ]);
    }

    /** Booked revenue per month for the last 12 months. */
    private function revenueByMonth(Carbon $today): array
    {
        $from = $today->copy()->startOfMonth()->subMonths(11);
        // Totals per month in SQL ("2026-12"): stays fast with a million bookings.
        $rows = Quotation::whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('start_date', '>=', $from->toDateString())
            ->where('start_date', '<', $today->copy()->startOfMonth()->addMonth()->toDateString())
            ->selectRaw('SUBSTR(start_date, 1, 7) AS ym, SUM(total) AS total, COUNT(*) AS n')
            ->groupByRaw('SUBSTR(start_date, 1, 7)')
            ->toBase()->get()->keyBy('ym');

        return collect(range(0, 11))->map(function ($i) use ($from, $rows) {
            $month = $from->copy()->addMonths($i);
            $row = $rows[$month->format('Y-m')] ?? null;

            return ['label' => $month->format('M'), 'full' => $month->format('F Y'), 'value' => (float) ($row->total ?? 0), 'count' => (int) ($row->n ?? 0)];
        })->all();
    }

    /** Beds booked per day for the next 30 days against what can be rented. */
    private function capacity(Collection $products, Carbon $today, int $rentable): array
    {
        if ($products->isEmpty()) {
            return ['days' => [], 'capacity' => 0];
        }
        $calendar = $this->availability->calendar($products, $today, $today->copy()->addDays(29));

        $days = collect($calendar['days'])->map(function (Carbon $day) use ($calendar) {
            $key = $day->toDateString();
            $cells = $calendar['rows']->map(fn ($row) => $row['cells'][$key]);

            return [
                'label' => $day->format('M j'),
                'full' => $day->format('D, M j'),
                'value' => (int) $cells->sum(fn ($c) => $c['booked'] + $c['buffer'] + $c['overdue']),
                'pending' => (int) $cells->sum('pending'),
            ];
        })->all();

        return ['days' => $days, 'capacity' => $rentable];
    }

    private function topClients(Carbon $today): array
    {
        $rows = Quotation::query()
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('start_date', '>=', $today->copy()->subMonths(12)->toDateString())
            ->selectRaw('client_id, SUM(total) AS value, COUNT(*) AS n')
            ->groupBy('client_id')->orderByDesc('value')->limit(5)
            ->toBase()->get();
        $names = Client::withTrashed()->whereIn('id', $rows->pluck('client_id'))->pluck('name', 'id');

        return $rows->map(fn ($r) => ['label' => $names[$r->client_id] ?? '—', 'value' => (float) $r->value, 'count' => (int) $r->n])->all();
    }

    /** Dispatches and returns that are due within a week, or late. */
    private function schedule(Carbon $today): Collection
    {
        return Quotation::with('client:id,name', 'items', 'movements.items')
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('end_date', '>=', $today->copy()->subDays(30)->toDateString())
            ->where(fn ($q) => $q->where('start_date', '<', $today->copy()->addDays(8)->toDateString())->orWhere('end_date', '<', $today->copy()->addDays(8)->toDateString()))
            ->get()
            ->flatMap(function (Quotation $q) use ($today) {
                $state = $this->tracking->status($q);
                $rows = [];
                if ($state['to_deliver'] > 0 && $q->start_date->lte($today->copy()->addDays(7))) {
                    $rows[] = ['type' => 'Dispatch', 'date' => $q->start_date, 'beds' => $state['to_deliver'], 'late' => $q->start_date->lt($today), 'quotation' => $q];
                }
                if ($state['at_client'] > 0 && $q->end_date->lte($today->copy()->addDays(7))) {
                    $rows[] = ['type' => 'Return', 'date' => $q->end_date, 'beds' => $state['at_client'], 'late' => $q->end_date->lt($today), 'quotation' => $q];
                }

                return $rows;
            })
            ->sortBy(fn ($row) => $row['date']->timestamp)
            ->take(8)->values();
    }

    /** Money still owed on accepted bookings, and how much of it is past the due date. */
    private function receivables(Carbon $today): array
    {
        $row = Quotation::query()->whereIn('status', Quotation::BOOKED_STATUSES)->whereColumn('total', '>', 'amount_paid')
            ->selectRaw('COALESCE(SUM(total - amount_paid), 0) AS outstanding, COUNT(*) AS open_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN due_date < ? THEN total - amount_paid ELSE 0 END), 0) AS overdue', [$today->toDateString()])
            ->selectRaw('SUM(CASE WHEN due_date < ? THEN 1 ELSE 0 END) AS overdue_count', [$today->toDateString()])
            ->first();

        return [
            'receivable' => (float) $row->outstanding,
            'receivable_count' => (int) $row->open_count,
            'payment_overdue' => (float) $row->overdue,
            'payment_overdue_count' => (int) $row->overdue_count,
        ];
    }
}
