<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationActivity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'event', 'description', 'changes'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function color(): string
    {
        return match ($this->event) {
            'created' => 'cyan',
            'updated' => 'purple',
            'status' => 'green',
            'revision' => 'amber',
            'payment' => 'purple',
            default => 'gray',
        };
    }
}
