<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockMovementItem;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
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

    public function __construct(private readonly UnitConversionService $units) {}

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
     *
     * NOTE: legacy point-lookup — returns the balance of the single row
     * matching the exact bin/batch dimensions (null matches only the
     * unlocated row). New code should use the explicit aggregate methods
     * below: availableInWarehouse(), availableAtLocation(),
     * availableInBatch().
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
     * Available quantity across ALL storage locations in a warehouse.
     * Optionally restricted to a single batch. Expired batches, non-active
     * batches and inactive bins are excluded unless $excludeUnavailable
     * is explicitly false (physical-total reporting only).
     */
    public function availableInWarehouse(int $itemId, int $warehouseId, ?int $batchId = null, bool $excludeUnavailable = true): float
    {
        return $this->availableQuery($itemId, $warehouseId, null, $batchId, $excludeUnavailable);
    }

    /**
     * Available quantity at one specific bin (optionally one batch).
     * Expired batches, non-active batches and inactive bins are excluded
     * unless $excludeUnavailable is explicitly false.
     */
    public function availableAtLocation(int $itemId, int $warehouseId, int $binId, ?int $batchId = null, bool $excludeUnavailable = true): float
    {
        return $this->availableQuery($itemId, $warehouseId, $binId, $batchId, $excludeUnavailable);
    }

    /**
     * Available quantity for one batch across all locations in a warehouse.
     * Expired batches, non-active batches and inactive bins are excluded
     * unless $excludeUnavailable is explicitly false.
     */
    public function availableInBatch(int $itemId, int $warehouseId, int $batchId, bool $excludeUnavailable = true): float
    {
        return $this->availableQuery($itemId, $warehouseId, null, $batchId, $excludeUnavailable);
    }

    /**
     * Balance rows with available stock, for allocating outbound quantities
     * across locations/batches. Deterministically ordered by bin then batch.
     *
     * @return Collection<int, StockBalance>
     */
    public function allocatableBalances(int $itemId, int $warehouseId, ?int $binId = null, ?int $batchId = null, bool $excludeUnavailable = true)
    {
        return StockBalance::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->when($binId !== null, fn ($q) => $q->where('warehouse_bin_id', $binId))
            ->when($batchId !== null, fn ($q) => $q->where('inventory_batch_id', $batchId))
            ->when($excludeUnavailable, function ($q): void {
                $q->where(fn ($w) => $w->whereNull('inventory_batch_id')->orWhereHas('batch', function ($b): void {
                    $b->where('status', 'active')
                        ->where(fn ($e) => $e->whereNull('expires_at')->orWhere('expires_at', '>=', now()->toDateString()));
                }))
                    ->where(fn ($w) => $w->whereNull('warehouse_bin_id')->orWhereHas('bin', fn ($b) => $b->where('is_active', true)));
            })
            ->orderBy('warehouse_bin_id')
            ->orderBy('inventory_batch_id')
            ->get()
            ->filter(fn (StockBalance $b) => $b->availableQuantity() > 0.0001)
            ->values();
    }

    /**
     * SUM(on_hand - reserved) over matching balance rows. When
     * $excludeUnavailable is true, rows backed by expired batches,
     * non-active batches or inactive bins are skipped.
     */
    private function availableQuery(int $itemId, int $warehouseId, ?int $binId, ?int $batchId, bool $excludeUnavailable): float
    {
        $query = StockBalance::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->when($binId !== null, fn ($q) => $q->where('warehouse_bin_id', $binId))
            ->when($batchId !== null, fn ($q) => $q->where('inventory_batch_id', $batchId));

        if ($excludeUnavailable) {
            $query
                ->where(fn ($q) => $q->whereNull('inventory_batch_id')->orWhereHas('batch', function ($b): void {
                    $b->where('status', 'active')
                        ->where(fn ($e) => $e->whereNull('expires_at')->orWhere('expires_at', '>=', now()->toDateString()));
                }))
                ->where(fn ($q) => $q->whereNull('warehouse_bin_id')->orWhereHas('bin', fn ($b) => $b->where('is_active', true)));
        }

        $row = $query->selectRaw('COALESCE(SUM(on_hand_quantity - reserved_quantity), 0) AS available')->first();

        return (float) ($row->available ?? 0);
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
        $quantity = $this->decimalString($line['quantity'] ?? '0');
        $bucket = $line['bucket'] ?? self::BUCKET_ON_HAND;
        $direction = $line['direction'] ?? 'in';
        $binId = $line['warehouse_bin_id'] ?? null;
        $batchId = $line['inventory_batch_id'] ?? null;
        $warehouseId = (int) $movement->warehouse_id;

        if (bccomp($quantity, '0', 6) <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Stock movement quantities must be positive.']);
        }

        // Normalize the transaction quantity into the item's stock unit.
        // Balances are always maintained in base units; the document's
        // original quantity/unit is preserved on the movement line.
        $item = Item::query()->findOrFail($itemId);
        $conversion = $this->units->toBase($item, isset($line['unit_id']) ? (int) $line['unit_id'] : null, $quantity);
        $baseQuantity = $conversion['base_quantity'];
        $unitId = $conversion['unit_id'];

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

        $delta = $direction === 'in' ? $baseQuantity : bcmul($baseQuantity, '-1', 4);
        $newValue = bcadd($this->decimalString((string) $balance->{$column}), $delta, 4);

        if (bccomp($newValue, '0', 4) < 0) {
            if (bccomp($newValue, '-0.0001', 4) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Insufficient {$bucket} stock for item #{$itemId} (available: {$balance->{$column}}).",
                ]);
            }

            $newValue = '0.0000';
        }

        $balance->{$column} = $newValue;
        $balance->save();

        StockMovementItem::create([
            'stock_movement_id' => $movement->id,
            'item_id' => $itemId,
            'unit_id' => $unitId,
            'warehouse_id' => $warehouseId,
            'warehouse_bin_id' => $binId,
            'inventory_batch_id' => $batchId,
            'quantity' => $direction === 'in' ? $quantity : bcmul($quantity, '-1', 6),
            'base_quantity' => $delta,
        ]);
    }

    /**
     * Normalize a quantity input to a plain decimal string so all ledger
     * arithmetic stays in bcmath (no PHP float as source of truth).
     */
    private function decimalString(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        }

        $value = trim((string) $value);

        return $value === '' ? '0' : $value;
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

            try {
                return StockBalance::create([
                    'item_id' => $itemId,
                    'warehouse_id' => $warehouseId,
                    'warehouse_bin_id' => $binId,
                    'inventory_batch_id' => $batchId,
                    'on_hand_quantity' => 0,
                    'reserved_quantity' => 0,
                    'qc_hold_quantity' => 0,
                ]);
            } catch (QueryException $e) {
                // A concurrent transaction inserted the same logical balance
                // between our check and insert. The unique index on the
                // generated key columns rejects the duplicate — re-read the
                // winner's row under lock instead of failing the movement.
                if ($e->getCode() !== '23000') {
                    throw $e;
                }

                return StockBalance::query()
                    ->where('item_id', $itemId)
                    ->where('warehouse_id', $warehouseId)
                    ->when($binId === null, fn ($q) => $q->whereNull('warehouse_bin_id'), fn ($q) => $q->where('warehouse_bin_id', $binId))
                    ->when($batchId === null, fn ($q) => $q->whereNull('inventory_batch_id'), fn ($q) => $q->where('inventory_batch_id', $batchId))
                    ->lockForUpdate()
                    ->firstOrFail();
            }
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
