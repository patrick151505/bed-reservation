@php
    $days = $calendar['days'];
    $rows = $calendar['rows'];
    $keep = array_filter(['days' => $span, 'product' => $productId]);
    $nav = fn (\Illuminate\Support\Carbon $date) => route('availability.index', $keep + ['from' => $date->toDateString()]
        + array_filter(['check_start' => $checkStart?->toDateString(), 'check_end' => $checkEnd?->toDateString()]));

    // Cell colour by how many beds are left that day.
    $tone = function (array $cell, int $rentable): string {
        $used = $cell['booked'] + $cell['buffer'] + $cell['overdue'];
        return match (true) {
            $cell['free'] <= 0 => 'bg-coral/15 text-coral',
            $rentable > 0 && $cell['free'] / $rentable < 0.2 => 'bg-peach/25 text-amber-600 dark:text-peach',
            $used > 0 => 'bg-brand/10 text-brand-dark dark:text-brand',
            default => 'text-muted',
        };
    };

    // Worst state per day across the shown bed types, for the phone date strip.
    // Also the free beds that day (all shown bed types together; an overbooked type counts as 0).
    $dayTone = [];
    $dayFree = [];
    foreach ($days as $i => $day) {
        $key = $day->toDateString();
        $state = 'free';
        $dayFree[$key] = $rows->sum(fn ($row) => max(0, $row['cells'][$key]['free'] ?? 0));
        foreach ($rows as $row) {
            $cell = $row['cells'][$key] ?? null;
            if (! $cell) continue;
            if ($cell['free'] <= 0) { $state = 'full'; break; }
            if ($row['rentable'] > 0 && $cell['free'] / $row['rentable'] < 0.2) $state = 'low';
            elseif ($state === 'free' && $cell['booked'] + $cell['buffer'] + $cell['overdue'] > 0) $state = 'some';
        }
        $dayTone[$key] = $state;
    }
    $mobileDay = $showsToday ? today()->toDateString() : $from->toDateString();

    $stats = [
        ['Rentable beds', number_format($summary['rentable']), 'bed', 'bg-lavender/15 text-indigo dark:text-lavender', 'Total minus maintenance'],
        ['Out today', $showsToday ? number_format($summary['out_today']) : '—', 'truck', 'bg-brand/15 text-brand-dark', 'Booked + in buffer days'],
        ['Fully booked days', number_format($summary['tight_days']), 'warning', 'bg-coral/10 text-coral', 'Product-days with 0 free'],
        ['Pending demand', number_format($summary['pending']), 'clipboard', 'bg-peach/20 text-amber-600 dark:text-peach', 'Open quotes, not booked'],
    ];
@endphp

