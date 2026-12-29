<?php

namespace App\Services;

use App\Enums\GrnStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryBatch;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goods Received Note lifecycle. Confirming a GRN posts goods_receipt
 * movements into the QC-hold bucket and creates batch records. Stock does
 * NOT become available until QC acceptance + putaway.
 */
class ReceivingService
{
    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Quantity of a PO line already received through non-cancelled GRNs.
     */
    public function receivedForPoItem(PurchaseOrderItem $poItem, ?int $excludeGrnId = null): float
    {
        return (float) GoodsReceiptItem::query()
            ->where('purchase_order_item_id', $poItem->id)
            ->when($excludeGrnId, fn ($q) => $q->where('goods_receipt_id', '!=', $excludeGrnId))
            ->whereHas('goodsReceipt', fn ($q) => $q->where('status', '!=', GrnStatus::Cancelled->value))
            ->sum('received_quantity');
    }

    public function outstandingForPoItem(PurchaseOrderItem $poItem, ?int $excludeGrnId = null): float
    {
        return max(0.0, (float) $poItem->quantity - $this->receivedForPoItem($poItem, $excludeGrnId));
    }

    /**
     * Create a draft GRN against a submitted purchase order.
     *
     * @param  array<int, array<string, mixed>>  $lines  keyed by purchase_order_item_id
     */
    public function createDraft(PurchaseOrder $po, array $header, array $lines, User $user): GoodsReceipt
    {
        if ($po->status !== PurchaseOrderStatus::Submitted) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'Only submitted purchase orders can be received.',
            ]);
        }

        if ((int) $po->warehouse_id !== (int) $header['warehouse_id']) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'The receiving warehouse must match the purchase order warehouse.',
            ]);
        }

        return DB::transaction(function () use ($po, $header, $lines, $user): GoodsReceipt {
            $grn = GoodsReceipt::create([
                'grn_number' => $this->nextGrnNumber(),
                'purchase_order_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'warehouse_id' => $header['warehouse_id'],
                'received_date' => $header['received_date'],
                'delivery_challan_no' => $header['delivery_challan_no'] ?? null,
                'supplier_invoice_no' => $header['supplier_invoice_no'] ?? null,
                'remarks' => $header['remarks'] ?? null,
                'status' => GrnStatus::Draft,
                'received_by' => $user->id,
            ]);

            foreach ($po->items as $poItem) {
                $line = $lines[$poItem->id] ?? null;

                if ($line === null) {
                    continue;
                }

                $received = (float) ($line['received_quantity'] ?? 0);
                $damaged = (float) ($line['damaged_quantity'] ?? 0);
                $rejected = (float) ($line['rejected_quantity'] ?? 0);

                if ($received <= 0 && $damaged <= 0 && $rejected <= 0) {
                    continue;
                }

                $this->assertLineWithinOutstanding($poItem, $received);

                if ($damaged + $rejected > $received) {
                    throw ValidationException::withMessages([
                        'items' => "Damaged + rejected cannot exceed received quantity for item {$poItem->item->sku}.",
                    ]);
                }

                $this->assertBatchDates($line, $poItem->item->sku);

                GoodsReceiptItem::create([
                    'goods_receipt_id' => $grn->id,
                    'purchase_order_item_id' => $poItem->id,
                    'item_id' => $poItem->item_id,
                    'unit_id' => $poItem->unit_id,
                    'ordered_quantity' => $poItem->quantity,
                    'received_quantity' => $received,
                    'damaged_quantity' => $damaged,
                    'rejected_quantity' => $rejected,
                    'accepted_quantity' => max(0.0, $received - $damaged - $rejected),
                    'batch_number' => $line['batch_number'] ?? null,
                    'manufactured_at' => $line['manufactured_at'] ?? null,
                    'expires_at' => $line['expires_at'] ?? null,
                ]);
            }

            if ($grn->items()->count() === 0) {
                throw ValidationException::withMessages([
                    'items' => 'At least one item must be received.',
                ]);
            }

            $this->logger->log('grn', 'create', "Created draft GRN {$grn->grn_number} for PO {$po->po_number}.", $grn);

            return $grn->load('items');
        });
    }

    /**
     * Confirm a draft GRN: post stock into QC hold and create batches.
     *
     * Lines whose batch expiry has already passed — or falls before the
     * received date — require the grn.receive_expired permission plus a
     * mandatory recorded reason. Even then the stock only enters QC hold;
     * QC and putaway keep it out of sellable inventory.
     */
    public function confirm(GoodsReceipt $grn, User $user, ?string $expiryExceptionReason = null): GoodsReceipt
    {
        if ($grn->status !== GrnStatus::Draft) {
            throw ValidationException::withMessages(['status' => 'Only draft GRNs can be confirmed.']);
        }

        return DB::transaction(function () use ($grn, $user, $expiryExceptionReason): GoodsReceipt {
            $movementLines = [];
            $expiredLines = [];

            foreach ($grn->items as $item) {
                // Re-validate outstanding at confirm time, excluding this GRN's own quantities.
                $poItem = $item->purchaseOrderItem;
                $outstanding = $this->outstandingForPoItem($poItem, $grn->id);

                if ((float) $item->received_quantity > $outstanding + 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "Received quantity for item {$poItem->item->sku} now exceeds the outstanding PO quantity.",
                    ]);
                }

                $batch = $this->createBatch($grn, $item);

                if ($this->requiresExpiryException($grn, $item, $batch)) {
                    $expiredLines[] = [
                        'item' => $poItem->item->sku,
                        'batch' => $batch->batch_number,
                        'expires_at' => $batch->expires_at?->toDateString(),
                    ];
                }

                $movementLines[] = [
                    'item_id' => $item->item_id,
                    'unit_id' => $item->unit_id,
                    'quantity' => (float) $item->received_quantity,
                    'bucket' => StockLedgerService::BUCKET_QC_HOLD,
                    'direction' => 'in',
                    'inventory_batch_id' => $batch->id,
                ];
            }

            if ($expiredLines !== []) {
                $summary = collect($expiredLines)
                    ->map(fn (array $l) => "{$l['item']} (batch {$l['batch']}, expiry {$l['expires_at']})")
                    ->implode('; ');

                if (! $user->can('grn.receive_expired')) {
                    throw ValidationException::withMessages([
                        'expiry' => "Expired batch(es) cannot be received without the receive-expired permission: {$summary}.",
                    ]);
                }

                if (trim((string) $expiryExceptionReason) === '') {
                    throw ValidationException::withMessages([
                        'expiry_exception_reason' => 'A reason is required to record an expired-batch receipt.',
                    ]);
                }
            }

            $this->ledger->record(
                StockMovementType::GoodsReceipt,
                $grn->warehouse_id,
                $movementLines,
                $grn,
                "GRN {$grn->grn_number} confirmed.".($expiredLines !== [] ? ' Contains expired batches recorded under expiry exception.' : ''),
                $user->id,
            );

            $grn->status = $this->resolveStatus($grn->fresh('items.purchaseOrderItem'));
            $grn->save();

            $this->logger->log('grn', 'confirm', "Confirmed GRN {$grn->grn_number}.", $grn);

            if ($expiredLines !== []) {
                $this->logger->log('grn', 'confirm_expired', "Confirmed GRN {$grn->grn_number} with expired batch(es): ".collect($expiredLines)->map(fn (array $l) => "{$l['item']}/{$l['batch']}")->implode(', ').'.', $grn, [
                    'reason' => $expiryExceptionReason,
                    'expired_lines' => $expiredLines,
                ]);
            }

            return $grn->fresh(['items', 'items.batch']);
        });
    }

    public function cancel(GoodsReceipt $grn, User $user, ?string $reason = null): GoodsReceipt
    {
        if (! in_array($grn->status, [GrnStatus::Draft, GrnStatus::Received, GrnStatus::PartiallyReceived], true)) {
            throw ValidationException::withMessages(['status' => 'This GRN can no longer be cancelled.']);
        }

        // If stock was already posted, reverse the QC-hold quantities.
        if ($grn->status !== GrnStatus::Draft) {
            $lines = $grn->items->map(fn (GoodsReceiptItem $i) => [
                'item_id' => $i->item_id,
                'unit_id' => $i->unit_id,
                'quantity' => (float) $i->received_quantity,
                'bucket' => StockLedgerService::BUCKET_QC_HOLD,
                'direction' => 'out',
                'inventory_batch_id' => $i->resolveBatch()?->id,
            ])->all();

            if ($lines !== []) {
                $this->ledger->record(
                    StockMovementType::StockAdjustment,
                    $grn->warehouse_id,
                    $lines,
                    $grn,
                    'GRN '.$grn->grn_number.' cancelled — QC hold reversed.'.($reason ? " Reason: {$reason}" : ''),
                    $user->id,
                );
            }
        }

        $grn->status = GrnStatus::Cancelled;
        $grn->save();

        $this->logger->log('grn', 'cancel', "Cancelled GRN {$grn->grn_number}.", $grn);

        return $grn;
    }

    /**
     * Whether receiving this line requires an expiry exception: the batch
     * expiry has already passed, or falls before the GRN received date.
     * The expiry date itself remains the last valid day.
     */
    public function requiresExpiryException(GoodsReceipt $grn, GoodsReceiptItem $item, ?InventoryBatch $batch = null): bool
    {
        $expiresAt = $batch?->expires_at ?? $item->expires_at;

        if ($expiresAt === null) {
            return false;
        }

        $threshold = $grn->received_date->greaterThan(now()->startOfDay())
            ? $grn->received_date
            : now()->startOfDay();

        return $expiresAt->lt($threshold);
    }

    public function assertBatchDates(array $line, string $sku): void
    {
        $manufacturedAt = $line['manufactured_at'] ?? null;
        $expiresAt = $line['expires_at'] ?? null;

        if ($manufacturedAt !== null && $expiresAt !== null && $expiresAt < $manufacturedAt) {
            throw ValidationException::withMessages([
                'items' => "Expiry date cannot be before the manufacture date for item {$sku}.",
            ]);
        }
    }

    private function assertLineWithinOutstanding(PurchaseOrderItem $poItem, float $quantity): void
    {
        $outstanding = $this->outstandingForPoItem($poItem);

        if ($quantity > $outstanding + 0.0001) {
            throw ValidationException::withMessages([
                'items' => "Received quantity for item {$poItem->item->sku} ({$quantity}) exceeds outstanding PO quantity ({$outstanding}).",
            ]);
        }
    }

    private function createBatch(GoodsReceipt $grn, GoodsReceiptItem $item): InventoryBatch
    {
        $existing = InventoryBatch::query()
            ->where('goods_receipt_item_id', $item->id)
            ->first();

        $batchNumber = $item->batch_number ?: 'LOT-'.str_pad((string) $item->id, 6, '0', STR_PAD_LEFT);

        // Batches are unique per (item, warehouse, batch_number): a batch
        // number already received at this warehouse resolves to the
        // existing batch instead of creating a duplicate row.
        $existing ??= InventoryBatch::query()
            ->where('item_id', $item->item_id)
            ->where('warehouse_id', $grn->warehouse_id)
            ->where('batch_number', $batchNumber)
            ->first();

        if ($existing) {
            $existing->increment('received_quantity', (float) $item->received_quantity);

            return $existing->fresh();
        }

        return InventoryBatch::create([
            'batch_number' => $batchNumber,
            'item_id' => $item->item_id,
            'supplier_id' => $grn->supplier_id,
            'goods_receipt_item_id' => $item->id,
            'warehouse_id' => $grn->warehouse_id,
            'manufactured_at' => $item->manufactured_at,
            'expires_at' => $item->expires_at,
            'received_quantity' => $item->received_quantity,
            'status' => 'active',
        ]);
    }

    private function resolveStatus(GoodsReceipt $grn): GrnStatus
    {
        $po = $grn->purchaseOrder()->with('items')->firstOrFail();
        $allComplete = $po->items->every(
            fn (PurchaseOrderItem $i) => $this->outstandingForPoItem($i) <= 0.0001
        );

        if ($allComplete) {
            return GrnStatus::FullyReceived;
        }

        $anyPrevious = GoodsReceipt::query()
            ->where('purchase_order_id', $po->id)
            ->where('id', '!=', $grn->id)
            ->whereIn('status', [GrnStatus::Received->value, GrnStatus::PartiallyReceived->value, GrnStatus::FullyReceived->value])
            ->exists();

        return $anyPrevious ? GrnStatus::PartiallyReceived : GrnStatus::Received;
    }

    private function nextGrnNumber(): string
    {
        $latest = GoodsReceipt::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'GRN-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }
}
