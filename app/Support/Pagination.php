<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * Pagination that stays fast on very large tables (1M+ rows).
 *
 * A plain "LIMIT 25 OFFSET 999975" makes the database read and throw away ~1M full rows.
 * Here the offset runs on the primary keys only (a small, index-only read), then just the
 * 25 rows on the page are loaded with their relations ("deferred join").
 */
class Pagination
{
    public const PER_PAGE = [10, 25, 50, 100];
    public const DEFAULT = 25;

    /** Rows per page from ?per_page=, limited to the allowed choices. */
    public static function perPage(?int $default = null): int
    {
        $wanted = (int) request()->input('per_page');

        return in_array($wanted, self::PER_PAGE, true) ? $wanted : ($default ?? self::DEFAULT);
    }

    public static function query(Builder $query, ?int $perPage = null, string $pageName = 'page'): LengthAwarePaginator
    {
        $perPage ??= self::perPage();
        $total = $query->toBase()->getCountForPagination();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) request()->input($pageName, 1)), $lastPage); // page 99999 of 40 → last page

        $key = $query->getModel()->getQualifiedKeyName();
        $ids = $total === 0 ? collect() : (clone $query)->toBase()->select($key)->forPage($page, $perPage)->pluck($query->getModel()->getKeyName());
        $items = $ids->isEmpty() ? $query->getModel()->newCollection() : (clone $query)->whereIn($key, $ids->all())->get();

        return self::make($items, $total, $perPage, $page, $pageName);
    }

    /**
     * Paginate grouped/aggregate rows (e.g. totals per client). $total is the number of groups,
     * counted separately so the grouped query only runs for the one page shown.
     */
    public static function grouped(\Illuminate\Database\Query\Builder $query, int $total, ?int $perPage = null, string $pageName = 'page'): LengthAwarePaginator
    {
        $perPage ??= self::perPage();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) request()->input($pageName, 1)), $lastPage);
        $items = $total === 0 ? collect() : (clone $query)->forPage($page, $perPage)->get();

        return self::make($items, $total, $perPage, $page, $pageName);
    }

    /** Paginate a list that is already in memory (e.g. computed notifications). */
    public static function collection(Collection $items, ?int $perPage = null, string $pageName = 'page'): LengthAwarePaginator
    {
        $perPage ??= self::perPage();
        $lastPage = max(1, (int) ceil($items->count() / $perPage));
        $page = min(max(1, (int) request()->input($pageName, 1)), $lastPage);

        return self::make($items->forPage($page, $perPage)->values(), $items->count(), $perPage, $page, $pageName);
    }

    private static function make($items, int $total, int $perPage, int $page, string $pageName): LengthAwarePaginator
    {
        return (new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ]))->withQueryString();
    }
}
