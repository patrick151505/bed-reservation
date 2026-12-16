<x-report-shell report="aging" :search="$search"
                note="Open balances on accepted bookings today, grouped by how many days they are past their due date (rental start + credit term).">
    <x-slot:filters>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-muted">Sort by</span>
            <select name="sort" data-auto-submit class="input !w-full sm:!w-48 !py-2.5">
                @foreach (['balance' => 'Biggest balance', 'overdue' => 'Most overdue amount', 'oldest' => 'Oldest due date'] as $key => $label)
                    <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </x-slot:filters>

    @php $grand = (float) $totals->balance; @endphp
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-3 xl:grid-cols-6">
        <x-stat label="Total owed" :value="money($grand)" :hint="number_format((int) $totals->n).' open '.Str::plural('booking', (int) $totals->n)" />
        @foreach ($buckets as $key => $label)
            @php $amount = (float) $totals->{$key}; @endphp
            <x-stat :label="$label" :value="money($amount)"
                    :hint="($grand > 0 ? round($amount / $grand * 100) : 0).'% of total'"
                    :tone="$key === 'current' || $amount == 0 ? 'text-ink' : 'text-coral'" />
        @endforeach
    </div>

    <div class="card">
        <h2 class="mb-4 font-semibold">By client</h2>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th class="text-right">Open</th>
                        @foreach ($buckets as $label)
                            <th class="whitespace-nowrap text-right">{{ $label }}</th>
                        @endforeach
                        <th class="text-right">Balance</th>
                        <th>Oldest due</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php $client = $clients[$r->client_id] ?? null; @endphp
                        <tr>
                            <td>
                                <a href="{{ route('clients.show', $r->client_id) }}" class="font-medium hover:text-brand-dark">{{ $client?->name ?? '—' }}</a>
                                <span class="block text-xs text-muted">{{ $client?->termLabel() }}</span>
                            </td>
                            <td class="text-right tabular-nums">{{ number_format((int) $r->n) }}</td>
                            @foreach ($buckets as $key => $label)
                                @php $v = (float) $r->{$key}; @endphp
                                <td @class(['whitespace-nowrap text-right tabular-nums', 'text-muted' => $v == 0, 'font-medium text-coral' => $v > 0 && $key !== 'current'])>
                                    {{ $v == 0 ? '—' : money($v) }}
                                </td>
                            @endforeach
                            <td class="whitespace-nowrap text-right font-semibold tabular-nums">{{ money($r->balance) }}</td>
                            <td class="whitespace-nowrap">{{ $r->oldest_due ? \Illuminate\Support\Carbon::parse($r->oldest_due)->format('M d, Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-12 text-center text-muted">Nothing owed. Every accepted booking is fully paid.</td></tr>
                    @endforelse
                </tbody>
                @if ($rows->total() > 0)
                    <tfoot>
                        <tr class="font-semibold">
                            <td class="px-4 pt-4">Total</td>
                            <td class="px-4 pt-4 text-right tabular-nums">{{ number_format((int) $totals->n) }}</td>
                            @foreach ($buckets as $key => $label)
                                <td class="whitespace-nowrap px-4 pt-4 text-right tabular-nums">{{ money($totals->{$key}) }}</td>
                            @endforeach
                            <td class="whitespace-nowrap px-4 pt-4 text-right tabular-nums">{{ money($grand) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <div class="no-print"><x-pagination :paginator="$rows" label="clients" /></div>
    </div>
</x-report-shell>
