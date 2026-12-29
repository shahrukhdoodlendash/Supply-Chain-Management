<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\GoodsReceiptItem;
use App\Models\Putaway;
use App\Models\User;
use App\Models\WarehouseBin;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Putaway moves QC-accepted quantities from the QC-hold bucket into
 * on-hand stock at a specific bin. One receipt line can be split across
 * multiple bins.
 */
class PutawayService
{
    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly QcService $qc,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Execute a putaway for a GRN item line into a bin.
     */
    public function putaway(GoodsReceiptItem $receiptItem, WarehouseBin $bin, float $quantity, User $user): Putaway
    {
        $grn = $receiptItem->goodsReceipt;

        if ((int) $bin->warehouse_id !== (int) $grn->warehouse_id) {
            throw ValidationException::withMessages([
                'warehouse_bin_id' => 'The storage location must belong to the receiving warehouse.',
            ]);
        }

        if (! $bin->is_active) {
            throw ValidationException::withMessages([
                'warehouse_bin_id' => 'Inactive storage locations cannot be used for putaway.',
            ]);
        }

        // Expired batches can never enter sellable on-hand stock.
        $batch = $receiptItem->resolveBatch();

        if ($batch !== null && $batch->expiryDatePassed()) {
            throw ValidationException::withMessages([
                'quantity' => "Batch {$batch->batch_number} expired on {$batch->expires_at->toDateString()} and cannot be put away.",
            ]);
        }

        $eligible = $this->qc->putawayEligibleQuantity($receiptItem);

        if ($quantity <= 0 || $quantity > $eligible + 0.0001) {
            throw ValidationException::withMessages([
                'quantity' => "Putaway quantity cannot exceed the remaining accepted quantity ({$eligible}).",
            ]);
        }

        return DB::transaction(function () use ($receiptItem, $bin, $quantity, $user, $grn): Putaway {
            $batch = $receiptItem->resolveBatch();

            // Re-validate expiry inside the transaction: the batch may have
            // lapsed since the request was loaded.
            if ($batch !== null && $batch->expiryDatePassed()) {
                throw ValidationException::withMessages([
                    'quantity' => "Batch {$batch->batch_number} expired on {$batch->expires_at->toDateString()} and cannot be put away.",
                ]);
            }

            // qc_hold -> on_hand at the destination bin
            $this->ledger->record(
                StockMovementType::Putaway,
                $grn->warehouse_id,
                [
                    [
                        'item_id' => $receiptItem->item_id,
                        'unit_id' => $receiptItem->unit_id,
                        'quantity' => $quantity,
                        'bucket' => StockLedgerService::BUCKET_QC_HOLD,
                        'direction' => 'out',
                        'inventory_batch_id' => $batch?->id,
                    ],
                    [
                        'item_id' => $receiptItem->item_id,
                        'unit_id' => $receiptItem->unit_id,
                        'quantity' => $quantity,
                        'bucket' => StockLedgerService::BUCKET_ON_HAND,
                        'direction' => 'in',
                        'warehouse_bin_id' => $bin->id,
                        'inventory_batch_id' => $batch?->id,
                    ],
                ],
                $receiptItem,
                "Putaway {$quantity} of item {$receiptItem->item->sku} to {$bin->fullCode()}.",
                $user->id,
            );

            $putaway = Putaway::create([
                'goods_receipt_item_id' => $receiptItem->id,
                'item_id' => $receiptItem->item_id,
                'warehouse_id' => $grn->warehouse_id,
                'warehouse_bin_id' => $bin->id,
                'inventory_batch_id' => $batch?->id,
                'quantity' => $quantity,
                'putaway_at' => now(),
                'created_by' => $user->id,
            ]);

            $this->logger->log('putaway', 'execute', "Put away {$quantity} of {$receiptItem->item->sku} into bin {$bin->fullCode()}.", $putaway);

            return $putaway;
        });
    }
}
