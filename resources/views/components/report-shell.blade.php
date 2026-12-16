{{--
    Shared frame for every report: title, report tabs, the date-range / search filters,
    Export CSV + Print, and a header that only shows on paper.
--}}
@props(['report', 'range' => null, 'search' => null, 'searchable' => true, 'note' => null])

@php
    [$title, $subtitle] = \App\Http\Controllers\ReportController::REPORTS[$report];
    $keep = array_filter(request()->only(['range', 'from', 'to', 'search', 'method', 'sort']), fn ($v) => $v !== null && $v !== '');
    $tabQuery = $range ? $range->query() : array_intersect_key($keep, array_flip(['range', 'from', 'to']));
@endphp

<x-layouts.app :title="$title.' Report'" breadcrumb="Reports">
    {{-- Paper header --}}
    <div class="print-only mb-6 border-b border-line pb-4">
        <div class="flex items-center justify-between">
            <x-logo class="h-9" />
            <p class="text-right text-xs text-muted">Printed {{ now()->format('M d, Y g:i A') }}<br>by {{ auth()->user()->name }}</p>
        </div>
        <h1 class="mt-4 text-xl font-semibold">{{ $title }} Report</h1>
        <p class="text-sm text-muted">{{ $range ? $range->label() : 'As of '.today()->format('M d, Y') }}@if ($search) · Client: “{{ $search }}”@endif</p>
    </div>

    <div class="no-print">
        <x-page-header :title="$title" :subtitle="$subtitle">
            <x-slot:actions>
                <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null, 'per_page' => null]) }}" class="btn-secondary">
                    <x-icon name="download" class="size-4" /> Export CSV
                </a>
                <button type="button" data-print class="btn-secondary">
                    <x-icon name="printer" class="size-4" /> Print
                </button>
            </x-slot:actions>
        </x-page-header>

        {{-- Report tabs (keep the chosen dates when switching) --}}
        <nav class="scroll-tabs no-print mb-5 gap-1 rounded-xl bg-surface p-1 text-sm shadow-sm">
            @foreach (\App\Http\Controllers\ReportController::REPORTS as $key => [$label, , $icon])
                <a href="{{ route('reports.'.$key, $key === 'aging' ? [] : $tabQuery) }}"
                   aria-current="{{ $report === $key ? 'page' : 'false' }}"
                   @class(['inline-flex items-center gap-2 rounded-lg px-4 py-2 font-medium transition',
                           'bg-brand text-white shadow-sm' => $report === $key, 'text-muted hover:bg-panel hover:text-ink' => $report !== $key])>
                    <x-icon :name="$icon" class="size-4" /> {{ $label }}
                </a>
            @endforeach
        </nav>

        {{-- Filters --}}
        <form method="GET" data-report-filters class="card mb-6 flex flex-wrap items-end gap-3 !py-4">
            @if ($range)
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">Period</span>
                    <select name="range" class="input !w-full sm:!w-44 !py-2.5">
                        @foreach (\App\Support\ReportRange::PRESETS as $key => $label)
                            <option value="{{ $key }}" @selected($range->preset === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">From</span>
                    <input type="date" name="from" value="{{ $range->fromDate() }}" class="input !w-full sm:!w-40 !py-2.5">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">To</span>
                    <input type="date" name="to" value="{{ $range->to->toDateString() }}" class="input !w-full sm:!w-40 !py-2.5">
                </label>
            @endif

            @if ($searchable)
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-muted">Client</span>
                    <span class="relative block">
                        <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted" />
                        <input type="search" name="search" value="{{ $search }}" placeholder="Client name…" maxlength="100" class="input !w-full sm:!w-56 !py-2.5 !pl-10">
                    </span>
                </label>
            @endif

            {{ $filters ?? '' }}

            <button type="submit" class="btn-primary !py-2.5">Apply</button>
            @if ($keep)
                <a href="{{ route('reports.'.$report) }}" class="pb-2.5 text-sm text-muted hover:text-ink">Reset</a>
            @endif

            <p class="ml-auto pb-2.5 text-sm text-muted">
                @if ($range)
                    <b class="text-ink">{{ $range->label() }}</b> · {{ number_format($range->days()) }} {{ \Illuminate\Support\Str::plural('day', $range->days()) }}
                @else
                    As of <b class="text-ink">{{ today()->format('M d, Y') }}</b>
                @endif
            </p>
        </form>
    </div>

    {{ $slot }}

    @if ($note)
        <p class="mt-4 text-xs text-muted">{{ $note }}</p>
    @endif
</x-layouts.app>
