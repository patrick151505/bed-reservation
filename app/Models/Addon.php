<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Addon extends Model
{
    public const CHARGE_TYPES = [
        'flat' => 'Flat (once per booking)',
        'per_day' => 'Per day',
    ];

    protected $fillable = ['name', 'description', 'charge_type', 'price', 'is_active'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function chargeLabel(): string
    {
        return $this->charge_type === 'per_day' ? 'per day' : 'per booking';
    }
}
