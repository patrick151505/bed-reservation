{{-- Area chart, one series, with a capacity reference line. days: [['label','full','value','pending'], ...] --}}
@props(['days', 'capacity', 'title' => 'Chart'])
@php
    require_once resource_path('views/components/chart/_scale.php');
    [$W, $H, $L, $R, $T, $B] = [720, 230, 52, 70, 16, 26];
    $plotW = $W - $L - $R;
    $plotH = $H - $T - $B;
    $values = array_column($days, 'value');
    $max = chart_nice_max(max(max($values ?: [0]), $capacity) * 1.05);
    $n = count($days);
    $x = fn ($i) => $L + ($n > 1 ? $i / ($n - 1) : 0.5) * $plotW;
    $y = fn ($v) => $T + $plotH - ($v / $max) * $plotH;
    $points = collect($days)->map(fn ($d, $i) => sprintf('%.1f,%.1f', $x($i), $y($d['value'])))->all();
    $line = 'M'.implode('L', $points);
    $area = $line.sprintf('L%.1f,%.1fL%.1f,%.1fZ', $x($n - 1), $T + $plotH, $x(0), $T + $plotH);
    $capY = $y($capacity);
    $peakIndex = $values ? array_keys($values, max($values))[0] : null;
    $step = $n > 1 ? $plotW / ($n - 1) : $plotW;
@endphp

<div data-chart class="relative">
    @if ($n === 0)
        <p class="rounded-xl bg-panel py-12 text-center text-sm text-muted">Add products to see capacity.</p>
    @else
        {{-- Phones: keep the chart readable and let it scroll sideways --}}
        <div class="-mx-1 overflow-x-auto px-1 pt-1">
        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="h-auto w-full overflow-visible max-sm:min-w-[600px]" role="img" aria-label="{{ $title }}">
            @foreach ([0, 0.25, 0.5, 0.75, 1] as $f)
                @php $gy = $T + $plotH - $f * $plotH; @endphp
                <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $gy }}" y2="{{ $gy }}" stroke="var(--color-line)" stroke-width="1" />
                <text x="{{ $L - 8 }}" y="{{ $gy + 4 }}" text-anchor="end" font-size="11" fill="var(--color-muted)">{{ number_format($max * $f) }}</text>
            @endforeach

            <path d="{{ $area }}" fill="var(--viz-series)" fill-opacity="0.12" />
            <path d="{{ $line }}" fill="none" stroke="var(--viz-series)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />

            {{-- Capacity reference, labelled at its end --}}
            <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $capY }}" y2="{{ $capY }}" stroke="var(--color-ink)" stroke-opacity="0.55" stroke-width="1.5" />
            <text x="{{ $W - $R + 6 }}" y="{{ $capY + 4 }}" font-size="11" font-weight="600" fill="var(--color-ink)">Capacity</text>
            <text x="{{ $W - $R + 6 }}" y="{{ $capY + 17 }}" font-size="11" fill="var(--color-muted)">{{ number_format($capacity) }}</text>

            {{-- Direct label on the busiest day --}}
            @if ($peakIndex !== null && $values[$peakIndex] > 0)
                <circle cx="{{ $x($peakIndex) }}" cy="{{ $y($values[$peakIndex]) }}" r="4" fill="var(--viz-series)" stroke="var(--color-surface)" stroke-width="2" />
                <text x="{{ $x($peakIndex) }}" y="{{ $y($values[$peakIndex]) - 10 }}" text-anchor="middle" font-size="11" font-weight="600" fill="var(--color-ink)">Peak {{ number_format($values[$peakIndex]) }}</text>
            @endif

            @foreach ($days as $i => $d)
                @if (($i % 7 === 0 && $n - 1 - $i >= 4) || $i === $n - 1)
                    <text x="{{ $x($i) }}" y="{{ $H - 6 }}" text-anchor="{{ $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle') }}" font-size="11" fill="var(--color-muted)">{{ $i === 0 ? 'Today' : $d['label'] }}</text>
                @endif
            @endforeach
            <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $T + $plotH }}" y2="{{ $T + $plotH }}" stroke="var(--color-muted)" stroke-opacity="0.5" stroke-width="1" />

            {{-- Crosshair (moved by JS) and hit targets, one per day --}}
            <line data-crosshair x1="0" x2="0" y1="{{ $T }}" y2="{{ $T + $plotH }}" stroke="var(--color-muted)" stroke-width="1" class="hidden" />
            <circle data-dot r="4" fill="var(--viz-series)" stroke="var(--color-surface)" stroke-width="2" class="hidden" />
            @foreach ($days as $i => $d)
                @php $free = $capacity - $d['value']; @endphp
                <rect x="{{ $x($i) - $step / 2 }}" y="{{ $T }}" width="{{ $step }}" height="{{ $plotH }}" fill="transparent" tabindex="0" class="outline-none"
                      data-cx="{{ round($x($i), 1) }}" data-cy="{{ round($y($d['value']), 1) }}"
                      data-tip="{{ $d['full'] }}|{{ number_format($d['value']) }} booked · {{ $free < 0 ? 'over by '.number_format(-$free) : number_format($free).' free' }}{{ $d['pending'] ? '|'.number_format($d['pending']).' more in open quotes' : '' }}" />
            @endforeach
        </svg>
        </div>

        <details class="mt-2 text-xs text-muted">
            <summary class="cursor-pointer select-none hover:text-ink">View as table</summary>
            <table class="mt-2 w-full">
                <tr class="border-b border-line"><th class="py-1 text-left font-medium">Day</th><th class="py-1 text-right font-medium">Booked</th><th class="py-1 text-right font-medium">Free</th><th class="py-1 text-right font-medium">Open quotes</th></tr>
                @foreach ($days as $d)
                    <tr class="border-b border-line last:border-0">
                        <td class="py-1">{{ $d['full'] }}</td>
                        <td class="py-1 text-right text-ink">{{ number_format($d['value']) }}</td>
                        <td class="py-1 text-right">{{ number_format($capacity - $d['value']) }}</td>
                        <td class="py-1 text-right">{{ number_format($d['pending']) }}</td>
                    </tr>
                @endforeach
            </table>
        </details>
    @endif
</div>
