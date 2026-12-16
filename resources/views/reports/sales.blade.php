<x-report-shell report="sales" :range="$range" :search="$search"
                note="Booked revenue = accepted bookings, counted in the period their rental starts. Bed-days = beds × rental days.">
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Booked revenue" :value="money($summary['revenue'])" :change="$summary['change']"
                :hint="'vs '.money_short($summary['previous']).' previous period'" />
        <x-stat label="Bookings" :value="number_format($summary['bookings'])" :hint="'Avg '.money($summary['avg']).' each'" />
        <x-stat label="Beds rented" :value="number_format($summary['beds'])" :hint="number_format($summary['bed_days']).' bed-days'" />
        <x-stat label="Collected on these" :value="money($summary['paid'])" :hint="money($summary['balance']).' still unpaid'"
                :tone="$summary['balance'] > 0 ? 'text-ink' : 'text-emerald-600 dark:text-emerald-300'" />
    </div>

    <section class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <h2 class="font-semibold">Revenue by {{ $range->grouping() }}</h2>
            <p class="mb-4 text-xs text-muted">{{ $range->label() }}</p>
            <x-chart.bars :data="$chart" format="money" title="Booked revenue by {{ $range->grouping() }}" />
        </div>
        <div class="card">
            <h2 class="font-semibold">By bed type</h2>
            <p class="mb-4 text-xs text-muted">Revenue from bed lines (before add-ons, discount and tax)</p>
            <x-chart.hbars :data="$products" format="money" empty="No bookings in this period." />
        </div>
    </section>

    <div class="card">
        <h2 class="mb-4 font-semibold">Bookings</h2>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Client</th>
                        <th>Rental dates</th>
                        <th class="text-right">Days</th>
                        <th class="text-right">Beds</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Paid</th>
                        <th class="text-right">Balance</th>
                        <th>Payment</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($bookings as $q)
                        @php [, $payLabel, $payColor] = $q->paymentStatus() ?? [null, '—', 'gray']; @endphp
                        <tr>
                            <td><a href="{{ route('quotations.show', $q) }}" class="font-mono text-sm font-medium hover:text-brand-dark">{{ $q->quote_no }}</a></td>
                            <td>{{ $q->client?->name }}</td>
                            <td class="whitespace-nowrap">{{ $q->start_date->format('M d') }} – {{ $q->end_date->format('M d, Y') }}</td>
                            <td class="text-right tabular-nums">{{ $q->days }}</td>
                            <td class="text-right tabular-nums">{{ number_format((int) $q->beds) }}</td>
                            <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money($q->total) }}</td>
                            <td class="whitespace-nowrap text-right text-muted tabular-nums">{{ money($q->amount_paid) }}</td>
                            <td class="whitespace-nowrap text-right tabular-nums">{{ money($q->balance()) }}</td>
                            <td><x-badge :color="$payColor">{{ $payLabel }}</x-badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-12 text-center text-muted">No accepted bookings start in this period.</td></tr>
                    @endforelse
                </tbody>
                @if ($bookings->total() > 0)
                    <tfoot>
                        <tr class="font-semibold">
                            <td colspan="5" class="px-4 pt-4">Total · {{ number_format($summary['bookings']) }} {{ Str::plural('booking', $summary['bookings']) }}</td>
                            <td class="whitespace-nowrap px-4 pt-4 text-right tabular-nums">{{ money($summary['revenue']) }}</td>
                            <td class="whitespace-nowrap px-4 pt-4 text-right tabular-nums">{{ money($summary['paid']) }}</td>
                            <td class="whitespace-nowrap px-4 pt-4 text-right tabular-nums">{{ money($summary['balance']) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <div class="no-print"><x-pagination :paginator="$bookings" label="bookings" /></div>
    </div>
</x-report-shell>
