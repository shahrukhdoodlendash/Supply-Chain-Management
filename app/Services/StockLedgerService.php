<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockMovementItem;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Central stock ledger. Every inventory-changing operation must go through
 * this service so that stock_movements / stock_movement_items stay the
 * auditable source of truth and stock_balances remain a consistent
 * transactional projection.
 *
 * Each movement line specifies a target quantity bucket:
 *   - on_hand  : physical stock available at a location
 *   - reserved : stock allocated to pending requirements
 *   - qc_hold  : received stock awaiting QC / putaway
 * Quantities are always positive; the bucket + operation decides direction.
 */
class StockLedgerService
{
    public const BUCKET_ON_HAND = 'on_hand';

    public const BUCKET_RESERVED = 'reserved';

    public const BUCKET_QC_HOLD = 'qc_hold';

    /**
     * Record a stock movement and apply its effects to balances.
     *
     * Each line: [
     *   'item_id' => int, 'quantity' => float,
     *   'bucket' => self::BUCKET_*,            // default on_hand
     *   'direction' => 'in'|'out',             // default 'in'
     *   'warehouse_bin_id' => ?int,
     *   'inventory_batch_id' => ?int,
     *   'unit_id' => ?int,
     * ]
     *
     * For 'out' lines the balance bucket is decremented; insufficient
     * quantity raises a validation error. The whole call is atomic.
     */
    public function record(
        StockMovementType $type,
        Warehouse|int $warehouse,
        array $lines,
        ?Model $reference = null,
        ?string $notes = null,
        ?int $userId = null,
        ?string $movementDate = null,
    ): StockMovement {
        $warehouseId = $warehouse instanceof Warehouse ? $warehouse->id : $warehouse;

        return DB::transaction(function () use ($type, $warehouseId, $lines, $reference, $notes, $userId, $movementDate): StockMovement {
            $movement = StockMovement::create([
                'movement_number' => $this->nextMovementNumber(),
                'type' => $type,
                'warehouse_id' => $warehouseId,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'movement_date' => $movementDate ?? now()->toDateString(),
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            foreach ($lines as $line) {
                $this->applyLine($movement, $line);
            }

            return $movement->load('items');
        });
    }

    /**
     * Move quantity between buckets inside the same balance row
     * (e.g. QC hold -> on-hand during putaway, on-hand -> reserved).
     */
    public function transferBucket(
        Warehouse|int $warehouse,
        int $itemId,
        string $fromBucket,
        string $toBucket,
        float $quantity,
        StockMovementType $type = StockMovementType::Putaway,
        ?int $binId = null,
        ?int $batchId = null,
        ?Model $reference = null,
        ?string $notes = null,
        ?int $userId = null,
    ): StockMovement {
        return $this->record(
            $type,
            $warehouse,
            [
                ['item_id' => $itemId, 'quantity' => $quantity, 'bucket' => $fromBucket, 'direction' => 'out', 'warehouse_bin_id' => $binId, 'inventory_batch_id' => $batchId],
                ['item_id' => $itemId, 'quantity' => $quantity, 'bucket' => $toBucket, 'direction' => 'in', 'warehouse_bin_id' => $binId, 'inventory_batch_id' => $batchId],
            ],
            $reference,
            $notes,
            $userId,
        );
    }

    /**
     * Available (pickable) quantity for an item at a warehouse/bin/batch.
     */
    public function available(int $itemId, int $warehouseId, ?int $binId = null, ?int $batchId = null): float
    {
        $balance = StockBalance::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->when($binId === null, fn ($q) => $q->whereNull('warehouse_bin_id'), fn ($q) => $q->where('warehouse_bin_id', $binId))
            ->when($batchId === null, fn ($q) => $q->whereNull('inventory_batch_id'), fn ($q) => $q->where('inventory_batch_id', $batchId))
            ->first();

        return $balance ? $balance->availableQuantity() : 0.0;
    }

    /**
     * On-hand quantity (all bins/batches) for replenishment provider.
     */
    public function onHandTotal(int $itemId, int $warehouseId): float
    {
        return (float) StockBalance::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->sum('on_hand_quantity');
    }

    public function reservedTotal(int $itemId, int $warehouseId): float
    {
        return (float) StockBalance::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->sum('reserved_quantity');
    }

    public function qcHoldTotal(int $itemId, int $warehouseId): float
    {
        return (float) StockBalance::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->sum('qc_hold_quantity');
    }

    private function applyLine(StockMovement $movement, array $line): void
    {
        $itemId = (int) $line['item_id'];
        $quantity = (float) $line['quantity'];
        $bucket = $line['bucket'] ?? self::BUCKET_ON_HAND;
        $direction = $line['direction'] ?? 'in';
        $binId = $line['warehouse_bin_id'] ?? null;
        $batchId = $line['inventory_batch_id'] ?? null;
        $warehouseId = (int) $movement->warehouse_id;

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Stock movement quantities must be positive.']);
        }

        if (! in_array($bucket, [self::BUCKET_ON_HAND, self::BUCKET_RESERVED, self::BUCKET_QC_HOLD], true)) {
            throw ValidationException::withMessages(['bucket' => 'Invalid stock bucket.']);
        }

        $this->assertBinWarehouse($binId, $warehouseId);

        $column = match ($bucket) {
            self::BUCKET_ON_HAND => 'on_hand_quantity',
            self::BUCKET_RESERVED => 'reserved_quantity',
            self::BUCKET_QC_HOLD => 'qc_hold_quantity',
        };

        $balance = $this->lockBalance($itemId, $warehouseId, $binId, $batchId);

        $delta = $direction === 'in' ? $quantity : -$quantity;
        $newValue = (float) $balance->{$column} + $delta;

        if ($newValue < -0.0001) {
            throw ValidationException::withMessages([
                'quantity' => "Insufficient {$bucket} stock for item #{$itemId} (available: {$balance->{$column}}).",
            ]);
        }

        $balance->{$column} = max(0.0, $newValue);
        $balance->save();

        StockMovementItem::create([
            'stock_movement_id' => $movement->id,
            'item_id' => $itemId,
            'unit_id' => $line['unit_id'] ?? null,
            'warehouse_id' => $warehouseId,
            'warehouse_bin_id' => $binId,
            'inventory_batch_id' => $batchId,
            'quantity' => $delta,
        ]);
    }

    private function lockBalance(int $itemId, int $warehouseId, ?int $binId, ?int $batchId): StockBalance
    {
        return DB::transaction(function () use ($itemId, $warehouseId, $binId, $batchId): StockBalance {
            $existing = StockBalance::query()
                ->where('item_id', $itemId)
                ->where('warehouse_id', $warehouseId)
                ->when($binId === null, fn ($q) => $q->whereNull('warehouse_bin_id'), fn ($q) => $q->where('warehouse_bin_id', $binId))
                ->when($batchId === null, fn ($q) => $q->whereNull('inventory_batch_id'), fn ($q) => $q->where('inventory_batch_id', $batchId))
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return StockBalance::create([
                'item_id' => $itemId,
                'warehouse_id' => $warehouseId,
                'warehouse_bin_id' => $binId,
                'inventory_batch_id' => $batchId,
                'on_hand_quantity' => 0,
                'reserved_quantity' => 0,
                'qc_hold_quantity' => 0,
            ]);
        });
    }

    private function assertBinWarehouse(?int $binId, int $warehouseId): void
    {
        if ($binId === null) {
            return;
        }

        $binWarehouseId = WarehouseBin::query()->whereKey($binId)->value('warehouse_id');

        if ($binWarehouseId === null || (int) $binWarehouseId !== $warehouseId) {
            throw ValidationException::withMessages([
                'warehouse_bin_id' => 'The selected storage location does not belong to this warehouse.',
            ]);
        }
    }

    private function nextMovementNumber(): string
    {
        $latest = StockMovement::query()->lockForUpdate()->max('id') ?? 0;

        return 'MOV-'.str_pad((string) ($latest + 1), 6, '0', STR_PAD_LEFT);
    }
}
