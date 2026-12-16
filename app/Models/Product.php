<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Product extends Model
{
    use SoftDeletes;

    /** Changes an admin can make on the product page. */
    public const ADJUSTMENT_TYPES = [
        'add' => 'Add new stock',
        'remove' => 'Remove stock (sold / disposed / lost)',
        'to_maintenance' => 'Send to maintenance',
        'from_maintenance' => 'Back from maintenance',
        'transfer' => 'Move to another warehouse',
    ];

    /** Changes made by deliveries and returns. */
    public const SYSTEM_TYPES = [
        'damaged_return' => 'Returned damaged',
        'lost' => 'Lost at client',
        'damaged_return_undo' => 'Undo damaged return',
        'lost_undo' => 'Undo lost beds',
    ];

    protected $fillable = [
        'sku', 'name', 'description', 'base_price', 'buffer_days', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'total_quantity' => 'integer',
            'maintenance_quantity' => 'integer',
            'buffer_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function clientPrices(): HasMany
    {
        return $this->hasMany(ClientProductPrice::class);
    }

    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class)->latest();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q) => $q->where(fn ($q) => $q
            ->where('name', 'like', "%{$term}%")
            ->orWhere('sku', 'like', "%{$term}%")));
    }

    /** Beds that can be rented (owned minus under maintenance). Reservations are subtracted later per date range. */
    public function rentableQuantity(): int
    {
        return max(0, $this->total_quantity - $this->maintenance_quantity);
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    /**
     * Change stock counts and record the change in the history log.
     *
     * Total owned = beds in all warehouses + beds out at clients. Maintenance = damaged beds in warehouses.
     */
    public function adjustStock(string $type, int $quantity, ?string $reason = null, ?int $userId = null,
        ?int $warehouseId = null, ?int $toWarehouseId = null, ?int $quotationId = null): StockAdjustment
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1.');
        }

        return DB::transaction(function () use ($type, $quantity, $reason, $userId, $warehouseId, $toWarehouseId, $quotationId) {
            $product = static::lockForUpdate()->findOrFail($this->id);
            $atWarehouse = ! in_array($type, ['lost', 'lost_undo'], true);
            $warehouseId = $atWarehouse ? ($warehouseId ?? Warehouse::defaultId()) : null;
            $stock = $atWarehouse ? WarehouseStock::lockFor($warehouseId, $product->id) : null;
            $to = null;

            $total = $product->total_quantity;
            $maintenance = $product->maintenance_quantity;
            $good = $stock?->goodQuantity() ?? 0;
            $place = $stock?->warehouse->name;

            $need = function (int $have, string $what) use ($quantity) {
                if ($quantity > $have) {
                    throw new InvalidArgumentException("Only {$have} {$what}.");
                }
            };

            switch ($type) {
                case 'add':
                    $stock->quantity += $quantity;
                    $total += $quantity;
                    break;
                case 'remove':
                    $need($good, "good beds are in {$place}");
                    $stock->quantity -= $quantity;
                    $total -= $quantity;
                    break;
                case 'to_maintenance':
                    $need($good, "good beds are in {$place}");
                    $stock->maintenance_quantity += $quantity;
                    $maintenance += $quantity;
                    break;
                case 'from_maintenance':
                    $need($stock->maintenance_quantity, "beds are in maintenance at {$place}");
                    $stock->maintenance_quantity -= $quantity;
                    $maintenance -= $quantity;
                    break;
                case 'transfer':
                    if (! $toWarehouseId || $toWarehouseId === $warehouseId) {
                        throw new InvalidArgumentException('Choose a different warehouse to move the beds to.');
                    }
                    $need($good, "good beds are in {$place}");
                    $to = WarehouseStock::lockFor($toWarehouseId, $product->id);
                    $stock->quantity -= $quantity;
                    $to->quantity += $quantity;
                    $to->save();
                    break;
                case 'damaged_return': // beds come back from a client needing repair
                    $stock->quantity += $quantity;
                    $stock->maintenance_quantity += $quantity;
                    $maintenance += $quantity;
                    break;
                case 'damaged_return_undo':
                    $need($stock->maintenance_quantity, "beds are in maintenance at {$place}");
                    $stock->quantity -= $quantity;
                    $stock->maintenance_quantity -= $quantity;
                    $maintenance -= $quantity;
                    break;
                case 'lost': // beds that never come back from a client
                    $need($total, 'beds are owned');
                    $total -= $quantity;
                    break;
                case 'lost_undo':
                    $total += $quantity;
                    break;
                default:
                    throw new InvalidArgumentException('Unknown adjustment type.');
            }

            $stock?->save();
            $product->forceFill(['total_quantity' => $total, 'maintenance_quantity' => $maintenance])->save();
            $this->setRawAttributes($product->getAttributes(), true);

            return $product->stockAdjustments()->create([
                'user_id' => $userId,
                'warehouse_id' => $warehouseId,
                'to_warehouse_id' => $to?->warehouse_id,
                'quotation_id' => $quotationId,
                'type' => $type,
                'quantity' => $quantity,
                'total_after' => $total,
                'maintenance_after' => $maintenance,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Move good beds out of (negative) or into (positive) a warehouse for a delivery or return.
     * Totals don't change: the beds are only changing place. Call inside a transaction.
     */
    public function shiftWarehouseStock(int $warehouseId, int $change): void
    {
        $stock = WarehouseStock::lockFor($warehouseId, $this->id);

        if ($change < 0 && -$change > $stock->goodQuantity()) {
            throw new InvalidArgumentException("Only {$stock->goodQuantity()} good {$this->name} beds are in {$stock->warehouse->name}.");
        }

        $stock->increment('quantity', $change);
    }
}
