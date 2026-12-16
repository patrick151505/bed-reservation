<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Support\Csv;
use App\Support\Pagination;
use App\Support\ReportRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports: sales, collections, receivables aging, bed utilization and clients.
 *
 * Every figure is aggregated in SQL (GROUP BY), so the pages stay quick with a million bookings,
 * and every report can be exported to CSV (streamed row by row) or printed.
 *
 * Booked revenue = accepted bookings, counted in the period their rental starts (same as the dashboard).
 */
class ReportController extends Controller
{
    public const REPORTS = [
        'sales' => ['Sales', 'Booked revenue by period, bed type and booking', 'chart'],
        'collections' => ['Collections', 'Payments received, by period and method', 'cash'],
        'aging' => ['Receivables Aging', 'What clients owe, by how long it is overdue', 'clipboard'],
        'utilization' => ['Bed Utilization', 'How much of each bed type was rented out', 'bed'],
        'clients' => ['Client Summary', 'Revenue, payments and win rate per client', 'building'],
    ];

    /** Overview: one card per report with this month's headline figure. */
    public function index(): View
    {
        $range = ReportRange::fromRequest(Request::create('/', 'GET', ['range' => 'this_month']));
        $revenue = (float) $this->booked($range)->sum('total');
        $collected = (float) Payment::where('paid_at', '>=', $range->fromDate())->where('paid_at', '<', $range->endExclusive())->sum('amount');
        $open = Quotation::whereIn('status', Quotation::BOOKED_STATUSES)->whereColumn('total', '>', 'amount_paid')
            ->selectRaw('COALESCE(SUM(total - amount_paid), 0) AS balance')
            ->selectRaw('COALESCE(SUM(CASE WHEN due_date < ? THEN total - amount_paid ELSE 0 END), 0) AS overdue', [today()->toDateString()])
            ->toBase()->first();
        $util = $this->utilizationRows($range);
        $capacity = $util->sum('capacity');
        $clients = (int) $this->booked($range)->distinct()->count('client_id');

        $headline = [
            'sales' => [money($revenue), 'booked this month'],
            'collections' => [money($collected), 'collected this month'],
            'aging' => [money($open->balance), money($open->overdue).' overdue'],
            'utilization' => [self::percent($util->sum('bed_days'), $capacity).'%', 'of bed-days rented this month'],
            'clients' => [number_format($clients), $clients === 1 ? 'client booked this month' : 'clients booked this month'],
        ];

        return view('reports.index', ['reports' => self::REPORTS, 'headline' => $headline]);
    }

    // ---------------------------------------------------------------- Sales

