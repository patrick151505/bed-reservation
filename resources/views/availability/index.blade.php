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
    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as [$label, $value, $icon, $chip, $hint])
            <div class="card flex items-center gap-4 !p-5">
                <div class="grid size-11 shrink-0 place-items-center rounded-xl {{ $chip }}"><x-icon :name="$icon" class="size-5" /></div>
                <div class="min-w-0">
                    <p class="text-xl font-semibold leading-tight">{{ $value }}</p>
                    <p class="text-xs font-medium">{{ $label }}</p>
                    <p class="truncate text-[11px] text-muted">{{ $hint }}</p>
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

            <form method="GET" class="flex flex-wrap items-center gap-3">
                {{-- Span first: a clicked span button sends days again later and wins. --}}
                <input type="hidden" name="days" value="{{ $span }}">
                @if ($checkStart)
                    <input type="hidden" name="check_start" value="{{ $checkStart->toDateString() }}">
                    <input type="hidden" name="check_end" value="{{ $checkEnd->toDateString() }}">
                @endif
                <input type="date" name="from" value="{{ $from->toDateString() }}" onchange="this.form.submit()" class="input w-auto py-2" title="Jump to date">
                <div class="flex rounded-xl border border-line p-1">
                    @foreach (\App\Http\Controllers\AvailabilityController::SPANS as $value => $label)
                        <button name="days" value="{{ $value }}" @class(['rounded-lg px-3 py-1.5 text-xs font-medium transition',
                            'bg-brand text-white' => $span === $value, 'text-muted hover:text-ink' => $span !== $value])>{{ $label }}</button>
                    @endforeach
                </div>
                <select name="product" onchange="this.form.submit()" class="input w-auto py-2">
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
            <div class="overflow-x-auto rounded-2xl border border-line">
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
            <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-muted">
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
