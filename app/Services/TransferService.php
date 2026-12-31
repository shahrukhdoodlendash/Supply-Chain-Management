<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
use App\Enums\WarehouseType;
use App\Models\User;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Warehouse transfer lifecycle.
 *
 * Dispatch decrements source on-hand stock (transfer_out). Receipt
 * increments destination on-hand stock (transfer_in). In-transit
 * quantities live only on transfer items — destination stock is never
 * counted before receipt.
 */
class TransferService
{
    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly ActivityLogger $logger,
        private readonly UnitConversionService $units,
    ) {}

    /**
     * Available source quantity for a transfer line, honoring batch/bin.
     */
    public function availableFor(WarehouseTransferItem $item): float
    {
        $warehouseId = $item->transfer->source_warehouse_id;

        // A specified source bin means "stock at that location"; a null bin
        // means "anywhere in the source warehouse". Expired batches and
        // inactive bins are excluded from dispatchable stock.
        if ($item->source_bin_id !== null) {
            return $this->ledger->availableAtLocation(
                $item->item_id, $warehouseId, $item->source_bin_id, $item->inventory_batch_id, true,
            );
        }

        return $this->ledger->availableInWarehouse(
            $item->item_id, $warehouseId, $item->inventory_batch_id, true,
        );
    }

    /**
     * Dispatch a transfer (or a subset of lines): post transfer_out
     * movements at the source warehouse.
     *
     * @param  array<int, array{item_id:int, quantity:float, shortage?:float, damaged?:float}>|null  $receipts  for receipt step
     */
    public function dispatch(WarehouseTransfer $transfer, User $user): WarehouseTransfer
    {
        $this->assertStatus($transfer, [TransferStatus::Approved, TransferStatus::Submitted]);

        return DB::transaction(function () use ($transfer, $user): WarehouseTransfer {
            $lines = [];

            foreach ($transfer->items as $item) {
                $qty = (float) $item->requested_quantity - (float) $item->dispatched_quantity;

                if ($qty <= 0) {
                    continue;
                }

                // Balances are maintained in the item's stock (base) unit,
                // so availability checks and allocation run in base units.
                // The transfer document keeps its transaction unit; ledger
                // lines are posted in stock units to avoid double conversion.
                $stockUnitId = (int) $item->item->unit_id;
                $qtyBase = (float) $this->units->toBase(
                    $item->item,
                    $item->unit_id !== null ? (int) $item->unit_id : null,
                    $qty,
                )['base_quantity'];

                $available = $this->availableFor($item);

                if ($qtyBase > $available + 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient available stock for item {$item->item->sku} (available: {$available}).",
                    ]);
                }

                // Allocate across actual balance rows so the ledger 'out'
                // lines decrement the same locations/batches that
                // availability was computed from.
                $allocated = 0.0;

                foreach ($this->ledger->allocatableBalances(
                    $item->item_id,
                    $transfer->source_warehouse_id,
                    $item->source_bin_id,
                    $item->inventory_batch_id,
                ) as $balance) {
                    if ($qtyBase - $allocated <= 0.0001) {
                        break;
                    }

                    $take = min($qtyBase - $allocated, $balance->availableQuantity());

                    if ($take <= 0.0001) {
                        continue;
                    }

                    $lines[] = [
                        'item_id' => $item->item_id,
                        'unit_id' => $stockUnitId,
                        'quantity' => $take,
                        'bucket' => StockLedgerService::BUCKET_ON_HAND,
                        'direction' => 'out',
                        'warehouse_bin_id' => $balance->warehouse_bin_id,
                        'inventory_batch_id' => $balance->inventory_batch_id,
                    ];

                    $allocated += $take;
                }

                if ($allocated + 0.0001 < $qtyBase) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient allocatable stock for item {$item->item->sku}.",
                    ]);
                }

                $item->dispatched_quantity = (float) $item->dispatched_quantity + $qty;
                $item->save();
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['items' => 'Nothing left to dispatch.']);
            }

            $this->ledger->record(
                StockMovementType::TransferOut,
                $transfer->source_warehouse_id,
                $lines,
                $transfer,
                "Transfer {$transfer->transfer_number} dispatched.",
                $user->id,
            );

            $transfer->status = TransferStatus::InTransit;
            $transfer->dispatched_by = $user->id;
            $transfer->save();

            $this->logger->log('transfers', 'dispatch', "Dispatched transfer {$transfer->transfer_number}.", $transfer);

            return $transfer->fresh('items');
        });
    }

    /**
     * Receive (part of) a dispatched/in-transit transfer at destination.
     *
     * @param  array<int, array{received:float, shortage?:float, damaged?:float, expiry_exception_reason?:string}>  $receipts  keyed by transfer item id
     */
    public function receive(WarehouseTransfer $transfer, array $receipts, User $user, ?int $binId = null): WarehouseTransfer
    {
        $this->assertStatus($transfer, [TransferStatus::InTransit, TransferStatus::PartiallyReceived]);

        // Branch-destined stock must be received through the Phase 4
        // Transfer In (TI) flow so there is exactly one authoritative
        // stock posting. Receiving here would double-count inventory.
        if ($transfer->destinationWarehouse?->type === WarehouseType::Branch) {
            throw ValidationException::withMessages([
                'status' => 'Branch-destined transfers must be received through Transfer In (TI), not the warehouse transfer receive action.',
            ]);
        }

        return DB::transaction(function () use ($transfer, $receipts, $user, $binId): WarehouseTransfer {
            $lines = [];
            $expiredLines = [];
            $allComplete = true;

            foreach ($transfer->items as $item) {
                $receipt = $receipts[$item->id] ?? null;

                if ($receipt === null) {
                    continue;
                }

                $inTransit = $item->inTransitQuantity();
                $received = min((float) ($receipt['received'] ?? 0), $inTransit);
                $shortage = (float) ($receipt['shortage'] ?? 0);
                $damaged = (float) ($receipt['damaged'] ?? 0);

                if ($received + $shortage + $damaged > $inTransit + 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "Received + shortage + damaged cannot exceed in-transit quantity for item {$item->item->sku} ({$inTransit}).",
                    ]);
                }

                // Recheck expiry at receipt time - stock may have expired in transit.
                $batch = $item->batch;
                $isExpired = $batch !== null && $batch->expiryDatePassed();

                if ($isExpired && $received > 0) {
                    $expiredLines[] = [
                        'item' => $item->item->sku,
                        'batch' => $batch->batch_number,
                        'expires_at' => $batch->expires_at?->toDateString(),
                        'quantity' => $received,
                    ];
                }

                $item->received_quantity = (float) $item->received_quantity + $received;
                $item->shortage_quantity = (float) $item->shortage_quantity + $shortage;
                $item->damaged_quantity = (float) $item->damaged_quantity + $damaged;
                $item->save();

                if ($received > 0) {
                    // Expired stock goes to qc_hold, normal stock to on_hand.
                    $bucket = $isExpired ? StockLedgerService::BUCKET_QC_HOLD : StockLedgerService::BUCKET_ON_HAND;

                    $lines[] = [
                        'item_id' => $item->item_id,
                        'unit_id' => $item->unit_id,
                        'quantity' => $received,
                        'bucket' => $bucket,
                        'direction' => 'in',
                        'warehouse_bin_id' => $binId,
                        'inventory_batch_id' => $item->inventory_batch_id,
                    ];
                }

                if ($item->inTransitQuantity() > 0.0001) {
                    $allComplete = false;
                }
            }

            // Check expiry authorization for expired lines.
            if ($expiredLines !== []) {
                $summary = collect($expiredLines)
                    ->map(fn (array $l) => "{$l['item']} (batch {$l['batch']}, expiry {$l['expires_at']}, qty {$l['quantity']})")
                    ->implode('; ');

                if (! $user->can('transfers.receive_expired')) {
                    throw ValidationException::withMessages([
                        'expiry' => "Expired batch(es) cannot be received without the transfers.receive_expired permission: {$summary}.",
                    ]);
                }

                $reason = $receipts[array_key_first($receipts)]['expiry_exception_reason'] ?? null;

                if (trim((string) $reason) === '') {
                    throw ValidationException::withMessages([
                        'expiry_exception_reason' => 'A reason is required to receive expired batch(es).',
                    ]);
                }
            }

            if ($lines !== []) {
                $message = "Transfer {$transfer->transfer_number} received.";
                if ($expiredLines !== []) {
                    $message .= ' Contains expired batch(es) received under expiry exception.';
                }

                $this->ledger->record(
                    StockMovementType::TransferIn,
                    $transfer->destination_warehouse_id,
                    $lines,
                    $transfer,
                    $message,
                    $user->id,
                );
            }

            $transfer->status = $allComplete ? TransferStatus::Received : TransferStatus::PartiallyReceived;
            $transfer->received_by = $user->id;
            $transfer->save();

            $this->logger->log('transfers', 'receive', "Received transfer {$transfer->transfer_number}.", $transfer);

            if ($expiredLines !== []) {
                $this->logger->log('transfers', 'receive_expired', "Received transfer {$transfer->transfer_number} with expired batch(es): ".collect($expiredLines)->map(fn (array $l) => "{$l['item']}/{$l['batch']}")->implode(', ').'.', $transfer, [
                    'reason' => $reason,
                    'expired_lines' => $expiredLines,
                ]);
            }

            return $transfer->fresh('items');
        });
    }

    /**
     * Cancel a transfer that has not been dispatched.
     */
    public function cancel(WarehouseTransfer $transfer, User $user): WarehouseTransfer
    {
        $this->assertStatus($transfer, [TransferStatus::Draft, TransferStatus::Submitted, TransferStatus::Approved]);

        $transfer->status = TransferStatus::Cancelled;
        $transfer->save();

        $this->logger->log('transfers', 'cancel', "Cancelled transfer {$transfer->transfer_number}.", $transfer);

        return $transfer;
    }

    /**
     * @param  list<TransferStatus>  $allowed
     */
    private function assertStatus(WarehouseTransfer $transfer, array $allowed): void
    {
        if (! in_array($transfer->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Transfer cannot be processed in status {$transfer->status->label()}.",
            ]);
        }
    }

    public function nextTransferNumber(): string
    {
        $latest = WarehouseTransfer::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'TRF-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }
}
