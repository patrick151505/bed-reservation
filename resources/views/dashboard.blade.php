@php
    $change = $kpi['revenue_change'];
    $cards = [
        ['label' => 'Revenue this month', 'value' => money_short($kpi['revenue_month']), 'icon' => 'chart', 'bg' => 'bg-lavender',
            'sub' => [['Last month', money_short($kpi['revenue_last'])], ['Change', $change === null ? '—' : ($change >= 0 ? '▲ ' : '▼ ').abs($change).'%']]],
        ['label' => 'Beds out now', 'value' => number_format($kpi['beds_out']), 'icon' => 'truck', 'bg' => 'bg-coral',
            'sub' => [['Utilization', $kpi['utilization'].'%'], ['Rentable', number_format($kpi['rentable'])]]],
        ['label' => 'Active bookings', 'value' => number_format($kpi['active_bookings']), 'icon' => 'clipboard', 'bg' => 'bg-indigo',
            'sub' => [['Clients', number_format($kpi['clients'])], ['Avg length', $kpi['avg_days'] ? $kpi['avg_days'].' days' : '—']]],
        ['label' => 'Win rate · 90 days', 'value' => $kpi['win_rate'] === null ? '—' : $kpi['win_rate'].'%', 'icon' => 'tag', 'bg' => 'bg-peach',
            'sub' => [['Won', $kpi['won'].' of '.$kpi['decided']], ['Avg booking', $kpi['avg_booking'] ? money_short($kpi['avg_booking']) : '—']]],
    ];
    $tiles = [
        ['Receivables', money_short($kpi['receivable']), $kpi['receivable_count'] ? 'unpaid on '.$kpi['receivable_count'].' '.Str::plural('booking', $kpi['receivable_count']) : 'All bookings are paid', 'cash', 'bg-indigo/15 text-indigo dark:text-lavender', route('payments.index')],
        ['Overdue payments', money_short($kpi['payment_overdue']), $kpi['payment_overdue_count'] ? 'past due on '.$kpi['payment_overdue_count'].' '.Str::plural('booking', $kpi['payment_overdue_count']) : 'No one is past due', 'warning', $kpi['payment_overdue'] > 0 ? 'bg-coral/15 text-coral' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300', route('payments.index', ['tab' => 'overdue'])],
        ['Open pipeline', money_short($kpi['pipeline_value']), $kpi['pipeline_count'].' '.Str::plural('quote', $kpi['pipeline_count']).' waiting for an answer', 'document', 'bg-brand/15 text-brand-dark', route('quotations.index', ['status' => ['draft', 'sent']])],
        ['Overdue returns', number_format($kpi['overdue_beds']), $kpi['overdue_bookings'] ? 'beds on '.$kpi['overdue_bookings'].' '.Str::plural('booking', $kpi['overdue_bookings']) : 'Everything is back on time', 'bell', $kpi['overdue_beds'] ? 'bg-coral/15 text-coral' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300', route('locations.index')],
        ['In repair', number_format($kpi['in_repair']), 'Damaged beds in maintenance', 'warning', 'bg-peach/25 text-amber-600 dark:text-peach', route('products.index')],
        ['Lost this year', number_format($kpi['lost_year']), 'Beds not returned by clients', 'bed', 'bg-lavender/15 text-indigo dark:text-lavender', route('locations.index')],
    ];
    $peakDay = collect($capacityChart['days'])->sortByDesc('value')->first();

    // Warehouse users don't see money: no revenue, win rate, receivables or pipeline value.
    $office = auth()->user()->can('office');
    if (! $office) {
        $cards = [$cards[1], $cards[2]];
        $tiles = array_values(array_filter($tiles, fn ($t) => ! in_array($t[0], ['Receivables', 'Overdue payments', 'Open pipeline'], true)));
        $tiles = array_map(fn ($t) => $t[0] === 'In repair' ? array_replace($t, [5 => route('locations.index')]) : $t, $tiles);
    }
@endphp

<x-layouts.app title="Dashboard" breadcrumb="Overview">
    {{-- Admins: backup failed or is overdue --}}
    @can('admin')
        @if ($backupWarning = \App\Services\Backup::warning())
            <a href="{{ route('backups.index') }}" class="mb-5 flex items-center gap-3 rounded-2xl border border-coral/20 bg-coral/10 px-5 py-3 text-sm text-coral transition hover:bg-coral/15">
                <x-icon name="warning" class="size-5 shrink-0" />
                <span class="flex-1"><b>Backup:</b> {{ $backupWarning }}</span>
                <span class="shrink-0 font-medium">Open Backups →</span>
            </a>
        @endif
    @endcan
    {{-- Headline KPIs --}}
    <section @class(['grid grid-cols-2 gap-3 sm:gap-5', 'xl:grid-cols-4' => $office])>
        @foreach ($cards as $stat)
            <div class="{{ $stat['bg'] }} flex min-w-0 items-start gap-4 rounded-2xl p-3.5 text-white shadow-[var(--shadow-soft)] sm:p-5">
                <div class="hidden size-12 shrink-0 place-items-center rounded-xl bg-white/20 sm:grid">
                    <x-icon :name="$stat['icon']" class="size-6" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xl font-semibold leading-tight [overflow-wrap:anywhere] sm:text-2xl">{{ $stat['value'] }}</p>
                        <x-icon :name="$stat['icon']" class="size-5 shrink-0 opacity-80 sm:hidden" />
                    </div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide sm:text-xs">{{ $stat['label'] }}</p>
                    <dl class="mt-2 space-y-0.5 text-[11px] opacity-90">
                        @foreach ($stat['sub'] as [$name, $count])
                            <div class="flex justify-between gap-2 sm:justify-start sm:gap-4"><dt class="truncate sm:w-20">{{ $name }}</dt><dd class="shrink-0 font-semibold">{{ $count }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            </div>
        @endforeach
    </section>

    {{-- Secondary KPIs --}}
    <section class="mt-3 grid grid-cols-2 gap-3 sm:mt-5 sm:gap-4 xl:grid-cols-3">
        @foreach ($tiles as [$label, $value, $hint, $icon, $chip, $url])
            <a href="{{ $url }}" class="card flex min-w-0 items-center gap-4 !p-3.5 transition hover:ring-2 hover:ring-brand/30 sm:!p-4">
                <div class="hidden size-10 shrink-0 place-items-center rounded-xl sm:grid {{ $chip }}"><x-icon :name="$icon" class="size-5" /></div>
                <div class="min-w-0">
                    <p class="text-lg font-semibold leading-tight">{{ $value }}</p>
                    <p class="text-xs font-medium">{{ $label }}</p>
                    <p class="truncate text-[11px] text-muted">{{ $hint }}</p>
                </div>
            </a>
        @endforeach
    </section>

    {{-- Revenue + needs attention --}}
    <section class="mt-6 grid gap-6 xl:grid-cols-3">
        @if ($office)
        <div class="card xl:col-span-2">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="font-semibold">Booked Revenue</h2>
                    <p class="text-xs text-muted">Accepted bookings by the month the rental starts · last 12 months</p>
                </div>
                <p class="text-sm text-muted">Total <b class="text-ink">{{ money_short(array_sum(array_column($revenueChart, 'value'))) }}</b></p>
            </div>
            <x-chart.bars :data="collect($revenueChart)->map(fn ($m) => $m + ['note' => $m['count'].' '.Str::plural('booking', $m['count'])])->all()"
                          format="money" title="Booked revenue per month, last 12 months" />
        </div>
        @endif

        <div @class(['card flex flex-col', 'xl:col-span-3' => ! $office])>
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-semibold">Needs Attention</h2>
                <a href="{{ route('notifications.index') }}" class="text-sm font-medium text-brand-dark hover:underline">View all</a>
            </div>
            @if ($alerts->isEmpty())
                <div class="flex flex-1 flex-col items-center justify-center rounded-xl bg-panel px-4 py-8 text-center">
                    <div class="grid size-12 place-items-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300"><x-icon name="bell" /></div>
                    <p class="mt-3 text-sm font-medium">All clear</p>
                    <p class="mt-1 text-xs text-muted">Reminders you turn on in Settings show here.</p>
                </div>
            @else
                <ul class="space-y-2">
                    @foreach ($alerts as $note)
                        @php [$toneClass, $toneIcon] = \App\Services\Notifications::TONES[$note['tone']] ?? \App\Services\Notifications::TONES['cyan']; @endphp
                        <li>
                            <a href="{{ route('notifications.open', $note['key']) }}" class="flex items-center gap-3 rounded-xl bg-panel px-3 py-2.5 transition hover:bg-brand/5">
                                <span class="grid size-8 shrink-0 place-items-center rounded-lg {{ $toneClass }}"><x-icon :name="$toneIcon" class="size-4" /></span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium">{{ $note['title'] }}</span>
                                    <span class="block truncate text-xs text-muted">{{ $note['body'] }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- Capacity + top clients --}}
    <section class="mt-6 grid gap-6 xl:grid-cols-3">
        <div @class(['card', 'xl:col-span-2' => $office, 'xl:col-span-3' => ! $office])>
            <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="font-semibold">Beds Booked · Next 30 Days</h2>
                    <p class="text-xs text-muted">All bed types, including buffer days and overdue returns, against rentable stock</p>
                </div>
                <a href="{{ route('availability.index', ['days' => 30]) }}" class="text-sm font-medium text-brand-dark hover:underline">Open calendar →</a>
            </div>
            <x-chart.area :days="$capacityChart['days']" :capacity="$capacityChart['capacity']" title="Beds booked per day for the next 30 days" />
            @if ($peakDay)
                <p class="mt-3 text-sm text-muted">
                    Busiest day: <b class="text-ink">{{ $peakDay['full'] }}</b> with {{ number_format($peakDay['value']) }} booked
                    ({{ $capacityChart['capacity'] > 0 ? round($peakDay['value'] / $capacityChart['capacity'] * 100) : 0 }}% of stock).
                </p>
            @endif
        </div>

        @if ($office)
        <div class="card">
            <h2 class="font-semibold">Top Clients</h2>
            <p class="mb-4 text-xs text-muted">Booked revenue, last 12 months</p>
            <x-chart.hbars :data="collect($topClients)->map(fn ($c) => $c + ['note' => $c['count'].' '.Str::plural('booking', $c['count'])])->all()"
                           format="money" empty="No bookings yet." />
        </div>
        @endif
    </section>

    {{-- Schedule --}}
    <section class="card mt-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">Dispatch &amp; Return Schedule · next 7 days</h2>
            <a href="{{ route('locations.index') }}" class="text-sm font-medium text-brand-dark hover:underline">Bed locations →</a>
        </div>
        @if ($schedule->isEmpty())
            <div class="rounded-xl bg-panel px-4 py-10 text-center text-sm text-muted">Nothing to dispatch or collect in the next 7 days.</div>
        @else
            <div class="grid gap-2 lg:grid-cols-2">
                @foreach ($schedule as $row)
                    <a href="{{ route('quotations.show', $row['quotation']) }}" class="flex items-center gap-3 rounded-xl bg-panel px-3 py-3 transition hover:bg-brand/5 sm:gap-4 sm:px-4">
                        <div class="w-10 shrink-0 text-center sm:w-12">
                            <p class="text-[11px] uppercase text-muted">{{ $row['date']->format('M') }}</p>
                            <p class="text-xl font-semibold leading-none">{{ $row['date']->format('d') }}</p>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <x-badge :color="$row['type'] === 'Dispatch' ? 'cyan' : 'purple'">{{ $row['type'] }}</x-badge>
                                @if ($row['late'])<x-badge color="red">Late</x-badge>@elseif ($row['date']->isToday())<x-badge color="amber">Today</x-badge>@endif
                                <p class="min-w-0 truncate text-sm font-medium">{{ $row['quotation']->client->name }}</p>
                            </div>
                            <p class="mt-0.5 truncate text-xs text-muted">{{ $row['quotation']->quote_no }} · {{ $row['quotation']->delivery_address ?: 'No address' }}</p>
                        </div>
                        <p class="shrink-0 text-sm font-semibold">{{ number_format($row['beds']) }} {{ Str::plural('bed', $row['beds']) }}</p>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</x-layouts.app>
