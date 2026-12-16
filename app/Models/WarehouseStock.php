<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Beds of one product physically inside one warehouse. */
class WarehouseStock extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'quantity', 'maintenance_quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'maintenance_quantity' => 'integer'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** Beds here that are in good condition (can be delivered). */
    public function goodQuantity(): int
    {
        return max(0, $this->quantity - $this->maintenance_quantity);
    }

    /** The row for a warehouse + product, created if missing and locked for the current transaction. */
    public static function lockFor(int $warehouseId, int $productId): self
    {
        static::firstOrCreate(['warehouse_id' => $warehouseId, 'product_id' => $productId]);

        return static::with('warehouse')->where(['warehouse_id' => $warehouseId, 'product_id' => $productId])->lockForUpdate()->firstOrFail();
    }
}
