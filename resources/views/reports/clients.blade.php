<x-report-shell report="clients" :range="$range" :search="$search"
                note="Bookings = accepted bookings whose rental starts in the period. Quotes / won = original quotes created in the period and how many were accepted.">
    <x-slot:filters>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-muted">Sort by</span>
            <select name="sort" data-auto-submit class="input !w-full sm:!w-44 !py-2.5">
                @foreach (['revenue' => 'Revenue', 'bookings' => 'Bookings', 'balance' => 'Balance', 'name' => 'Name'] as $key => $label)
                    <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </x-slot:filters>

    @php $revenue = (float) $totals->revenue; @endphp
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Clients who booked" :value="number_format((int) $totals->clients)" :hint="number_format((int) $totals->bookings).' '.Str::plural('booking', (int) $totals->bookings)" />
        <x-stat label="Revenue" :value="money($revenue)" :hint="(int) $totals->clients > 0 ? 'Avg '.money($revenue / $totals->clients).' per client' : null" />
        <x-stat label="Paid" :value="money($totals->paid)" />
        <x-stat label="Unpaid" :value="money(max(0, $revenue - $totals->paid))" :tone="$revenue - $totals->paid > 0 ? 'text-coral' : 'text-ink'" />
    </div>

    <section class="space-y-6">
        <div class="card">
            <h2 class="font-semibold">Top clients</h2>
            <p class="mb-4 text-xs text-muted">By booked revenue</p>
            <x-chart.hbars :data="$chart" format="money" empty="No bookings in this period." />
        </div>

        <div class="card">
            <h2 class="mb-4 font-semibold">Clients</h2>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Client</th>
                            <th class="text-right">Bookings</th>
                            <th class="text-right">Revenue</th>
                            <th class="text-right">Share</th>
                            <th class="text-right">Balance</th>
                            <th class="text-right">Quotes / won</th>
                            <th>Last start</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $r)
                            @php
                                $client = $clients[$r->client_id] ?? null;
                                $qs = $quoteStats[$r->client_id] ?? null;
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('clients.show', $r->client_id) }}" class="font-medium hover:text-brand-dark">{{ $client?->name ?? '—' }}</a>
                                    @if ($client?->pricingTier)
                                        <span class="block"><x-tier-badge :tier="$client->pricingTier" /></span>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">{{ number_format((int) $r->bookings) }}</td>
                                <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money($r->revenue) }}</td>
                                <td class="text-right tabular-nums text-muted">{{ $revenue > 0 ? round($r->revenue / $revenue * 100, 1) : 0 }}%</td>
                                <td @class(['whitespace-nowrap text-right tabular-nums', 'text-coral' => $r->balance > 0, 'text-muted' => $r->balance <= 0])>{{ money($r->balance) }}</td>
                                <td class="text-right tabular-nums">
                                    @if ($qs)
                                        {{ (int) $qs->quotes }} / {{ (int) $qs->won }}
                                        <span class="block text-xs text-muted">{{ round($qs->won / max(1, $qs->quotes) * 100) }}% won</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($r->last_start)->format('M d, Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-12 text-center text-muted">No client bookings start in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="no-print"><x-pagination :paginator="$rows" label="clients" /></div>
        </div>
    </section>
</x-report-shell>