<x-layouts.app title="Availability" breadcrumb="Availability">
    <x-page-header title="Availability" subtitle="Free beds per day. A booking holds beds from its start date until the end date plus the product's buffer days.">
        <x-slot:actions>
            @can('office')<a href="{{ route('quotations.create') }}" class="btn-primary">+ New Quotation</a>@endcan
        </x-slot:actions>
    </x-page-header>

    {{-- Summary --}}
    <section class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach ($stats as [$label, $value, $icon, $chip, $hint])
            <div class="card flex items-center gap-3 !p-4 sm:gap-4 sm:!p-5">
                <div class="hidden size-11 shrink-0 place-items-center rounded-xl sm:grid {{ $chip }}"><x-icon :name="$icon" class="size-5" /></div>
                <div class="min-w-0">
                    <p class="text-xl font-semibold leading-tight">{{ $value }}</p>
                    <p class="text-xs font-medium">{{ $label }}</p>
                    <p class="hidden truncate text-[11px] text-muted sm:block">{{ $hint }}</p>
                </div>
            </div>
        @endforeach
    </section>

    {{-- Quick check --}}
    <section class="card mb-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="font-semibold">Quick Check</h2>
                <p class="text-xs text-muted">How many beds can be rented for a date range? Buffer days are included.</p>
            </div>
            <form method="GET" class="flex flex-wrap items-end gap-3">
                @foreach ($keep + ['from' => $from->toDateString()] as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-muted">Start date</label>
                    <input type="date" name="check_start" required value="{{ $checkStart?->toDateString() ?? today()->toDateString() }}" class="input py-2.5">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-muted">End date</label>
                    <input type="date" name="check_end" required value="{{ $checkEnd?->toDateString() ?? today()->addDays(2)->toDateString() }}" class="input py-2.5">
                </div>
                <button class="btn-primary py-2.5">Check</button>
                @if ($check)
                    <a href="{{ route('availability.index', $keep + ['from' => $from->toDateString()]) }}" class="btn-secondary py-2.5">Clear</a>
                @endif
            </form>
        </div>

        @if ($check)
            <div class="mt-5 overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="text-right">Rentable</th>
                            <th class="text-right">Booked (busiest day)</th>
                            <th>Busiest day</th>
                            <th class="text-right">Free to rent</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($check as $row)
                            <tr>
                                <td>
                                    <p class="font-medium">{{ $row['product']->name }}</p>
                                    <p class="text-xs text-muted">{{ $row['product']->sku }} · {{ $row['product']->buffer_days }} buffer {{ Str::plural('day', $row['product']->buffer_days) }}</p>
                                </td>
                                <td class="text-right">{{ number_format($row['rentable']) }}</td>
                                <td class="text-right">{{ number_format($row['booked']) }}</td>
                                <td class="text-sm text-muted">{{ $row['peak_date'] ? \Illuminate\Support\Carbon::parse($row['peak_date'])->format('D, M j') : '—' }}</td>
                                <td class="text-right">
                                    <x-badge :color="$row['available'] <= 0 ? 'red' : ($row['rentable'] && $row['available'] / $row['rentable'] < 0.2 ? 'amber' : 'green')" class="!text-sm">
                                        {{ number_format($row['available']) }}
                                    </x-badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted">
                    {{ $checkStart->format('M j') }} – {{ $checkEnd->format('M j, Y') }} ·
                    {{ $checkStart->diffInDays($checkEnd) + 1 }} {{ Str::plural('day', $checkStart->diffInDays($checkEnd) + 1) }}
                </p>
                @can('office')
                <a href="{{ route('quotations.create', ['start' => $checkStart->toDateString(), 'end' => $checkEnd->toDateString()]) }}" class="btn-secondary py-2.5">
                    Create quotation for these dates <x-icon name="arrow-right" class="size-4" />
                </a>
                @endcan
            </div>
        @endif
    </section>

    {{-- Calendar --}}
    <section class="card" data-availability>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <a href="{{ $nav($from->copy()->subDays($span)) }}" class="btn-secondary px-3 py-2" title="Previous">&larr;</a>
                <a href="{{ $nav(today()) }}" @class(['btn-secondary px-4 py-2', 'border-brand text-brand-dark' => $from->isToday()])>Today</a>
                <a href="{{ $nav($from->copy()->addDays($span)) }}" class="btn-secondary px-3 py-2" title="Next">&rarr;</a>
                <h2 class="ml-2 font-semibold">{{ $from->format('M j') }} – {{ $to->format('M j, Y') }}</h2>
            </div>

            <form method="GET" class="grid w-full grid-cols-2 items-center gap-2 sm:flex sm:w-auto sm:flex-wrap sm:gap-3">
                {{-- Span first: a clicked span button sends days again later and wins. --}}
                <input type="hidden" name="days" value="{{ $span }}">
                @if ($checkStart)
                    <input type="hidden" name="check_start" value="{{ $checkStart->toDateString() }}">
                    <input type="hidden" name="check_end" value="{{ $checkEnd->toDateString() }}">
                @endif
                <input type="date" name="from" value="{{ $from->toDateString() }}" onchange="this.form.submit()" class="input py-2 sm:w-auto" title="Jump to date">
                <div class="order-last col-span-2 flex rounded-xl border border-line p-1 sm:order-none">
                    @foreach (\App\Http\Controllers\AvailabilityController::SPANS as $value => $label)
                        <button name="days" value="{{ $value }}" @class(['flex-1 rounded-lg px-3 py-1.5 text-xs font-medium transition sm:flex-none',
                            'bg-brand text-white' => $span === $value, 'text-muted hover:text-ink' => $span !== $value])>{{ $label }}</button>
                    @endforeach
                </div>
                <select name="product" onchange="this.form.submit()" class="input py-2 sm:w-auto">
                    <option value="">All bed types</option>
                    @foreach ($allProducts as $p)
                        <option value="{{ $p->id }}" @selected($productId === $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @if ($rows->isEmpty())
            <p class="py-12 text-center text-sm text-muted">No active products yet. <a href="{{ route('products.create') }}" class="text-brand-dark hover:underline">Add a bed type</a> to see availability.</p>
        @else
            {{-- Phones: swipe the dates, tap one, see each bed type as a card. Built by app.js from the table below. --}}
            <div class="lg:hidden" data-mobile-availability>
                <div class="-mx-1 flex snap-x gap-2 overflow-x-auto px-1 pb-3" data-mobile-days>
                    @foreach ($days as $day)
                        @php $key = $day->toDateString(); @endphp
                        <button type="button" data-mobile-day="{{ $key }}" data-label="{{ $day->format('l, M j') }}" @if ($key === $mobileDay) data-selected @endif
                                class="group flex w-14 shrink-0 snap-start flex-col items-center rounded-2xl border border-line bg-surface py-2 text-center transition
                                       data-[selected]:border-brand data-[selected]:bg-brand data-[selected]:text-white">
                            <span class="text-[10px] uppercase opacity-70">{{ $day->format('D') }}</span>
                            <span class="text-lg font-semibold leading-tight">{{ $day->format('j') }}</span>
                            <span class="text-[10px] opacity-70">{{ $day->format('M') }}</span>
                            {{-- Free beds that day, coloured by how tight it is --}}
                            <span @class(['mt-1 rounded-full px-1.5 text-[11px] font-semibold tabular-nums leading-4 group-data-[selected]:!bg-white group-data-[selected]:!text-brand-dark',
                                'bg-coral/15 text-coral' => $dayTone[$key] === 'full',
                                'bg-peach/30 text-amber-700 dark:text-peach' => $dayTone[$key] === 'low',
                                'bg-brand/10 text-brand-dark dark:text-brand' => $dayTone[$key] === 'some',
                                'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300' => $dayTone[$key] === 'free'])
                                  title="{{ number_format($dayFree[$key]) }} free">{{ $dayFree[$key] >= 10000 ? round($dayFree[$key] / 1000).'k' : number_format($dayFree[$key]) }}</span>
                        </button>
                    @endforeach
                </div>
                <p class="mb-1 text-[11px] text-muted">Number under each date = free beds{{ $productId ? '' : ' (all bed types)' }}.
                    <span class="whitespace-nowrap"><span class="text-emerald-600">●</span> free</span>
                    <span class="whitespace-nowrap"><span class="text-amber-500">●</span> under 20%</span>
                    <span class="whitespace-nowrap"><span class="text-coral">●</span> a type is full</span>
                </p>
                <p class="mb-3 text-sm font-medium" data-mobile-title></p>
                <div class="space-y-2.5" data-mobile-list></div>
                <p class="mt-3 text-center text-xs text-muted">Tap a bed type to see who has the beds.</p>
            </div>

            <div class="hidden overflow-x-auto rounded-2xl border border-line lg:block">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr>
                            <th class="sticky left-0 z-10 min-w-52 border-b border-line bg-surface px-4 py-3 text-left text-xs font-medium uppercase tracking-wide text-muted">Bed type</th>
                            @foreach ($days as $day)
                                <th @class(['min-w-12 border-b border-l border-line px-1 py-2 text-center font-normal',
                                            'bg-panel' => $day->isWeekend() && ! $day->isToday(), 'bg-brand/10' => $day->isToday()])>
                                    <span class="block text-[10px] uppercase text-muted">{{ $day->format('D') }}</span>
                                    <span @class(['mt-0.5 inline-grid size-7 place-items-center rounded-full text-sm font-semibold', 'bg-brand text-white' => $day->isToday()])>{{ $day->format('j') }}</span>
                                    @if ($loop->first || $day->day === 1)
                                        <span class="block text-[10px] font-medium text-brand-dark">{{ $day->format('M') }}</span>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php $product = $row['product']; @endphp
                            <tr>
                                <td class="sticky left-0 z-10 border-b border-line bg-surface px-4 py-3">
                                    @can('office')<a href="{{ route('products.show', $product) }}" class="font-medium hover:text-brand-dark">{{ $product->name }}</a>@else<span class="font-medium">{{ $product->name }}</span>@endcan
                                    <p class="text-xs text-muted">
                                        {{ number_format($row['rentable']) }} rentable
                                        @if ($row['min_free'] < $row['rentable'])
                                            · <span @class(['text-coral' => $row['min_free'] <= 0])>low {{ number_format($row['min_free']) }}</span>
                                        @endif
                                    </p>
                                </td>
                                @foreach ($row['cells'] as $date => $cell)
                                    @php $day = $days[$loop->index]; @endphp
                                    <td class="border-b border-l border-line p-1">
                                        <button type="button" data-cell
                                                data-product="{{ $product->id }}" data-product-name="{{ $product->name }}"
                                                data-date="{{ $date }}" data-date-label="{{ $day->format('D, M j, Y') }}"
                                                data-rentable="{{ $row['rentable'] }}" data-free="{{ $cell['free'] }}" data-booked="{{ $cell['booked'] }}"
                                                data-buffer="{{ $cell['buffer'] }}" data-overdue="{{ $cell['overdue'] }}" data-pending="{{ $cell['pending'] }}"
                                                title="{{ $day->format('M j') }}: {{ number_format(max(0, $cell['free'])) }} free of {{ number_format($row['rentable']) }}{{ $cell['booked'] ? ' · '.$cell['booked'].' booked' : '' }}{{ $cell['buffer'] ? ' · '.$cell['buffer'].' in buffer' : '' }}{{ $cell['overdue'] ? ' · '.$cell['overdue'].' overdue (not returned)' : '' }}{{ $cell['pending'] ? ' · '.$cell['pending'].' pending' : '' }}"
                                                @class(['relative grid h-11 w-full place-items-center rounded-lg text-sm font-semibold tabular-nums transition hover:ring-2 hover:ring-brand focus:outline-none focus:ring-2 focus:ring-brand',
                                                        $tone($cell, $row['rentable']), 'cell-buffer' => $cell['buffer'] > 0])>
                                            {{ $cell['free'] < 0 ? $cell['free'] : number_format($cell['free']) }}
                                            @if ($cell['overdue'])
                                                <span class="absolute inset-x-1.5 bottom-1 h-0.5 rounded-full bg-coral"></span>
                                            @endif
                                            @if ($cell['pending'])
                                                <span @class(['absolute right-1 top-1 size-1.5 rounded-full', 'bg-coral' => $cell['pending'] > $cell['free'], 'bg-lavender' => $cell['pending'] <= $cell['free']])></span>
                                            @endif
                                        </button>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-pagination :paginator="$rowsPage" label="bed types" />

            {{-- Legend --}}
            <div class="mt-4 hidden flex-wrap items-center gap-x-5 gap-y-2 text-xs text-muted lg:flex">
                <span class="font-medium text-ink">Numbers = free beds</span>
                <span class="flex items-center gap-1.5"><span class="size-3.5 rounded bg-panel ring-1 ring-line"></span> All free</span>
                <span class="flex items-center gap-1.5"><span class="size-3.5 rounded bg-brand/20"></span> Some booked</span>
                <span class="flex items-center gap-1.5"><span class="size-3.5 rounded bg-peach/40"></span> Under 20% left</span>
                <span class="flex items-center gap-1.5"><span class="size-3.5 rounded bg-coral/25"></span> Fully booked (negative = overbooked)</span>
                <span class="flex items-center gap-1.5"><span class="cell-buffer size-3.5 rounded ring-1 ring-line"></span> Buffer days (beds returning)</span>
                <span class="flex items-center gap-1.5"><span class="h-0.5 w-3.5 rounded-full bg-coral"></span> Overdue returns (still at client)</span>
                <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-lavender"></span> Open quotes</span>
                <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-coral"></span> Open quotes exceed free beds</span>
            </div>

            {{-- Day details (filled by JS when a cell is clicked) --}}
            <div data-day-panel class="mt-6 hidden rounded-2xl border border-line bg-panel p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold" data-day-title></p>
                        <div class="mt-2 flex flex-wrap gap-2 text-xs" data-day-stats></div>
                    </div>
                    <div class="flex items-center gap-2">
                        @can('office')<a href="#" data-day-quote class="btn-secondary px-3 py-2 text-xs">+ Quotation from this day</a>@endcan
                        <button type="button" data-day-close class="px-2 text-xl leading-none text-muted hover:text-ink" aria-label="Close">&times;</button>
                    </div>
                </div>
                <ul class="mt-4 space-y-2" data-day-list></ul>
            </div>

            <script type="application/json" data-availability-entries>@json((object) $calendar['entries'])</script>
            <script type="application/json" data-availability-config>@json(['createUrl' => auth()->user()->can('office') ? route('quotations.create') : null])</script>
        @endif
    </section>
</x-layouts.app>
