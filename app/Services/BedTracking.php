<?php

namespace App\Services;

use App\Models\BedMovement;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Where a booking's beds are: still in the warehouse, out at the client, or back.
 *
 * Deliveries take good beds out of a warehouse. Returns put good beds back, send damaged beds
 * to maintenance in that warehouse, and remove lost beds from stock.
 */
class BedTracking
{
    public function __construct(private QuotationHistory $history) {}

    /**
     * Per product: booked, delivered, returned (good), damaged, lost, at client, still to deliver.
     *
     * @return Collection<int, array{product_id:int, product:string, booked:int, delivered:int, returned:int, damaged:int, lost:int, at_client:int, to_deliver:int}>
     */
    public function summary(Quotation $quotation): Collection
    {
        $quotation->loadMissing('items', 'movements.items');
        $moved = $quotation->movements->flatMap(fn (BedMovement $m) => $m->items->map(fn ($i) => [$m->type, $i]));

        $rows = $quotation->items->groupBy('product_id')->map(fn ($lines, $productId) => [
            'product_id' => (int) $productId,
            'product' => $lines->first()->product_name,
            'booked' => (int) $lines->sum('quantity'),
        ]);

        // Products that were delivered but are no longer on the quotation still need tracking.
        foreach ($moved as [, $item]) {
            $rows[$item->product_id] ??= ['product_id' => $item->product_id, 'product' => $item->product_name, 'booked' => 0];
        }

        return $rows->map(function (array $row) use ($moved) {
            $mine = $moved->filter(fn ($pair) => $pair[1]->product_id === $row['product_id']);
            $sum = fn (string $type, string $field) => (int) $mine->filter(fn ($p) => $p[0] === $type)->sum(fn ($p) => $p[1]->{$field});

            $row['delivered'] = $sum('delivery', 'quantity');
            $row['returned'] = $sum('return', 'quantity');
            $row['damaged'] = $sum('return', 'damaged');
            $row['lost'] = $sum('return', 'lost');
            $row['at_client'] = $row['delivered'] - $row['returned'] - $row['damaged'] - $row['lost'];
            $row['to_deliver'] = max(0, $row['booked'] - $row['delivered']);

            return $row;
        })->values();
    }

    /**
     * One-line state of a booking's beds.
     *
     * @return array{key:string, label:string, color:string, late:bool, at_client:int, to_deliver:int}
     */
    public function status(Quotation $quotation, ?Collection $summary = null): array
    {
        $summary ??= $this->summary($quotation);
        $delivered = $summary->sum('delivered');
        $atClient = $summary->sum('at_client');
        $toDeliver = $summary->sum('to_deliver');

        [$key, $label, $color, $late] = match (true) {
            $delivered === 0 => ['awaiting', 'Awaiting dispatch', 'gray', $quotation->start_date->lt(today())],
            $atClient > 0 && $quotation->end_date->lt(today()) => ['overdue', 'Return overdue', 'red', true],
            $atClient > 0 && $toDeliver > 0 => ['partial', 'Partly dispatched', 'amber', false],
            $atClient > 0 => ['at_client', 'At client', 'purple', false],
            default => ['returned', 'Returned', 'green', false],
        };

        if ($key === 'awaiting' && $late) {
            [$label, $color] = ['Dispatch late', 'red'];
        }

        return compact('key', 'label', 'color', 'late') + ['at_client' => $atClient, 'to_deliver' => $toDeliver];
    }

    /**
     * @param  array<int, int>  $quantities  product_id => beds
     * @param  list<UploadedFile>  $files
     */
    public function deliver(Quotation $quotation, int $warehouseId, array $quantities, array $meta, array $files, int $userId): BedMovement
    {
        $this->assertBooked($quotation);

        return DB::transaction(function () use ($quotation, $warehouseId, $quantities, $meta, $files, $userId) {
            $summary = $this->summary($quotation)->keyBy('product_id');
            $lines = [];

            foreach ($quantities as $productId => $qty) {
                $qty = (int) $qty;
                if ($qty < 1) {
                    continue;
                }
                $row = $summary[$productId] ?? throw new InvalidArgumentException('That bed type is not on this booking.');
                if ($qty > $row['to_deliver']) {
                    throw new InvalidArgumentException("Only {$row['to_deliver']} {$row['product']} left to dispatch.");
                }
                Product::findOrFail($productId)->shiftWarehouseStock($warehouseId, -$qty);
                $lines[] = ['product_id' => $productId, 'product_name' => $row['product'], 'quantity' => $qty];
            }

            return $this->record($quotation, 'delivery', $warehouseId, $lines, $meta, $files, $userId);
        });
    }

