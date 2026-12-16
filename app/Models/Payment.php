<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Payment extends Model
{
    public const METHODS = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'check' => 'Check',
        'gcash' => 'GCash / e-wallet',
        'card' => 'Card',
        'other' => 'Other',
    ];

    public const DISK = 'local'; // private: served only to logged-in admins

    public const FILE_RULES = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'];

    protected $fillable = ['client_id', 'quotation_id', 'amount', 'paid_at', 'method', 'reference', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $payment) => $payment->proof_path && Storage::disk(self::DISK)->delete($payment->proof_path));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }
}
