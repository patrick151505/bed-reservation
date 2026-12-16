{{-- A headline figure: label, value, a hint line, and an optional % change vs the previous period. --}}
@props(['label', 'value', 'hint' => null, 'tone' => 'text-ink', 'change' => null])

<div {{ $attributes->merge(['class' => 'card block p-5']) }}>
    <p class="text-xs uppercase tracking-wide text-muted">{{ $label }}</p>
    <p class="mt-1 text-lg font-semibold tabular-nums [overflow-wrap:anywhere] sm:text-2xl {{ $tone }}">{{ $value }}</p>
    @if ($change !== null || $hint)
        <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-muted">
            @if ($change !== null)
                <span @class(['font-semibold',
                              'text-emerald-600 dark:text-emerald-300' => $change > 0,
                              'text-coral' => $change < 0])>{{ $change > 0 ? '▲' : ($change < 0 ? '▼' : '') }} {{ abs($change) }}%</span>
            @endif
            @if ($hint)
                <span>{{ $hint }}</span>
            @endif
        </p>
    @endif
</div>
