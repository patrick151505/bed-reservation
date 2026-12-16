<x-report-shell report="utilization" :range="$range" :searchable="false"
                note="Capacity = rentable beds today (owned minus in repair) × days in the period. Rented = beds × the booking days that fall inside the period. Revenue is pro-rated to those days.">
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Utilization" :value="$summary['rate'].'%'" :hint="number_format($summary['bed_days']).' of '.number_format($summary['capacity']).' bed-days'" />
        <x-stat label="Avg beds out per day" :value="number_format($summary['avg_out'], 1)" :hint="'of '.number_format($summary['rentable']).' rentable beds'" />
        <x-stat label="Idle bed-days" :value="number_format(max(0, $summary['capacity'] - $summary['bed_days']))" hint="Capacity not rented in this period" />
        <x-stat label="Revenue earned" :value="money($summary['revenue'])" hint="Bed lines, pro-rated to the period" />
    </div>

    <section class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="card">
            <h2 class="font-semibold">Utilization by bed type</h2>
            <p class="mb-4 text-xs text-muted">Share of available bed-days that were rented</p>
            <x-chart.hbars :data="$chart" :max="100" suffix="%" empty="Add products to see utilization." />
        </div>

        <div class="card xl:col-span-2">
            <h2 class="mb-4 font-semibold">Bed types</h2>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Bed type</th>
                            <th class="text-right">Rentable</th>
                            <th class="text-right">Capacity</th>
                            <th class="text-right">Rented</th>
                            <th class="text-right">Utilization</th>
                            <th class="text-right">Bookings</th>
                            <th class="text-right">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $r)
                            <tr>
                                <td class="min-w-44">
                                    <a href="{{ route('products.show', $r['id']) }}" class="font-medium hover:text-brand-dark">{{ $r['name'] }}</a>
                                    <span class="block text-xs text-muted">{{ $r['sku'] }}{{ $r['active'] ? '' : ' · inactive' }}</span>
                                </td>
                                <td class="text-right tabular-nums">{{ number_format($r['rentable']) }}</td>
                                <td class="text-right tabular-nums text-muted">{{ number_format($r['capacity']) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($r['bed_days']) }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ $r['rate'] }}%</td>
                                <td class="text-right tabular-nums">{{ number_format($r['bookings']) }}</td>
                                <td class="whitespace-nowrap text-right tabular-nums">{{ money($r['revenue']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-12 text-center text-muted">No bed types yet.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($rows->total() > 0)
                        <tfoot>
                            <tr class="font-semibold">
                                <td class="px-4 pt-4">Total</td>
                                <td class="px-4 pt-4 text-right tabular-nums">{{ number_format($summary['rentable']) }}</td>
                                <td class="px-4 pt-4 text-right tabular-nums">{{ number_format($summary['capacity']) }}</td>
                                <td class="px-4 pt-4 text-right tabular-nums">{{ number_format($summary['bed_days']) }}</td>
                                <td class="px-4 pt-4 text-right tabular-nums">{{ $summary['rate'] }}%</td>
                                <td></td>
                                <td class="whitespace-nowrap px-4 pt-4 text-right tabular-nums">{{ money($summary['revenue']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            <div class="no-print"><x-pagination :paginator="$rows" label="bed types" /></div>
        </div>
    </section>
</x-report-shell>
