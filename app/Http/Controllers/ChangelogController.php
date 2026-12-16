<?php

namespace App\Http\Controllers;

use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "What's New": release notes from config/changelog.php, with type filter, search and pagination. */
class ChangelogController extends Controller
{
    public const TYPES = [
        'new' => ['New', 'green', 'plus-circle'],
        'improved' => ['Improved', 'cyan', 'arrow-right'],
        'fixed' => ['Fixed', 'amber', 'warning'],
    ];

    public const PER_PAGE = 10;

    public function __invoke(Request $request): View
    {
        $all = collect(config('changelog', []))->values();
        $type = array_key_exists($request->input('type'), self::TYPES) ? $request->input('type') : null;
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);

        // Keep only the matching changes; drop releases left with none.
        $filtered = $all->map(function (array $release) use ($type, $search) {
            $release['changes'] = collect($release['changes'])
                ->filter(fn ($c) => ! $type || $c[0] === $type)
                ->filter(fn ($c) => $search === '' || str_contains(mb_strtolower($c[1]), mb_strtolower($search))
                    || str_contains(mb_strtolower($release['title'].' v'.$release['version']), mb_strtolower($search)))
                ->values()->all();

            return $release;
        })->filter(fn ($r) => $r['changes'])->values();

        $perPage = Pagination::perPage(self::PER_PAGE);
        $releases = Pagination::collection($filtered, $perPage);

        // Counts per type over everything (for the filter chips), and which page each version is on.
        $counts = $all->flatMap(fn ($r) => $r['changes'])->countBy(fn ($c) => $c[0]);
        $pageOf = $filtered->mapWithKeys(fn ($r, $i) => [$r['version'] => intdiv($i, $perPage) + 1]);

        return view('changelog', [
            'releases' => $releases,
            'timeline' => $all,
            'pageOf' => $pageOf,
            'latest' => $all->first()['version'] ?? '1.0.0',
            'counts' => $counts,
            'total' => $all->sum(fn ($r) => count($r['changes'])),
            'type' => $type,
            'search' => $search,
            'types' => self::TYPES,
            'filtering' => $type !== null || $search !== '',
        ]);
    }

    /** The current version: the newest release in the changelog. */
    public static function version(): string
    {
        return config('changelog.0.version', '1.0.0');
    }

    public static function anchor(string $version): string
    {
        return 'v'.str_replace('.', '-', $version);
    }
}
