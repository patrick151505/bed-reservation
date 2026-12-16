<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class BedMovementItem extends Model
{
    protected $fillable = ['product_id', 'product_name', 'quantity', 'damaged', 'lost'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'damaged' => 'integer', 'lost' => 'integer'];
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(BedMovement::class, 'bed_movement_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * Beds still out at clients, per quotation and product (delivered minus returned, damaged and lost).
     *
     * @param  iterable<int>|null  $productIds
     * @return Collection<int, object{quotation_id:int, product_id:int, outstanding:int}>
     */
    public static function outstanding(?iterable $productIds = null, ?int $quotationId = null): Collection
    {
        return static::query()
            ->join('bed_movements as m', 'm.id', '=', 'bed_movement_items.bed_movement_id')
            ->when($productIds !== null, fn ($q) => $q->whereIn('bed_movement_items.product_id', collect($productIds)->all()))
            ->when($quotationId, fn ($q) => $q->where('m.quotation_id', $quotationId))
            ->selectRaw('m.quotation_id, bed_movement_items.product_id, SUM(CASE WHEN m.type = ? THEN bed_movement_items.quantity ELSE -(bed_movement_items.quantity + bed_movement_items.damaged + bed_movement_items.lost) END) AS outstanding', ['delivery'])
            ->groupBy('m.quotation_id', 'bed_movement_items.product_id')
            ->havingRaw('SUM(CASE WHEN m.type = ? THEN bed_movement_items.quantity ELSE -(bed_movement_items.quantity + bed_movement_items.damaged + bed_movement_items.lost) END) > 0', ['delivery'])
            ->get()
            ->map(fn ($row) => (object) ['quotation_id' => (int) $row->quotation_id, 'product_id' => (int) $row->product_id, 'outstanding' => (int) $row->outstanding]);
    }
}
