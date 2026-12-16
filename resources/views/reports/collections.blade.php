<x-report-shell report="collections" :range="$range" :search="$search" note="Payments are counted on the date they were received.">
    <x-slot:filters>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-muted">Method</span>
            <select name="method" data-auto-submit class="input !w-full sm:!w-44 !py-2.5">
                <option value="">All methods</option>
                @foreach (\App\Models\Payment::METHODS as $key => $label)
                    <option value="{{ $key }}" @selected($method === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </x-slot:filters>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-3">
        <x-stat label="Collected" :value="money($summary['total'])" :change="$summary['change']"
                :hint="'vs '.money_short($summary['previous']).' previous period'" tone="text-emerald-600 dark:text-emerald-300" />
        <x-stat label="Payments" :value="number_format($summary['count'])" :hint="'Avg '.money($summary['avg']).' each'" />
        <x-stat label="Still owed (all time)" :value="money($summary['outstanding'])"
                hint="Open balances today · see Receivables Aging" />
    </div>

    <section class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <h2 class="font-semibold">Collected by {{ $range->grouping() }}</h2>
            <p class="mb-4 text-xs text-muted">{{ $range->label() }}</p>
            <x-chart.bars :data="$chart" format="money" title="Payments collected by {{ $range->grouping() }}" />
        </div>
        <div class="card">
            <h2 class="font-semibold">By payment method</h2>
            <p class="mb-4 text-xs text-muted">Share of what was collected</p>
            <x-chart.hbars :data="$methods" format="money" empty="No payments in this period." />
        </div>
    </section>

    <div class="card">
        <h2 class="mb-4 font-semibold">Payments received</h2>
        @include('payments._table', ['payments' => $payments, 'showBooking' => true, 'showClient' => true, 'readOnly' => true])
        <div class="no-print"><x-pagination :paginator="$payments" label="payments" /></div>
    </div>
</x-report-shell>
