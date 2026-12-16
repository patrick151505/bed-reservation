{{--
    Pagination for any list: "Showing X–Y of N", rows per page, first / prev / numbers / next / last,
    and "Go to page" for jumping straight to e.g. page 25,000. ← / → keys change page.
--}}
@props(['paginator', 'label' => 'results'])

@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $paginator */
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
    $pageName = $paginator->getPageName();

    // Current query string as flat name => value pairs (keeps filters like status[]=draft), minus page/per_page.
    $keep = collect(explode('&', http_build_query(request()->except([$pageName, 'per_page']))))
        ->filter()
        ->map(fn ($pair) => array_map('urldecode', array_pad(explode('=', $pair, 2), 2, '')));

    // Page numbers to show: first, last, and two either side of the current page; gaps become "…".
    $window = collect([1, $last])->merge(range(max(1, $current - 2), min($last, $current + 2)))->unique()->sort()->values();
    $links = [];
    foreach ($window as $i => $page) {
        if ($i > 0 && $page - $window[$i - 1] > 1) {
            $links[] = null;
        }
        $links[] = $page;
    }

    $btn = 'grid h-9 min-w-9 place-items-center rounded-xl px-2.5 text-sm transition';
    $idle = $btn.' text-muted hover:bg-panel hover:text-ink';
    $off = $btn.' cursor-not-allowed text-muted/40';
@endphp

@if ($paginator->total() > 0)
    <nav {{ $attributes->class('mt-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-line pt-4 text-sm') }}
         aria-label="Pagination" data-pagination
         @if (! $paginator->onFirstPage()) data-prev="{{ $paginator->previousPageUrl() }}" @endif
         @if ($paginator->hasMorePages()) data-next="{{ $paginator->nextPageUrl() }}" @endif>

        {{-- Summary + rows per page --}}
        <div class="flex flex-wrap items-center gap-4 text-muted">
            <p>
                Showing <b class="text-ink">{{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }}</b>
                of <b class="text-ink">{{ number_format($paginator->total()) }}</b> {{ $label }}
            </p>
            <form method="GET" class="flex items-center gap-2">
                @foreach ($keep as [$name, $value])
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <label for="per-page-{{ $pageName }}" class="text-xs">Rows</label>
                <select id="per-page-{{ $pageName }}" name="per_page" onchange="this.form.submit()"
                        class="rounded-lg border border-line bg-surface py-1 pl-2 pr-7 text-sm text-ink focus:border-brand focus:outline-none">
                    @foreach (\App\Support\Pagination::PER_PAGE as $size)
                        <option value="{{ $size }}" @selected($paginator->perPage() === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @if ($last > 1)
            <div class="flex flex-wrap items-center gap-3">
                {{-- First / prev / numbers / next / last --}}
                <div class="flex items-center gap-1">
                    @if ($paginator->onFirstPage())
                        <span class="{{ $off }}" aria-hidden="true">«</span>
                        <span class="{{ $off }}" aria-hidden="true">‹</span>
                    @else
                        <a href="{{ $paginator->url(1) }}" class="{{ $idle }}" title="First page" aria-label="First page">«</a>
                        <a href="{{ $paginator->previousPageUrl() }}" class="{{ $idle }}" title="Previous page (←)" aria-label="Previous page" rel="prev">‹</a>
                    @endif

                    @foreach ($links as $page)
                        @if ($page === null)
                            <span class="px-1 text-muted">…</span>
                        @elseif ($page === $current)
                            <span class="{{ $btn }} bg-brand font-medium text-white shadow-[var(--shadow-glow-brand)]" aria-current="page">{{ number_format($page) }}</span>
                        @else
                            <a href="{{ $paginator->url($page) }}" class="{{ $idle }}">{{ number_format($page) }}</a>
                        @endif
                    @endforeach

                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" class="{{ $idle }}" title="Next page (→)" aria-label="Next page" rel="next">›</a>
                        <a href="{{ $paginator->url($last) }}" class="{{ $idle }}" title="Last page" aria-label="Last page">»</a>
                    @else
                        <span class="{{ $off }}" aria-hidden="true">›</span>
                        <span class="{{ $off }}" aria-hidden="true">»</span>
                    @endif
                </div>

                {{-- Jump straight to a page --}}
                <form method="GET" class="flex items-center gap-2 text-muted">
                    @foreach ($keep as [$name, $value])
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <input type="hidden" name="per_page" value="{{ $paginator->perPage() }}">
                    <label for="go-to-{{ $pageName }}" class="text-xs">Page</label>
                    <input id="go-to-{{ $pageName }}" type="number" name="{{ $pageName }}" min="1" max="{{ $last }}" value="{{ $current }}" required
                           class="w-20 rounded-lg border border-line bg-surface px-2 py-1 text-center text-sm text-ink focus:border-brand focus:outline-none">
                    <span class="text-xs">of {{ number_format($last) }}</span>
                    <button class="rounded-lg bg-panel px-3 py-1 text-xs font-medium text-ink transition hover:bg-brand hover:text-white">Go</button>
                </form>
            </div>
        @endif
    </nav>
@endif
