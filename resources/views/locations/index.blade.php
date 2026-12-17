@php
    $stats = [
        ['In warehouses', $summary['good'], 'warehouse', 'bg-lavender/15 text-indigo dark:text-lavender', 'Good beds, ready to dispatch'],
        ['In repair', $summary['maintenance'], 'warning', 'bg-peach/20 text-amber-600 dark:text-peach', 'Maintenance, in warehouses'],
        ['At hotels / clients', $summary['at_clients'], 'truck', 'bg-brand/15 text-brand-dark', $summary['hotels'].' '.Str::plural('hotel', $summary['hotels']).' · avg '.$summary['avg_days'].' '.Str::plural('day', (int) ceil($summary['avg_days'])).' parked'],
        ['Overdue', $summary['overdue'], 'bell', 'bg-coral/10 text-coral', 'Past due date, still out'],
    ];
@endphp

<x-layouts.app title="Bed Locations" breadcrumb="Bed Locations">
    <x-page-header title="Bed Locations" subtitle="Where every bed is right now: in a warehouse or at a client">
        <x-slot:actions>
            <form method="GET">
                <select name="product" onchange="this.form.submit()" class="input w-auto py-2.5">
                    <option value="">All bed types</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}" @selected($productId === $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
            </form>
            @can('office')<a href="{{ route('warehouses.index') }}" class="btn-secondary">Warehouses</a>@endcan
        </x-slot:actions>
    </x-page-header>

    <section class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach ($stats as [$label, $value, $icon, $chip, $hint])
            <div class="card flex min-w-0 items-center gap-4 !p-3.5 sm:!p-5">
                <div class="hidden size-11 shrink-0 place-items-center rounded-xl sm:grid {{ $chip }}"><x-icon :name="$icon" class="size-5" /></div>
                <div class="min-w-0">
                    <p class="text-xl font-semibold leading-tight">{{ number_format($value) }}</p>
                    <p class="text-xs font-medium">{{ $label }}</p>
                    <p class="truncate text-[11px] text-muted">{{ $hint }}</p>
                </div>
            </div>
        @endforeach
    </section>

    {{-- Every bed type: where it is --}}
    @if ($fleet->isNotEmpty())
        <section class="card mb-6">
            <h2 class="font-semibold">Where are the beds?</h2>
            <p class="mb-4 mt-0.5 text-xs text-muted">Every bed of each type: ready in a warehouse, in repair, or out at a hotel.</p>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Bed type</th>
                            <th class="text-right">Total</th>
                            @foreach ($warehouses as $w)<th class="text-right">{{ $w->name }}</th>@endforeach
                            <th class="text-right">In repair</th>
                            <th class="text-right">At hotels</th>
                            <th class="w-56">Split</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($fleet as $row)
                            @php
                                $pct = fn ($n) => $row['total'] > 0 ? round($n / $row['total'] * 100, 1) : 0;
                            @endphp
                            <tr>
                                <td><p class="font-medium">{{ $row['product']->name }}</p><p class="font-mono text-xs text-muted">{{ $row['product']->sku }}</p></td>
                                <td class="text-right font-semibold">{{ number_format($row['total']) }}</td>
                                @foreach ($warehouses as $w)
                                    <td class="text-right">{{ number_format($row['per_warehouse'][$w->id] ?? 0) }}</td>
                                @endforeach
                                <td class="text-right text-amber-600 dark:text-peach">{{ number_format($row['repair']) }}</td>
                                <td class="text-right font-semibold text-brand-dark dark:text-brand">{{ number_format($row['at_hotels']) }}</td>
                                <td>
                                    <div class="flex h-2.5 overflow-hidden rounded-full bg-panel" title="Warehouses {{ $pct($row['warehouses']) }}% · Repair {{ $pct($row['repair']) }}% · At hotels {{ $pct($row['at_hotels']) }}%">
                                        <span class="bg-lavender" style="width: {{ $pct($row['warehouses']) }}%"></span>
                                        <span class="bg-peach" style="width: {{ $pct($row['repair']) }}%"></span>
                                        <span class="bg-brand" style="width: {{ $pct($row['at_hotels']) }}%"></span>
                                    </div>
                                    <p class="mt-1 text-[11px] text-muted">{{ $pct($row['at_hotels']) }}% out at hotels</p>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 flex flex-wrap gap-4 text-xs text-muted">
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-lavender"></span> In warehouses</span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-peach"></span> In repair</span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-brand"></span> At hotels</span>
            </p>
        </section>
    @endif

    <div class="space-y-6">
        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Warehouses --}}
            <section class="card">
                <h2 class="mb-4 font-semibold">Warehouses</h2>
                <div class="space-y-4">
                    @foreach ($warehouses as $warehouse)
                        <div>
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <p class="font-medium">{{ $warehouse->name }}</p>
                                @if ($warehouse->address)
                                    <a href="{{ $warehouse->mapUrl() }}" target="_blank" rel="noopener" class="text-muted hover:text-brand-dark" title="{{ $warehouse->address }}"><x-icon name="map-pin" class="size-4" /></a>
                                @endif
                            </div>
                            <ul class="space-y-1.5">
                                @forelse ($warehouse->stocks as $stock)
                                    <li class="flex items-center justify-between rounded-lg bg-panel px-3 py-2 text-sm">
                                        <span>{{ $stock->product->name }}</span>
                                        <span>
                                            <b>{{ number_format($stock->goodQuantity()) }}</b>
                                            @if ($stock->maintenance_quantity)<span class="text-xs text-amber-600 dark:text-peach"> +{{ number_format($stock->maintenance_quantity) }} repair</span>@endif
                                        </span>
                                    </li>
                                @empty
                                    <li class="rounded-lg bg-panel px-3 py-2 text-sm text-muted">Empty</li>
                                @endforelse
                            </ul>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Waiting to go out --}}
            <section class="card">
                <h2 class="mb-1 font-semibold">To Dispatch</h2>
                <p class="mb-4 text-xs text-muted">Bookings starting within 7 days, or late</p>
                <ul class="space-y-2">
                    @forelse ($toDeliver as ['quotation' => $q, 'status' => $st])
                        @php $late = $q->start_date->lt(today()); @endphp
                        <li class="flex items-center justify-between gap-3 rounded-xl bg-panel px-4 py-3">
                            <div class="min-w-0">
                                <a href="{{ route('quotations.show', $q) }}" class="block truncate font-medium hover:text-brand-dark">{{ $q->client->name }}</a>
                                <p @class(['text-xs', 'text-coral' => $late, 'text-muted' => ! $late])>
                                    {{ $late ? 'Was due' : 'Due' }} {{ $q->start_date->isToday() ? 'today' : $q->start_date->format('D, M j') }} · {{ $q->quote_no }}
                                </p>
                            </div>
                            <span class="shrink-0 text-sm font-semibold">{{ number_format($st['to_deliver']) }}</span>
                        </li>
                    @empty
                        <li class="rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted">Nothing to dispatch this week.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        {{-- At hotels --}}
        <section class="card">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">At Hotels</h2>
                    <p class="text-xs text-muted">Beds parked at each hotel now, and for how many days</p>
                </div>
                <form method="GET" class="flex flex-wrap items-center gap-2">
                    @if ($productId)<input type="hidden" name="product" value="{{ $productId }}">@endif
                    <div class="relative">
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search hotel…"
                               class="w-48 rounded-xl border border-line bg-surface py-2 pl-9 pr-3 text-sm outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
                    </div>
                    <select name="sort" onchange="this.form.submit()" class="rounded-xl border border-line bg-surface px-3 py-2 text-sm outline-none focus:border-brand">
                        @foreach (['overdue' => 'Overdue first', 'longest' => 'Longest parked', 'beds' => 'Most beds', 'name' => 'Hotel name'] as $key => $label)
                            <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <label class="flex items-center gap-2 rounded-xl border border-line px-3 py-2 text-sm">
                        <input type="checkbox" name="overdue" value="1" onchange="this.form.submit()" @checked(request()->boolean('overdue')) class="accent-coral"> Overdue only
                    </label>
                </form>
            </div>

            <div class="space-y-4">
                @forelse ($hotels as $hotel)
                    <div @class(['rounded-2xl border p-4', 'border-coral/40 bg-coral/5' => $hotel['overdue_beds'] > 0, 'border-line' => $hotel['overdue_beds'] === 0])>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand/15 text-brand-dark dark:text-brand"><x-icon name="building" class="size-5" /></span>
                                <div class="min-w-0">
                                    @can('office')<a href="{{ route('clients.show', $hotel['client']) }}" class="font-semibold hover:text-brand-dark">{{ $hotel['client']->name }}</a>@else<span class="font-semibold">{{ $hotel['client']->name }}</span>@endcan
                                    <p class="text-xs text-muted">
                                        {{ $hotel['bookings']->count() }} {{ Str::plural('booking', $hotel['bookings']->count()) }}
                                        @if ($hotel['since']) · first bed arrived {{ $hotel['since']->format('M j, Y') }} @endif
                                        @if ($hotel['client']->phone) · {{ $hotel['client']->phone }} @endif
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-5 text-right">
                                <div>
                                    <p class="text-2xl font-semibold leading-none">{{ number_format($hotel['total']) }}</p>
                                    <p class="mt-1 text-xs text-muted">{{ Str::plural('bed', $hotel['total']) }} here</p>
                                </div>
                                <div>
                                    <p class="text-2xl font-semibold leading-none">{{ $hotel['longest'] }}</p>
                                    <p class="mt-1 text-xs text-muted">{{ Str::plural('day', $hotel['longest']) }} parked</p>
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2 text-xs">
                            @foreach ($hotel['beds'] as $product => $qty)
                                <span class="rounded-full bg-panel px-3 py-1"><b>{{ $product }}</b> × {{ number_format($qty) }}</span>
                            @endforeach
                            @if ($hotel['overdue_beds'] > 0)
                                <x-badge color="red">{{ number_format($hotel['overdue_beds']) }} overdue · up to {{ $hotel['max_overdue'] }} {{ Str::plural('day', $hotel['max_overdue']) }} late</x-badge>
                            @endif
                        </div>

                        <div class="mt-3 overflow-x-auto">
                            <table class="table text-sm">
                                <thead><tr><th>Booking</th><th>Beds</th><th class="text-right">Qty</th><th>Arrived</th><th class="text-right">Days parked</th><th>Due back</th></tr></thead>
                                <tbody>
                                    @foreach ($hotel['bookings'] as $row)
                                        @php $q = $row['quotation']; @endphp
                                        <tr>
                                            <td>
                                                <a href="{{ route('quotations.show', $q) }}" class="font-mono text-xs hover:text-brand-dark">{{ $q->quote_no }}</a>
                                                @if ($q->delivery_address)
                                                    <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($q->delivery_address) }}" target="_blank" rel="noopener"
                                                       class="mt-0.5 flex max-w-56 items-center gap-1 truncate text-xs text-muted hover:text-brand-dark" title="{{ $q->delivery_address }}">
                                                        <x-icon name="map-pin" class="size-3.5 shrink-0" /> <span class="truncate">{{ $q->delivery_address }}</span>
                                                    </a>
                                                @endif
                                            </td>
                                            <td class="text-xs">{{ $row['beds']->map(fn ($b) => $b['product'].' × '.number_format($b['qty']))->join(', ') }}</td>
                                            <td class="text-right font-semibold">{{ number_format($row['total']) }}</td>
                                            <td class="whitespace-nowrap">{{ $row['since']?->format('M j, Y') ?? '—' }}</td>
                                            <td class="text-right font-semibold">{{ $row['days_parked'] }}</td>
                                            <td class="whitespace-nowrap">
                                                @if ($row['overdue'])
                                                    <span class="font-medium text-coral">{{ $q->end_date->format('M j') }} · {{ $row['days_overdue'] }} {{ Str::plural('day', $row['days_overdue']) }} late</span>
                                                @else
                                                    {{ $q->end_date->format('M j, Y') }}
                                                    <span class="block text-xs text-muted">{{ $row['days_left'] === 0 ? 'today' : 'in '.$row['days_left'].' '.Str::plural('day', $row['days_left']) }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <p class="rounded-xl bg-panel py-10 text-center text-sm text-muted">
                        {{ request('search') || request('overdue') ? 'No hotels match this filter.' : 'No beds are out at hotels right now.' }}
                    </p>
                @endforelse
            </div>
            <x-pagination :paginator="$hotels" label="hotels" />
        </section>
    </div>
</x-layouts.app>
