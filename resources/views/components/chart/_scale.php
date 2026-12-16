<?php
// Shared helpers for the chart components.
if (! function_exists('chart_nice_max')) {
    /** Round a maximum up to a readable axis end: 1, 2, 2.5, 5 × 10^n. */
    function chart_nice_max(float $value): float
    {
        if ($value <= 0) {
            return 1;
        }
        $pow = 10 ** floor(log10($value));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($m * $pow >= $value) {
                return $m * $pow;
            }
        }

        return 10 * $pow;
    }

    function chart_format(float $value, string $format): string
    {
        return $format === 'money' ? money_short($value) : number_format($value);
    }

    /** A bar with 4px rounded top corners, anchored square to the baseline. */
    function chart_bar_path(float $x, float $y, float $w, float $h): string
    {
        $r = min(4, $w / 2, $h);
        $base = $y + $h;

        return sprintf('M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ',
            $x, $base, $y + $r, $x, $y, $x + $r, $y, $x + $w - $r, $x + $w, $y, $x + $w, $y + $r, $base);
    }
}
