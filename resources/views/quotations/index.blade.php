<x-layouts.app title="Quotations" breadcrumb="Quotations">
    @php
        $statusOptions = collect(\App\Models\Quotation::STATUSES)
            ->map(fn ($s, $key) => ['label' => $s[0], 'color' => $s[1]])
            ->put('expired', ['label' => 'Expired', 'color' => 'amber']);
        $datePresets = ['' => 'All time', 'today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'custom' => 'Custom range'];
        $currentDate = array_key_exists(request('date'), $datePresets) ? request('date') : '';
        $statusText = match (count($statuses)) {
            0 => 'All statuses',
            1 => $statusOptions[$statuses[0]]['label'],
            default => count($statuses).' statuses',
        };
        $hasFilters = $statuses || $from || request('search');
        $dropdown = 'absolute inset-x-0 z-30 sm:right-auto mt-2 rounded-2xl border border-line bg-surface p-4 shadow-[var(--shadow-soft)]';
        $trigger = 'flex cursor-pointer list-none items-center gap-2 rounded-xl border border-line bg-surface px-4 py-2.5 text-sm transition hover:border-brand [&::-webkit-details-marker]:hidden';
    @endphp

    <x-page-header title="Quotations" subtitle="Create quotes, send them, and accept to book the beds">
        <x-slot:actions>
            @can('office')<a href="{{ route('quotations.create') }}" class="btn-primary">+ New Quotation</a>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        {{-- Filters --}}
        <form method="GET" data-filter-form class="relative mb-5 flex flex-wrap items-center gap-3">
            {{-- Search --}}
            <div class="relative">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Search quote no., client, P.O. or S.O.…"
                       class="w-full sm:w-64 rounded-xl border border-line bg-surface py-2.5 pl-10 pr-4 text-sm outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
            </div>

            {{-- Status: dropdown with checkboxes --}}
            <details class="sm:relative">
                <summary class="{{ $trigger }} {{ $statuses ? 'border-brand text-brand-dark' : '' }}">
                    <x-icon name="clipboard" class="size-4" />
                    <span>{{ $statusText }}</span>
                    <svg class="size-4 text-muted" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                </summary>
                <div class="{{ $dropdown }} sm:w-64">
                    <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted">Status</p>
                    <div class="space-y-1">
                        @foreach ($statusOptions as $key => $option)
                            <label class="flex cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-panel">
                                <input type="checkbox" name="status[]" value="{{ $key }}" class="size-4 accent-brand" @checked(in_array($key, $statuses, true))>
                                <x-badge :color="$option['color']">{{ $option['label'] }}</x-badge>
                                <span class="ml-auto text-xs text-muted">{{ $counts[$key] ?? 0 }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-line pt-3">
                        <button type="button" data-uncheck="status[]" class="text-xs text-muted hover:text-ink">Clear</button>
                        <button type="submit" class="btn-primary px-4 py-2">Apply</button>
                    </div>
                </div>
            </details>

            {{-- Date: presets + custom range --}}
            <details class="sm:relative">
                <summary class="{{ $trigger }} {{ $from ? 'border-brand text-brand-dark' : '' }}">
                    <x-icon name="calendar" class="size-4" />
                    <span>{{ $from ? ($dateField === 'rental' ? 'Rental: ' : 'Created: ').$dateLabel : 'All time' }}</span>
                    <svg class="size-4 text-muted" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                </summary>
                <div class="{{ $dropdown }} sm:w-72">
                    <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted">Filter by</p>
                    <div class="mb-4 grid grid-cols-2 gap-1 rounded-xl bg-panel p-1 text-sm">
                        @foreach (['created' => 'Created date', 'rental' => 'Rental dates'] as $value => $label)
                            <label class="cursor-pointer">
                                <input type="radio" name="date_field" value="{{ $value }}" class="peer sr-only" @checked($dateField === $value)>
                                <span class="block rounded-lg px-3 py-1.5 text-center text-muted transition peer-checked:bg-surface peer-checked:font-medium peer-checked:text-ink peer-checked:shadow-sm">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="space-y-1">
                        @foreach ($datePresets as $value => $label)
                            <label class="flex cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-panel">
                                <input type="radio" name="date" value="{{ $value }}" data-date-preset class="size-4 accent-brand" @checked($currentDate === $value)>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>

                    <div data-custom-range @class(['mt-3 grid grid-cols-2 gap-2', 'hidden' => $currentDate !== 'custom'])>
                        <div>
                            <label class="mb-1 block text-xs text-muted">From</label>
                            <input type="date" name="from" value="{{ request('from') }}" class="input px-3 py-2">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-muted">To</label>
                            <input type="date" name="to" value="{{ request('to') }}" class="input px-3 py-2">
                        </div>
                    </div>

                    <div class="mt-3 flex justify-end border-t border-line pt-3">
                        <button type="submit" class="btn-primary px-4 py-2">Apply</button>
                    </div>
                </div>
            </details>

            <button type="submit" class="sr-only">Search</button>

            @if ($hasFilters)
                <a href="{{ route('quotations.index') }}" class="text-sm text-muted hover:text-coral">Clear all</a>
            @endif
        </form>

        {{-- Active filter chips --}}
        @if ($statuses || $from)
            <div class="-mt-2 mb-5 flex flex-wrap items-center gap-2 text-xs">
                <span class="text-muted">Showing:</span>
                @foreach ($statuses as $s)
                    <x-badge :color="$statusOptions[$s]['color']">{{ $statusOptions[$s]['label'] }}</x-badge>
                @endforeach
                @if ($from)
                    <x-badge color="cyan">{{ $dateField === 'rental' ? 'Rental' : 'Created' }}: {{ $dateLabel }}</x-badge>
                @endif
                <span class="text-muted">· {{ number_format($quotations->total()) }} result(s)</span>
            </div>
        @endif

        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Quote No</th>
                        <th>Client</th>
                        <th>Rental dates</th>
                        <th class="text-right">Beds</th>
                        <th class="text-right">Total</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($quotations as $q)
                        <tr>
                            <td><a href="{{ route('quotations.show', $q) }}" class="font-mono text-sm font-medium hover:text-brand-dark">{{ $q->quote_no }}</a>
                                @if ($q->po_number)<p class="whitespace-nowrap text-xs text-muted">P.O. {{ $q->po_number }} · S.O. {{ $q->so_number }}</p>@endif
                            </td>
                            <td>{{ $q->client->name }}</td>
                            <td class="whitespace-nowrap">
                                {{ $q->start_date->format('M d') }} – {{ $q->end_date->format('M d, Y') }}
                                <span class="text-xs text-muted">· {{ $q->days }}d</span>
                            </td>
                            <td class="text-right">{{ number_format($q->beds ?? 0) }}</td>
                            <td class="text-right font-semibold">{{ money($q->total) }}</td>
                            <td><x-badge :color="$q->statusColor()">{{ $q->statusLabel() }}</x-badge></td>
                            <td class="whitespace-nowrap text-muted">{{ $q->created_at->format('M d, Y') }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1.5">
                                    <a href="{{ route('quotations.show', $q) }}"
                                       class="inline-flex items-center gap-1.5 rounded-lg bg-brand/10 px-3 py-1.5 text-xs font-medium text-brand-dark transition hover:bg-brand hover:text-white dark:text-brand dark:hover:text-white">
                                        <x-icon name="eye" class="size-4" /> View
                                    </a>
                                    @if ($q->isEditable() && auth()->user()->can('office'))
                                        <a href="{{ route('quotations.edit', $q) }}" title="Edit"
                                           class="grid size-8 place-items-center rounded-lg text-muted transition hover:bg-lavender/15 hover:text-indigo dark:hover:text-lavender">
                                            <x-icon name="pencil" class="size-4" />
                                        </a>
                                    @endif
                                    <a href="{{ route('quotations.print', $q) }}" target="_blank" title="Print / PDF"
                                       class="grid size-8 place-items-center rounded-lg text-muted transition hover:bg-panel hover:text-ink">
                                        <x-icon name="printer" class="size-4" />
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-muted">
                                @if ($hasFilters)
                                    No quotations match these filters. <a href="{{ route('quotations.index') }}" class="font-medium text-brand-dark">Clear filters</a>.
                                @else
                                    No quotations yet. @can('office')<a href="{{ route('quotations.create') }}" class="font-medium text-brand-dark">Create one</a>.@endcan
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-pagination :paginator="$quotations" label="quotations" />
    </div>
</x-layouts.app>
