<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\SupplierReturnStatus;
use App\Models\SupplierReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supplier return lifecycle. Dispatching posts a supplier_return movement
 * that removes stock from on-hand. Replacements are only references —
 * replacement goods always arrive through the normal GRN + QC flow.
 */
class SupplierReturnService
{
    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Available returnable quantity for an item/bin/batch at the warehouse.
     */
    public function returnable(int $itemId, int $warehouseId, ?int $binId = null, ?int $batchId = null): float
    {
        return $this->ledger->available($itemId, $warehouseId, $binId, $batchId);
    }

    /**
     * Dispatch an approved return: remove stock via ledger movement.
     */
    public function dispatch(SupplierReturn $return, User $user): SupplierReturn
    {
        $this->assertStatus($return, [SupplierReturnStatus::Approved]);

        return DB::transaction(function () use ($return, $user): SupplierReturn {
            $lines = [];

            foreach ($return->items as $item) {
                $qty = (float) $item->return_quantity;

                if ($qty <= 0) {
                    continue;
                }

                $available = $this->returnable($item->item_id, $return->warehouse_id, $item->warehouse_bin_id, $item->inventory_batch_id);

                if ($qty > $available + 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock to return for item {$item->item->sku} (available: {$available}).",
                    ]);
                }

                $lines[] = [
                    'item_id' => $item->item_id,
                    'unit_id' => $item->unit_id,
                    'quantity' => $qty,
                    'bucket' => StockLedgerService::BUCKET_ON_HAND,
                    'direction' => 'out',
                    'warehouse_bin_id' => $item->warehouse_bin_id,
                    'inventory_batch_id' => $item->inventory_batch_id,
                ];
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['items' => 'Nothing to dispatch.']);
            }

            $this->ledger->record(
                StockMovementType::SupplierReturn,
                $return->warehouse_id,
                $lines,
                $return,
                "Supplier return {$return->return_number} dispatched to {$return->supplier->name}.",
                $user->id,
            );

            $return->status = SupplierReturnStatus::Dispatched;
            $return->dispatched_by = $user->id;
            $return->save();

            $this->logger->log('supplier_returns', 'dispatch', "Dispatched supplier return {$return->return_number}.", $return);

            return $return->fresh('items');
        });
    }

    /**
     * Mark a dispatched return as completed (goods handed over / credit noted).
     */
    public function complete(SupplierReturn $return, User $user): SupplierReturn
    {
        $this->assertStatus($return, [SupplierReturnStatus::Dispatched]);

        $return->status = SupplierReturnStatus::Completed;
        $return->completed_by = $user->id;
        $return->save();

        $this->logger->log('supplier_returns', 'complete', "Completed supplier return {$return->return_number}.", $return);

        return $return;
    }

    public function reject(SupplierReturn $return, User $user): SupplierReturn
    {
        $this->assertStatus($return, [SupplierReturnStatus::Submitted, SupplierReturnStatus::Approved]);

        $return->status = SupplierReturnStatus::Rejected;
        $return->save();

        $this->logger->log('supplier_returns', 'reject', "Rejected supplier return {$return->return_number}.", $return);

        return $return;
    }

    public function cancel(SupplierReturn $return, User $user): SupplierReturn
    {
        $this->assertStatus($return, [SupplierReturnStatus::Draft, SupplierReturnStatus::Submitted, SupplierReturnStatus::Approved]);

        $return->status = SupplierReturnStatus::Cancelled;
        $return->save();

        $this->logger->log('supplier_returns', 'cancel', "Cancelled supplier return {$return->return_number}.", $return);

        return $return;
    }

    public function nextReturnNumber(): string
    {
        $latest = SupplierReturn::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'SR-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * @param  list<SupplierReturnStatus>  $allowed
     */
    private function assertStatus(SupplierReturn $return, array $allowed): void
    {
        if (! in_array($return->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Return cannot be processed in status {$return->status->label()}.",
            ]);
        }
    }
}
