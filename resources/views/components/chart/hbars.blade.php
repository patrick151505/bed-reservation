{{-- Ranked horizontal bars, one series. data: [['label','value','note'?], ...] --}}
@props(['data', 'format' => 'number', 'unit' => '', 'empty' => 'No data yet.', 'max' => null, 'suffix' => ''])
@php
    require_once resource_path('views/components/chart/_scale.php');
    $max = $max ?? (max(array_column($data, 'value') ?: [0]) ?: 1);
@endphp

@if (! $data)
    <p class="rounded-xl bg-panel py-8 text-center text-sm text-muted">{{ $empty }}</p>
@else
    <ul class="space-y-3" data-chart>
        @foreach ($data as $d)
            @php $display = $format === 'money' ? money_short($d['value']) : rtrim(rtrim(number_format($d['value'], 2), '0'), '.').$suffix; @endphp
            <li tabindex="0" class="group outline-none"
                data-tip="{{ $d['label'] }}|{{ $format === 'money' ? money($d['value']) : $display.($unit ? ' '.$unit : '') }}{{ isset($d['note']) ? '|'.$d['note'] : '' }}">
                <div class="mb-1 flex items-baseline justify-between gap-3 text-sm">
                    <span class="truncate">{{ $d['label'] }}</span>
                    <span class="shrink-0 font-semibold tabular-nums">{{ $display }}</span>
                </div>
                <div class="h-2 rounded-full bg-panel">
                    <div class="h-2 rounded-full transition group-hover:opacity-80" style="width: {{ min(100, max(1, round($d['value'] / $max * 100, 1))) }}%; background: var(--viz-series)"></div>
                </div>
            </li>
        @endforeach
    </ul>
@endif