    /**
     * @param  array<int, array{good?:int, damaged?:int, lost?:int}>  $quantities  product_id => counts
     * @param  list<UploadedFile>  $files
     */
    public function receive(Quotation $quotation, int $warehouseId, array $quantities, array $meta, array $files, int $userId): BedMovement
    {
        $this->assertBooked($quotation);

        return DB::transaction(function () use ($quotation, $warehouseId, $quantities, $meta, $files, $userId) {
            $summary = $this->summary($quotation)->keyBy('product_id');
            $lines = [];

            foreach ($quantities as $productId => $counts) {
                [$good, $damaged, $lost] = [(int) ($counts['good'] ?? 0), (int) ($counts['damaged'] ?? 0), (int) ($counts['lost'] ?? 0)];
                if ($good + $damaged + $lost < 1) {
                    continue;
                }
                $row = $summary[$productId] ?? throw new InvalidArgumentException('That bed type is not on this booking.');
                if ($good + $damaged + $lost > $row['at_client']) {
                    throw new InvalidArgumentException("Only {$row['at_client']} {$row['product']} are at the client.");
                }

                $product = Product::findOrFail($productId);
                $why = "{$quotation->quote_no} · {$quotation->client->name}";
                if ($good) {
                    $product->shiftWarehouseStock($warehouseId, $good);
                }
                if ($damaged) {
                    $product->adjustStock('damaged_return', $damaged, "Returned damaged from {$why}", $userId, $warehouseId, quotationId: $quotation->id);
                }
                if ($lost) {
                    $product->adjustStock('lost', $lost, "Lost at {$why}", $userId, quotationId: $quotation->id);
                }

                $lines[] = ['product_id' => $productId, 'product_name' => $row['product'], 'quantity' => $good, 'damaged' => $damaged, 'lost' => $lost];
            }

            return $this->record($quotation, 'return', $warehouseId, $lines, $meta, $files, $userId);
        });
    }

    /** Undo the latest delivery or return of a booking (to fix a mistake). Stock goes back to how it was. */
    public function undo(BedMovement $movement, int $userId): void
    {
        $quotation = $movement->quotation;
        $this->assertBooked($quotation);
        $latest = $quotation->movements()->reorder()->latest('id')->value('id');
        if ($latest !== $movement->id) {
            throw new InvalidArgumentException('Only the latest dispatch or return can be undone.');
        }

        DB::transaction(function () use ($movement, $quotation, $userId) {
            $movement->load('items', 'attachments');
            $why = "Undo {$movement->label()} on {$quotation->quote_no}";

            foreach ($movement->items as $item) {
                $product = Product::findOrFail($item->product_id);
                if ($movement->isDelivery()) {
                    $product->shiftWarehouseStock($movement->warehouse_id, $item->quantity);
                    continue;
                }
                if ($item->quantity) {
                    $product->shiftWarehouseStock($movement->warehouse_id, -$item->quantity);
                }
                if ($item->damaged) {
                    $product->adjustStock('damaged_return_undo', $item->damaged, $why, $userId, $movement->warehouse_id, quotationId: $quotation->id);
                }
                if ($item->lost) {
                    $product->adjustStock('lost_undo', $item->lost, $why, $userId, quotationId: $quotation->id);
                }
            }

            $movement->attachments->each->delete(); // also removes the files
            $movement->delete();
            $this->history->log($quotation, 'updated', "{$movement->label()} of {$movement->moved_at->format('M j, Y')} undone", $userId);
        });
    }

    private function record(Quotation $quotation, string $type, int $warehouseId, array $lines, array $meta, array $files, int $userId): BedMovement
    {
        if (! $lines) {
            throw new InvalidArgumentException('Enter at least one bed.');
        }

        $movement = $quotation->movements()->create([
            'type' => $type,
            'warehouse_id' => $warehouseId,
            'moved_at' => $meta['moved_at'] ?? now(),
            'handled_by' => $meta['handled_by'] ?? null,
            'notes' => $meta['notes'] ?? null,
            'created_by' => $userId,
        ]);
        $movement->items()->createMany($lines);

        foreach ($files as $file) {
            QuotationAttachment::store($quotation, $file, $type, $userId, $movement->id);
        }

        $movement->load('warehouse', 'items');
        $beds = $movement->items->map(fn ($i) => $i->product_name.' × '.($i->quantity + $i->damaged + $i->lost)
            .($i->damaged ? " ({$i->damaged} damaged)" : '').($i->lost ? " ({$i->lost} lost)" : ''))->join(', ');
        $direction = $type === 'delivery' ? "from {$movement->warehouse->name}" : "to {$movement->warehouse->name}";
        $this->history->log($quotation, 'status', ($type === 'delivery' ? 'Dispatched' : 'Returned')." {$direction}: {$beds}"
            .($movement->handled_by ? " · by {$movement->handled_by}" : ''), $userId);

        return $movement;
    }

    private function assertBooked(Quotation $quotation): void
    {
        if (! in_array($quotation->status, Quotation::BOOKED_STATUSES, true)) {
            throw new InvalidArgumentException('Dispatches and returns can only be recorded on accepted bookings.');
        }
    }
}