    public function sales(Request $request): View|Response
    {
        $range = ReportRange::fromRequest($request);
        [$search, $clientIds] = $this->clientSearch($request);
        $base = fn (ReportRange $r) => $this->booked($r)->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds));

        if ($request->input('export') === 'csv') {
            $this->logExport($request, 'sales', $range);

            return Csv::download("sales_{$range->fileSuffix()}.csv",
                ['Booking', 'Client', 'Start', 'End', 'Days', 'Beds', 'Bed-days', 'Items', 'Add-ons', 'Discount', 'Tax', 'Total', 'Paid', 'Balance', 'Due date', 'Payment', 'PO no.', 'SO no.'],
                (function () use ($base, $range) {
                    foreach ($base($range)->with('client:id,name')->withSum('items as beds', 'quantity')->lazyById(1000) as $q) {
                        yield [
                            $q->quote_no, $q->client?->name, $q->start_date->toDateString(), $q->end_date->toDateString(), $q->days,
                            (int) $q->beds, (int) $q->beds * $q->days, (float) $q->items_total, (float) $q->addons_total, (float) $q->discount,
                            (float) $q->tax_amount, (float) $q->total, (float) $q->amount_paid, $q->balance(),
                            $q->due_date?->toDateString(), $q->paymentStatus()[1] ?? '', $q->po_number, $q->so_number,
                        ];
                    }
                })());
        }

        $sum = $base($range)->selectRaw('COUNT(*) AS n, COALESCE(SUM(total), 0) AS revenue, COALESCE(SUM(amount_paid), 0) AS paid')->toBase()->first();
        $previous = (float) $base($range->previous())->sum('total');

        $series = $base($range)->selectRaw($range->periodSql('start_date').' AS p, SUM(total) AS v, COUNT(*) AS n')
            ->groupByRaw($range->periodSql('start_date'))->toBase()->get()->keyBy('p');
        $chart = collect($range->periods())->map(fn ($p, $key) => $p + [
            'value' => (float) ($series[$key]->v ?? 0),
            'note' => ($n = (int) ($series[$key]->n ?? 0)).' '.str('booking')->plural($n),
        ])->values()->all();

        // Per bed type: revenue from its lines, beds and bed-days.
        $byProduct = DB::table('quotation_items AS i')->join('quotations AS q', 'q.id', '=', 'i.quotation_id')
            ->whereNull('q.deleted_at')->whereIn('q.status', Quotation::BOOKED_STATUSES)
            ->where('q.start_date', '>=', $range->fromDate())->where('q.start_date', '<', $range->endExclusive())
            ->when($clientIds !== null, fn ($q) => $q->whereIn('q.client_id', $clientIds))
            ->selectRaw('i.product_id, SUM(i.line_total) AS revenue, SUM(i.quantity) AS beds, SUM(i.quantity * q.days) AS bed_days')
            ->groupBy('i.product_id')->orderByDesc('revenue')->get();
        $names = Product::withTrashed()->whereIn('id', $byProduct->pluck('product_id'))->pluck('name', 'id');

        $summary = [
            'revenue' => (float) $sum->revenue,
            'bookings' => (int) $sum->n,
            'paid' => (float) $sum->paid,
            'balance' => max(0, (float) $sum->revenue - (float) $sum->paid),
            'avg' => $sum->n > 0 ? (float) $sum->revenue / $sum->n : 0,
            'bed_days' => (int) $byProduct->sum('bed_days'),
            'beds' => (int) $byProduct->sum('beds'),
            'previous' => $previous,
            'change' => $previous > 0 ? (int) round(((float) $sum->revenue - $previous) / $previous * 100) : null,
        ];

        $products = $byProduct->map(fn ($r) => [
            'label' => $names[$r->product_id] ?? '—',
            'value' => (float) $r->revenue,
            'note' => number_format((int) $r->bed_days).' bed-days',
        ])->all();

        $bookings = $base($range)->with('client:id,name')->withSum('items as beds', 'quantity')
            ->orderBy('start_date')->orderBy('id')->fastPaginate();

        return view('reports.sales', compact('range', 'search', 'summary', 'chart', 'products', 'bookings'));
    }

    // ---------------------------------------------------------- Collections

    public function collections(Request $request): View|Response
    {
        $range = ReportRange::fromRequest($request);
        [$search, $clientIds] = $this->clientSearch($request);
        $method = array_key_exists($request->input('method'), Payment::METHODS) ? $request->input('method') : null;
        $base = fn (ReportRange $r) => Payment::query()
            ->where('paid_at', '>=', $r->fromDate())->where('paid_at', '<', $r->endExclusive())
            ->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds))
            ->when($method, fn ($q) => $q->where('method', $method));

        if ($request->input('export') === 'csv') {
            $this->logExport($request, 'collections', $range);

            return Csv::download("collections_{$range->fileSuffix()}.csv",
                ['Date', 'Client', 'Booking', 'Amount', 'Method', 'Reference', 'Recorded by', 'Notes'],
                (function () use ($base, $range) {
                    foreach ($base($range)->with(['client:id,name', 'quotation:id,quote_no', 'recorder:id,name'])->lazyById(1000) as $p) {
                        yield [$p->paid_at->toDateString(), $p->client?->name, $p->quotation?->quote_no, (float) $p->amount,
                            $p->methodLabel(), $p->reference, $p->recorder?->name, $p->notes];
                    }
                })());
        }

        $sum = $base($range)->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total')->toBase()->first();
        $previous = (float) $base($range->previous())->sum('amount');

        $series = $base($range)->selectRaw($range->periodSql('paid_at').' AS p, SUM(amount) AS v, COUNT(*) AS n')
            ->groupByRaw($range->periodSql('paid_at'))->toBase()->get()->keyBy('p');
        $chart = collect($range->periods())->map(fn ($p, $key) => $p + [
            'value' => (float) ($series[$key]->v ?? 0),
            'note' => ($n = (int) ($series[$key]->n ?? 0)).' '.str('payment')->plural($n),
        ])->values()->all();

        $methods = $base($range)->selectRaw('method, SUM(amount) AS v, COUNT(*) AS n')->groupBy('method')->orderByDesc('v')->toBase()->get()
            ->map(fn ($r) => ['label' => Payment::METHODS[$r->method] ?? $r->method, 'value' => (float) $r->v,
                'note' => $r->n.' '.str('payment')->plural((int) $r->n)])->all();

        $summary = [
            'total' => (float) $sum->total,
            'count' => (int) $sum->n,
            'avg' => $sum->n > 0 ? (float) $sum->total / $sum->n : 0,
            'outstanding' => (float) Quotation::whereIn('status', Quotation::BOOKED_STATUSES)->whereColumn('total', '>', 'amount_paid')
                ->selectRaw('COALESCE(SUM(total - amount_paid), 0) AS v')->toBase()->value('v'),
            'previous' => $previous,
            'change' => $previous > 0 ? (int) round(((float) $sum->total - $previous) / $previous * 100) : null,
        ];

        $payments = $base($range)
            ->with(['client:id,name', 'quotation:id,quote_no', 'recorder:id,name'])
            ->orderByDesc('paid_at')->orderByDesc('id')->fastPaginate();

        return view('reports.collections', compact('range', 'search', 'method', 'summary', 'chart', 'methods', 'payments'));
    }

    // ------------------------------------------------------ Receivables aging

    /** Buckets by days past the due date; label => [from days late, to days late]. */
    public const AGING_BUCKETS = [
        'current' => 'Not yet due',
        'b30' => '1–30 days',
        'b60' => '31–60 days',
        'b90' => '61–90 days',
        'b90plus' => 'Over 90 days',
    ];

    public function aging(Request $request): View|Response
    {
        [$search, $clientIds] = $this->clientSearch($request);
        $sort = in_array($request->input('sort'), ['balance', 'overdue', 'oldest'], true) ? $request->input('sort') : 'balance';
        $open = fn () => Quotation::query()->whereIn('status', Quotation::BOOKED_STATUSES)->whereColumn('total', '>', 'amount_paid')
            ->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds));
        $buckets = fn (Builder $q) => $this->agingColumns($q);

        $grouped = fn () => $buckets($open())->toBase()->addSelect('client_id')->selectRaw('MIN(due_date) AS oldest_due')
            ->groupBy('client_id')
            ->when($sort === 'balance', fn ($q) => $q->orderByDesc('balance'))
            ->when($sort === 'overdue', fn ($q) => $q->orderByDesc('overdue'))
            ->when($sort === 'oldest', fn ($q) => $q->orderBy('oldest_due'))
            ->orderBy('client_id');

        if ($request->input('export') === 'csv') {
            $this->logExport($request, 'aging', null);

            return Csv::download('receivables_aging_'.today()->toDateString().'.csv',
                ['Client', 'Credit term (days)', 'Open bookings', ...array_values(self::AGING_BUCKETS), 'Total overdue', 'Total balance', 'Oldest due date'],
                (function () use ($grouped) {
                    foreach ($grouped()->lazy(1000)->chunk(1000) as $chunk) {
                        $clients = Client::withTrashed()->whereIn('id', $chunk->pluck('client_id'))->get(['id', 'name', 'term_days'])->keyBy('id');
                        foreach ($chunk as $r) {
                            yield [$clients[$r->client_id]->name ?? '—', $clients[$r->client_id]->term_days ?? null, (int) $r->n,
                                ...array_map(fn ($k) => round((float) $r->{$k}, 2), array_keys(self::AGING_BUCKETS)),
                                round((float) $r->overdue, 2), round((float) $r->balance, 2), $r->oldest_due ? substr($r->oldest_due, 0, 10) : null];
                        }
                    }
                })());
        }

        $totals = $buckets($open())->toBase()->first();
        $rows = Pagination::grouped($grouped(), (int) $open()->distinct()->count('client_id'));
        $clients = Client::withTrashed()->whereIn('id', $rows->getCollection()->pluck('client_id'))->get(['id', 'name', 'term_days'])->keyBy('id');

        return view('reports.aging', ['totals' => $totals, 'rows' => $rows, 'clients' => $clients, 'search' => $search, 'sort' => $sort, 'buckets' => self::AGING_BUCKETS]);
    }

    /** SUM(...) per aging bucket, plus overdue, balance and count. */
    private function agingColumns(Builder $query): Builder
    {
        $today = today();
        $ago = fn (int $days) => $today->copy()->subDays($days)->toDateString();
        $bal = '(total - amount_paid)';

        return $query
            ->selectRaw("COALESCE(SUM(CASE WHEN due_date IS NULL OR due_date >= ? THEN {$bal} ELSE 0 END), 0) AS current", [$ago(0)])
            ->selectRaw("COALESCE(SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$bal} ELSE 0 END), 0) AS b30", [$ago(0), $ago(30)])
            ->selectRaw("COALESCE(SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$bal} ELSE 0 END), 0) AS b60", [$ago(30), $ago(60)])
            ->selectRaw("COALESCE(SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$bal} ELSE 0 END), 0) AS b90", [$ago(60), $ago(90)])
            ->selectRaw("COALESCE(SUM(CASE WHEN due_date < ? THEN {$bal} ELSE 0 END), 0) AS b90plus", [$ago(90)])
            ->selectRaw("COALESCE(SUM(CASE WHEN due_date < ? THEN {$bal} ELSE 0 END), 0) AS overdue", [$ago(0)])
            ->selectRaw("COALESCE(SUM({$bal}), 0) AS balance, COUNT(*) AS n");
    }

    // ------------------------------------------------------- Bed utilization

    public function utilization(Request $request): View|Response
    {
        $range = ReportRange::fromRequest($request);
        $rows = $this->utilizationRows($range);

        if ($request->input('export') === 'csv') {
            $this->logExport($request, 'utilization', $range);

            return Csv::download("bed_utilization_{$range->fileSuffix()}.csv",
                ['Bed type', 'SKU', 'Rentable beds', 'Days in range', 'Capacity (bed-days)', 'Rented (bed-days)', 'Utilization %', 'Bookings', 'Avg beds per day', 'Revenue earned'],
                $rows->map(fn ($r) => [$r['name'], $r['sku'], $r['rentable'], $range->days(), $r['capacity'], $r['bed_days'],
                    $r['rate'], $r['bookings'], round($r['bed_days'] / $range->days(), 1), round($r['revenue'], 2)]));
        }

        $capacity = $rows->sum('capacity');
        $summary = [
            'capacity' => $capacity,
            'bed_days' => $rows->sum('bed_days'),
            'rate' => self::percent($rows->sum('bed_days'), $capacity),
            'avg_out' => round($rows->sum('bed_days') / $range->days(), 1),
            'rentable' => $rows->sum('rentable'),
            'revenue' => $rows->sum('revenue'),
        ];
        $chart = $rows->sortByDesc('rate')->map(fn ($r) => ['label' => $r['name'], 'value' => $r['rate'],
            'note' => number_format($r['bed_days']).' of '.number_format($r['capacity']).' bed-days'])->values()->all();

        return view('reports.utilization', ['range' => $range, 'summary' => $summary, 'chart' => $chart, 'rows' => Pagination::collection($rows)]);
    }

    /**
     * Per bed type: bed-days rented in the range (beds × days that fall inside it) against what
     * could have been rented (rentable beds × days), and the revenue earned on those days.
     */
    private function utilizationRows(ReportRange $range): Collection
    {
        [$to, $from] = [$range->to->toDateString(), $range->fromDate()];
        $overlap = DB::getDriverName() === 'sqlite'
            ? '(CAST(julianday(MIN(q.end_date, ?)) - julianday(MAX(q.start_date, ?)) AS INTEGER) + 1)'
            : '(DATEDIFF(LEAST(q.end_date, ?), GREATEST(q.start_date, ?)) + 1)'; // inclusive days inside the range

        $used = DB::table('quotation_items AS i')->join('quotations AS q', 'q.id', '=', 'i.quotation_id')
            ->whereNull('q.deleted_at')->whereIn('q.status', Quotation::BOOKED_STATUSES)
            ->where('q.start_date', '<', $range->endExclusive())->where('q.end_date', '>=', $from)
            ->selectRaw('i.product_id, COUNT(DISTINCT q.id) AS bookings')
            ->selectRaw("SUM(i.quantity * {$overlap}) AS bed_days", [$to, $from])
            ->selectRaw("SUM(i.line_total * {$overlap} * 1.0 / CASE WHEN q.days > 0 THEN q.days ELSE 1 END) AS revenue", [$to, $from])
            ->groupBy('i.product_id')->get()->keyBy('product_id');

        $days = $range->days();

        return Product::withTrashed()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))->orWhereIn('id', $used->keys()))
            ->orderBy('name')->get()
            ->map(function (Product $p) use ($used, $days) {
                $row = $used[$p->id] ?? null;
                $rentable = $p->rentableQuantity();
                $bedDays = (int) ($row->bed_days ?? 0);
                $capacity = $rentable * $days;

                return [
                    'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'active' => $p->is_active && ! $p->trashed(),
                    'rentable' => $rentable, 'capacity' => $capacity, 'bed_days' => $bedDays,
                    'rate' => self::percent($bedDays, $capacity),
                    'bookings' => (int) ($row->bookings ?? 0), 'revenue' => (float) ($row->revenue ?? 0),
                ];
            });
    }

    /** Percentage with 1 decimal, or 2 when under 1% so a little use doesn't show as 0. */
    private static function percent(float|int $part, float|int $whole): float
    {
        if ($whole <= 0) {
            return 0;
        }
        $rate = $part / $whole * 100;

        return round($rate, $rate > 0 && $rate < 1 ? 2 : 1);
    }

    // --------------------------------------------------------------- Clients

    public function clients(Request $request): View|Response
    {
        $range = ReportRange::fromRequest($request);
        [$search, $clientIds] = $this->clientSearch($request);
        $sort = in_array($request->input('sort'), ['revenue', 'bookings', 'balance', 'name'], true) ? $request->input('sort') : 'revenue';
        $base = fn () => $this->booked($range)->when($clientIds !== null, fn ($q) => $q->whereIn('client_id', $clientIds));

        $grouped = fn () => $base()->toBase()
            ->selectRaw('client_id, COUNT(*) AS bookings, SUM(total) AS revenue, SUM(amount_paid) AS paid, SUM(days) AS days, MAX(start_date) AS last_start')
            ->selectRaw('SUM(CASE WHEN total > amount_paid THEN total - amount_paid ELSE 0 END) AS balance')
            ->groupBy('client_id')
            ->when($sort === 'name', fn ($q) => $q->orderBy(
                Client::withTrashed()->select('name')->whereColumn('clients.id', 'quotations.client_id')->limit(1)->toBase()))
            ->when($sort !== 'name', fn ($q) => $q->orderByDesc($sort))
            ->orderBy('client_id');

        // Quotes created in the range per client: how many, and how many were won.
        $quotes = fn (Collection $ids) => Quotation::whereNull('parent_id')->whereIn('client_id', $ids)
            ->where('created_at', '>=', $range->fromDate())->where('created_at', '<', $range->endExclusive())
            ->selectRaw('client_id, COUNT(*) AS quotes, SUM(CASE WHEN accepted_at IS NOT NULL THEN 1 ELSE 0 END) AS won')
            ->groupBy('client_id')->toBase()->get()->keyBy('client_id');

        if ($request->input('export') === 'csv') {
            $this->logExport($request, 'clients', $range);

            return Csv::download("client_summary_{$range->fileSuffix()}.csv",
                ['Client', 'Bookings', 'Rental days', 'Revenue', 'Paid', 'Balance', 'Last booking start', 'Quotes created', 'Quotes won'],
                (function () use ($grouped, $quotes) {
                    foreach ($grouped()->lazy(1000)->chunk(1000) as $chunk) {
                        $ids = collect($chunk->pluck('client_id')->all());
                        $names = Client::withTrashed()->whereIn('id', $ids)->pluck('name', 'id');
                        $q = $quotes($ids);
                        foreach ($chunk as $r) {
                            yield [$names[$r->client_id] ?? '—', (int) $r->bookings, (int) $r->days, round((float) $r->revenue, 2),
                                round((float) $r->paid, 2), round((float) $r->balance, 2), substr((string) $r->last_start, 0, 10),
                                (int) ($q[$r->client_id]->quotes ?? 0), (int) ($q[$r->client_id]->won ?? 0)];
                        }
                    }
                })());
        }

        $totals = $base()->selectRaw('COUNT(*) AS bookings, COALESCE(SUM(total), 0) AS revenue, COALESCE(SUM(amount_paid), 0) AS paid')
            ->selectRaw('COUNT(DISTINCT client_id) AS clients')->toBase()->first();
        $rows = Pagination::grouped($grouped(), (int) $totals->clients);
        $ids = $rows->getCollection()->pluck('client_id');
        $clients = Client::withTrashed()->whereIn('id', $ids)->with('pricingTier')->get()->keyBy('id');
        $quoteStats = $quotes($ids);

        $top = $base()->toBase()->selectRaw('client_id, SUM(total) AS v, COUNT(*) AS n')->groupBy('client_id')->orderByDesc('v')->limit(8)->get();
        $topNames = Client::withTrashed()->whereIn('id', $top->pluck('client_id'))->pluck('name', 'id');
        $chart = $top->map(fn ($r) => ['label' => $topNames[$r->client_id] ?? '—', 'value' => (float) $r->v,
            'note' => $r->n.' '.str('booking')->plural((int) $r->n)])->all();

        return view('reports.clients', compact('range', 'search', 'sort', 'totals', 'rows', 'clients', 'quoteStats', 'chart'));
    }

    // --------------------------------------------------------------- Helpers

    /** Accepted bookings whose rental starts inside the range. */
    private function booked(ReportRange $range): Builder
    {
        return Quotation::query()->whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('start_date', '>=', $range->fromDate())->where('start_date', '<', $range->endExclusive());
    }

    /** @return array{0: string, 1: ?Collection} the search text and matching client ids (null = no search) */
    private function clientSearch(Request $request): array
    {
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $ids = $search !== '' ? Client::withTrashed()->where('name', 'like', "%{$search}%")->limit(1000)->pluck('id') : null;

        return [$search, $ids];
    }

    private function logExport(Request $request, string $report, ?ReportRange $range): void
    {
        Log::channel('security')->info('report.export', [
            'report' => $report,
            'range' => $range?->label(),
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
        ]);
    }
}
