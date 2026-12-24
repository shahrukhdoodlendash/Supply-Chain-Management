<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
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
    ) {}

    /**
     * Available source quantity for a transfer line, honoring batch/bin.
     */
    public function availableFor(WarehouseTransferItem $item): float
    {
        return $this->ledger->available(
            $item->item_id,
            $item->transfer->source_warehouse_id,
            $item->source_bin_id,
            $item->inventory_batch_id,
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

                $available = $this->availableFor($item);

                if ($qty > $available + 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient available stock for item {$item->item->sku} (available: {$available}).",
                    ]);
                }

                $lines[] = [
                    'item_id' => $item->item_id,
                    'unit_id' => $item->unit_id,
                    'quantity' => $qty,
                    'bucket' => StockLedgerService::BUCKET_ON_HAND,
                    'direction' => 'out',
                    'warehouse_bin_id' => $item->source_bin_id,
                    'inventory_batch_id' => $item->inventory_batch_id,
                ];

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
     * @param  array<int, array{received:float, shortage?:float, damaged?:float}>  $receipts  keyed by transfer item id
     */
    public function receive(WarehouseTransfer $transfer, array $receipts, User $user, ?int $binId = null): WarehouseTransfer
    {
        $this->assertStatus($transfer, [TransferStatus::InTransit, TransferStatus::PartiallyReceived]);

        return DB::transaction(function () use ($transfer, $receipts, $user, $binId): WarehouseTransfer {
            $lines = [];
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

                $item->received_quantity = (float) $item->received_quantity + $received;
                $item->shortage_quantity = (float) $item->shortage_quantity + $shortage;
                $item->damaged_quantity = (float) $item->damaged_quantity + $damaged;
                $item->save();

                if ($received > 0) {
                    $lines[] = [
                        'item_id' => $item->item_id,
                        'unit_id' => $item->unit_id,
                        'quantity' => $received,
                        'bucket' => StockLedgerService::BUCKET_ON_HAND,
                        'direction' => 'in',
                        'warehouse_bin_id' => $binId,
                        'inventory_batch_id' => $item->inventory_batch_id,
                    ];
                }

                if ($item->inTransitQuantity() > 0.0001) {
                    $allComplete = false;
                }
            }

            if ($lines !== []) {
                $this->ledger->record(
                    StockMovementType::TransferIn,
                    $transfer->destination_warehouse_id,
                    $lines,
                    $transfer,
                    "Transfer {$transfer->transfer_number} received.",
                    $user->id,
                );
            }

            $transfer->status = $allComplete ? TransferStatus::Received : TransferStatus::PartiallyReceived;
            $transfer->received_by = $user->id;
            $transfer->save();

            $this->logger->log('transfers', 'receive', "Received transfer {$transfer->transfer_number}.", $transfer);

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
