<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A delivery of beds to a client, or a return from a client. */
class BedMovement extends Model
{
    public const TYPES = ['delivery' => 'Dispatch', 'return' => 'Return'];

    protected $fillable = ['type', 'warehouse_id', 'moved_at', 'handled_by', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['moved_at' => 'datetime'];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BedMovementItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(QuotationAttachment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDelivery(): bool
    {
        return $this->type === 'delivery';
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
