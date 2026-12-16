<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PricingTier extends Model
{
    public const COLORS = [
        'gray' => 'Silver / Gray',
        'amber' => 'Gold / Amber',
        'purple' => 'Purple',
        'cyan' => 'Cyan',
        'red' => 'Coral',
        'green' => 'Green',
    ];

    /** Swatch shown in the colour picker for each preset. */
    public const PRESET_HEX = [
        'gray' => '#9ca3af',
        'amber' => '#f59e0b',
        'purple' => '#6366f1',
        'cyan' => '#22b8cf',
        'red' => '#ff7b8a',
        'green' => '#10b981',
    ];

    /** A tier colour is a preset name or a custom hex value like #e11d48. */
    public function hasCustomColor(): bool
    {
        return (bool) preg_match('/^#[0-9a-f]{6}$/i', (string) $this->color);
    }

    /** The colour as hex (presets map to their swatch). */
    public function colorHex(): string
    {
        return $this->hasCustomColor() ? $this->color : (self::PRESET_HEX[$this->color] ?? self::PRESET_HEX['gray']);
    }

    protected $fillable = ['name', 'description', 'adjustment_type', 'direction', 'value', 'color', 'is_active'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /** Apply this tier's rule to a base daily price. Never goes below zero. */
    public function apply(float|string $basePrice): float
    {
        $base = (float) $basePrice;
        $change = $this->adjustment_type === 'percent'
            ? $base * (float) $this->value / 100
            : (float) $this->value;

        $price = $this->direction === 'markup' ? $base + $change : $base - $change;

        return round(max(0, $price), 2);
    }

    /** Human readable rule, e.g. "₱10.00 off per day" or "10% markup". */
    public function ruleLabel(): string
    {
        $amount = $this->adjustment_type === 'percent'
            ? rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.').'%'
            : money($this->value);

        return $this->direction === 'markup' ? "{$amount} markup" : "{$amount} off";
    }
}
