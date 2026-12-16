<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\AvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AvailabilityController extends Controller
{
    public const SPANS = [7 => '1 week', 14 => '2 weeks', 30 => '30 days'];

    public function __construct(private AvailabilityService $availability) {}

    public function index(Request $request): View
    {
        $span = array_key_exists($request->integer('days'), self::SPANS) ? $request->integer('days') : 14;
        $from = $this->date($request->input('from')) ?? today();
        $to = $from->copy()->addDays($span - 1);

        $allProducts = Product::where('is_active', true)->orderBy('name')->get();
        $productId = $request->integer('product') ?: null;
        $products = $productId ? $allProducts->where('id', $productId)->values() : $allProducts;

        // Calendar rows are paged; the quick check below still covers every bed type.
        $rowsPage = Product::where('is_active', true)->when($productId, fn ($q) => $q->whereKey($productId))
            ->orderBy('name')->orderBy('id')->fastPaginate(\App\Support\Pagination::perPage(25));
        $calendar = $this->availability->calendar($rowsPage->getCollection(), $from, $to);

        // Quick check: free beds per product for a date range.
        $checkStart = $this->date($request->input('check_start'));
        $checkEnd = $this->date($request->input('check_end'));
        $check = null;
        if ($checkStart && $checkEnd) {
            if ($checkEnd->lt($checkStart)) {
                [$checkStart, $checkEnd] = [$checkEnd, $checkStart];
            }
            $results = $this->availability->check($products->pluck('id'), $checkStart, $checkEnd);
            $check = $products->map(fn (Product $p) => ['product' => $p] + $results[$p->id]);
        }

        // Summary for today across the shown products.
        $todayKey = today()->toDateString();
        $summary = [
            'rentable' => $calendar['rows']->sum('rentable'),
            'out_today' => $calendar['rows']->sum(fn ($row) => isset($row['cells'][$todayKey]) ? $row['cells'][$todayKey]['booked'] + $row['cells'][$todayKey]['buffer'] + $row['cells'][$todayKey]['overdue'] : 0),
            'tight_days' => $calendar['rows']->sum(fn ($row) => collect($row['cells'])->filter(fn ($c) => $c['free'] <= 0)->count()),
            'pending' => $calendar['rows']->sum(fn ($row) => collect($row['cells'])->max('pending')),
        ];

        return view('availability.index', [
            'calendar' => $calendar,
            'rowsPage' => $rowsPage,
            'from' => $from,
            'to' => $to,
            'span' => $span,
            'allProducts' => $allProducts,
            'productId' => $productId,
            'check' => $check,
            'checkStart' => $checkStart,
            'checkEnd' => $checkEnd,
            'summary' => $summary,
            'showsToday' => today()->between($from, $to),
        ]);
    }

    private function date(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        return rescue(fn () => Carbon::createFromFormat('Y-m-d', $value)->startOfDay(), null, false);
    }
}
