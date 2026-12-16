<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    protected $fillable = ['user_id', 'warehouse_id', 'to_warehouse_id', 'quotation_id', 'type', 'quantity', 'total_after', 'maintenance_after', 'reason'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class)->withTrashed();
    }

    public function label(): string
    {
        return Product::ADJUSTMENT_TYPES[$this->type] ?? Product::SYSTEM_TYPES[$this->type] ?? $this->type;
    }

    /** Signed change shown in the history, e.g. "+20" or "−5". */
    public function display(): string
    {
        return match ($this->type) {
            'add' => "+{$this->quantity} total",
            'remove' => "−{$this->quantity} total",
            'to_maintenance' => "+{$this->quantity} maintenance",
            'from_maintenance' => "−{$this->quantity} maintenance",
            'transfer' => "{$this->quantity} moved",
            'damaged_return' => "+{$this->quantity} maintenance",
            'damaged_return_undo' => "−{$this->quantity} maintenance",
            'lost' => "−{$this->quantity} total",
            'lost_undo' => "+{$this->quantity} total",
            default => (string) $this->quantity,
        };
    }
}
