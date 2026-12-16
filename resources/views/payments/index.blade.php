<x-layouts.app title="Balances & Payments" breadcrumb="Clients">
    <x-page-header title="Balances & Payments" subtitle="What clients still owe on accepted bookings, and the payments received" />

    {{-- Totals for everything matching the search --}}
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach ([
            ['Outstanding', money($totals->outstanding), number_format((int) $totals->open_count).' open '.\Illuminate\Support\Str::plural('booking', (int) $totals->open_count), 'text-ink', 'outstanding'],
            ['Overdue', money($totals->overdue), number_format((int) $totals->overdue_count).' past the due date', (float) $totals->overdue > 0 ? 'text-coral' : 'text-muted', 'overdue'],
            ['Not yet due', money(max(0, $totals->outstanding - $totals->overdue)), 'Within the credit term', 'text-ink', 'outstanding'],
            ['Collected this month', money($totals->collected_month), now()->format('F Y'), 'text-emerald-600 dark:text-emerald-300', 'payments'],
        ] as [$label, $value, $hint, $tone, $link])
            <a href="{{ route('payments.index', array_filter(['tab' => $link, 'search' => $search])) }}" class="card block !p-4 transition hover:-translate-y-0.5 sm:!p-5">
                <p class="text-xs uppercase tracking-wide text-muted">{{ $label }}</p>
                <p class="mt-1 text-lg font-semibold [overflow-wrap:anywhere] sm:text-2xl {{ $tone }}">{{ $value }}</p>
                <p class="mt-0.5 text-xs text-muted">{{ $hint }}</p>
            </a>
        @endforeach
    </div>

    <div class="card">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <nav class="scroll-tabs max-w-full gap-1 rounded-xl bg-panel p-1 text-sm">
                @foreach (['outstanding' => 'Outstanding', 'overdue' => 'Overdue', 'paid' => 'Fully paid', 'payments' => 'Payments received'] as $key => $label)
                    <a href="{{ route('payments.index', array_filter(['tab' => $key, 'search' => $search])) }}"
                       aria-current="{{ $tab === $key ? 'page' : 'false' }}"
                       @class(['rounded-lg px-4 py-2 font-medium transition',
                               'bg-surface text-ink shadow-sm' => $tab === $key, 'text-muted hover:text-ink' => $tab !== $key])>{{ $label }}</a>
                @endforeach
            </nav>

            <form method="GET" class="flex w-full items-center gap-3 sm:w-auto">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="relative min-w-0 flex-1 sm:flex-none">
                    <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted" />
                    <input type="search" name="search" value="{{ $search }}" placeholder="Search client…"
                           class="w-full sm:w-64 rounded-xl border border-line bg-surface py-2.5 pl-10 pr-4 text-sm outline-none transition focus:border-brand focus:ring-4 focus:ring-brand/15">
                </div>
                @if ($search !== '')
                    <a href="{{ route('payments.index', ['tab' => $tab]) }}" class="text-sm text-muted hover:text-ink">Clear</a>
                @endif
            </form>
        </div>

        @if ($tab === 'payments')
            @include('payments._table', ['payments' => $rows, 'showBooking' => true, 'showClient' => true])
            <x-pagination :paginator="$rows" label="payments" />
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Client</th>
                            <th>Booking</th>
                            <th>Rental dates</th>
                            <th>Due date</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Paid</th>
                            <th class="text-right">Balance</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $q)
                            @php [, $payLabel, $payColor] = $q->paymentStatus(); @endphp
                            <tr>
                                <td><a href="{{ route('clients.show', $q->client_id) }}" class="font-medium hover:text-brand-dark">{{ $q->client?->name }}</a></td>
                                <td class="font-mono text-sm">{{ $q->quote_no }}</td>
                                <td class="whitespace-nowrap">{{ $q->start_date->format('M d') }} – {{ $q->end_date->format('M d, Y') }}</td>
                                <td @class(['whitespace-nowrap', 'font-medium text-coral' => $q->isOverdue()])>
                                    {{ $q->due_date?->format('M d, Y') ?? '—' }}
                                    @if ($q->isOverdue())
                                        <span class="block text-xs">{{ (int) $q->due_date->diffInDays(today()) }} days late</span>
                                    @elseif ($q->balance() > 0 && $q->due_date)
                                        <span class="block text-xs text-muted">{{ $q->due_date->isToday() ? 'Due today' : 'in '.(int) today()->diffInDays($q->due_date).' days' }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-right">{{ money($q->total) }}</td>
                                <td class="whitespace-nowrap text-right text-muted">{{ money($q->amount_paid) }}</td>
                                <td class="whitespace-nowrap text-right font-semibold">{{ money($q->balance()) }}</td>
                                <td><x-badge :color="$payColor">{{ $payLabel }}</x-badge></td>
                                <td class="text-right">
                                    <a href="{{ route('quotations.show', $q) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-brand/10 px-3 py-1.5 text-xs font-medium text-brand-dark transition hover:bg-brand hover:text-white dark:text-brand dark:hover:text-white">
                                        <x-icon name="eye" class="size-4" /> View
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-12 text-center text-muted">
                                    {{ ['outstanding' => 'No unpaid bookings. Everyone is paid up.', 'overdue' => 'Nothing overdue.', 'paid' => 'No fully paid bookings yet.'][$tab] }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-pagination :paginator="$rows" label="bookings" />
        @endif
    </div>
</x-layouts.app>
