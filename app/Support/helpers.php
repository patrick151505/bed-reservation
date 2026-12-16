<?php

if (! function_exists('money')) {
    /** Format an amount with the configured currency symbol, e.g. ₱1,250.00 */
    function money(float|int|string|null $amount): string
    {
        return config('app.currency_symbol').number_format((float) $amount, 2);
    }
}

if (! function_exists('money_short')) {
    /** Short amount for charts and tiles, e.g. ₱1.2M, ₱45.3k, ₱980 */
    function money_short(float|int|string|null $amount): string
    {
        $amount = (float) $amount;
        $abs = abs($amount);
        [$value, $suffix] = match (true) {
            $abs >= 1_000_000 => [$amount / 1_000_000, 'M'],
            $abs >= 1_000 => [$amount / 1_000, 'k'],
            default => [$amount, ''],
        };

        $text = number_format($value, $suffix ? 1 : 0);
        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.'); // 1.0k → 1k, but 500 stays 500
        }

        return config('app.currency_symbol').$text.$suffix;
    }
}
