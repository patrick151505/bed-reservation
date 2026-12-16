{{-- Vertical bar chart, one series. data: [['label','full','value', 'note'?], ...] --}}
@props(['data', 'format' => 'number', 'title' => 'Chart', 'unit' => ''])
@php
    require_once resource_path('views/components/chart/_scale.php');
    [$W, $H, $L, $R, $T, $B] = [720, 230, 52, 8, 16, 26];
    $plotW = $W - $L - $R;
    $plotH = $H - $T - $B;
    $values = array_column($data, 'value');
    $max = chart_nice_max(max($values ?: [0]));
    $n = max(1, count($data));
    $band = $plotW / $n;
    $barW = min(36, $band * 0.56);
    $y = fn ($v) => $T + $plotH - ($v / $max) * $plotH;
    $peak = $values ? array_keys($values, max($values))[0] : null;
    $labelEvery = max(1, (int) ceil($n / 16)); // many bars (e.g. 31 days): label every few so they don't collide
@endphp

<div data-chart class="relative">
    {{-- Phones: keep the chart readable and let it scroll sideways --}}
    <div class="-mx-1 overflow-x-auto px-1 pt-1">
    <svg viewBox="0 0 {{ $W }} {{ $H }}" class="h-auto w-full overflow-visible max-sm:min-w-[600px]" role="img" aria-label="{{ $title }}">
        @foreach ([0, 0.25, 0.5, 0.75, 1] as $f)
            @php $gy = $T + $plotH - $f * $plotH; @endphp
            <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $gy }}" y2="{{ $gy }}" stroke="var(--color-line)" stroke-width="1" />
            <text x="{{ $L - 8 }}" y="{{ $gy + 4 }}" text-anchor="end" font-size="11" fill="var(--color-muted)">{{ chart_format($max * $f, $format) }}</text>
        @endforeach

        @foreach ($data as $i => $d)
            @php
                $x = $L + $band * $i + ($band - $barW) / 2;
                $top = $y($d['value']);
                $h = $T + $plotH - $top;
            @endphp
            @if ($h > 0.5)
                <path d="{{ chart_bar_path($x, $top, $barW, $h) }}" fill="var(--viz-series)" />
            @endif
            @if (($i === $n - 1 || $i === $peak) && $d['value'] > 0)
                <text x="{{ $x + $barW / 2 }}" y="{{ $top - 6 }}" text-anchor="middle" font-size="11" font-weight="600" fill="var(--color-ink)">{{ chart_format($d['value'], $format) }}</text>
            @endif
            @if ($i % $labelEvery === 0)
                <text x="{{ $L + $band * $i + $band / 2 }}" y="{{ $H - 6 }}" text-anchor="middle" font-size="11" fill="var(--color-muted)">{{ $d['label'] }}</text>
            @endif
            {{-- Hit target: the whole column, bigger than the bar --}}
            <rect x="{{ $L + $band * $i }}" y="{{ $T }}" width="{{ $band }}" height="{{ $plotH }}" fill="transparent" tabindex="0"
                  class="cursor-default outline-none hover:fill-ink/5 focus:fill-ink/5"
                  data-tip="{{ $d['full'] ?? $d['label'] }}|{{ $format === 'money' ? money($d['value']) : number_format($d['value']).' '.$unit }}{{ isset($d['note']) ? '|'.$d['note'] : '' }}" />
        @endforeach
        <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $T + $plotH }}" y2="{{ $T + $plotH }}" stroke="var(--color-muted)" stroke-opacity="0.5" stroke-width="1" />
    </svg>
    </div>

    <details class="mt-2 text-xs text-muted">
        <summary class="cursor-pointer select-none hover:text-ink">View as table</summary>
        <table class="mt-2 w-full">
            @foreach ($data as $d)
                <tr class="border-b border-line last:border-0">
                    <td class="py-1">{{ $d['full'] ?? $d['label'] }}</td>
                    <td class="py-1 text-right text-ink">{{ $format === 'money' ? money($d['value']) : number_format($d['value']) }}</td>
                    @isset($d['note'])<td class="py-1 pl-3 text-right">{{ $d['note'] }}</td>@endisset
                </tr>
            @endforeach
        </table>
    </details>
</div>
