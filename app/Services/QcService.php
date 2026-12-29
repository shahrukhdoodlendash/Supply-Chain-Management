<?php

namespace App\Services;

use App\Enums\QcResult;
use App\Enums\StockMovementType;
use App\Models\GoodsReceiptItem;
use App\Models\QcChecklistTemplate;
use App\Models\QcInspection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quality inspection lifecycle.
 *
 * Received quantities sit in the QC-hold bucket. An inspection splits the
 * inspected quantity into accepted / rejected / quarantined:
 *   - accepted     -> stays in QC hold, becomes eligible for putaway
 *   - rejected     -> leaves QC hold via a qc_rejection movement (never
 *                     becomes available stock)
 *   - quarantined  -> stays in QC hold but is excluded from putaway
 */
class QcService
{
    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Quantity of a GRN item still awaiting inspection.
     */
    public function pendingQuantity(GoodsReceiptItem $receiptItem): float
    {
        $inspected = (float) QcInspection::query()
            ->where('goods_receipt_item_id', $receiptItem->id)
            ->sum('inspected_quantity');

        return max(0.0, (float) $receiptItem->received_quantity - $inspected);
    }

    /**
     * Quantity accepted by QC and not yet put away.
     */
    public function putawayEligibleQuantity(GoodsReceiptItem $receiptItem): float
    {
        // Expired batches can never be put away into sellable stock, so
        // their accepted quantity is not eligible regardless of QC result.
        $batch = $receiptItem->resolveBatch();

        if ($batch !== null && $batch->expiryDatePassed()) {
            return 0.0;
        }

        $accepted = (float) QcInspection::query()
            ->where('goods_receipt_item_id', $receiptItem->id)
            ->sum('accepted_quantity');

        $putaway = (float) $receiptItem->putaways()->sum('quantity');

        return max(0.0, $accepted - $putaway);
    }

    /**
     * Quantity quarantined by QC (still held, not putaway-eligible).
     */
    public function quarantinedQuantity(GoodsReceiptItem $receiptItem): float
    {
        return (float) QcInspection::query()
            ->where('goods_receipt_item_id', $receiptItem->id)
            ->sum('quarantined_quantity');
    }

    /**
     * Record an inspection. Validates quantities and posts rejections to
     * the ledger inside a transaction.
     *
     * @param  array<int, array<string, mixed>>|null  $responses
     */
    public function inspect(GoodsReceiptItem $receiptItem, array $data, array $responses, User $user): QcInspection
    {
        $inspected = (float) $data['inspected_quantity'];
        $accepted = (float) ($data['accepted_quantity'] ?? 0);
        $rejected = (float) ($data['rejected_quantity'] ?? 0);
        $quarantined = (float) ($data['quarantined_quantity'] ?? 0);

        if (abs($accepted + $rejected + $quarantined - $inspected) > 0.0001) {
            throw ValidationException::withMessages([
                'quantities' => 'Accepted + rejected + quarantined must equal the inspected quantity.',
            ]);
        }

        if ($inspected <= 0) {
            throw ValidationException::withMessages([
                'inspected_quantity' => 'Inspected quantity must be greater than zero.',
            ]);
        }

        if ($inspected > $this->pendingQuantity($receiptItem) + 0.0001) {
            throw ValidationException::withMessages([
                'inspected_quantity' => "Inspected quantity cannot exceed the pending QC quantity ({$this->pendingQuantity($receiptItem)}).",
            ]);
        }

        return DB::transaction(function () use ($receiptItem, $data, $responses, $user, $inspected, $accepted, $rejected, $quarantined): QcInspection {
            $grn = $receiptItem->goodsReceipt;
            $item = $receiptItem->item;
            $batch = $receiptItem->resolveBatch();
            $template = QcChecklistTemplate::resolveFor($item);

            // Expired stock must never become sellable: accepted quantity
            // on an expired batch is rejected — the supported dispositions
            // are rejection (leaves QC hold) or quarantine (stays held).
            if ($accepted > 0 && $batch !== null && $batch->expiryDatePassed()) {
                throw ValidationException::withMessages([
                    'accepted_quantity' => "Batch {$batch->batch_number} expired on {$batch->expires_at->toDateString()}. Expired stock cannot be accepted — record it as rejected or quarantined.",
                ]);
            }

            $snapshot = $template?->checklistItems->map(fn ($i) => [
                'id' => $i->id,
                'question' => $i->question,
                'description' => $i->description,
                'response_type' => $i->response_type->value,
                'is_required' => $i->is_required,
                'acceptance_criteria' => $i->acceptance_criteria,
            ])->all();

            $result = match (true) {
                $rejected > 0 && $accepted === 0.0 && $quarantined === 0.0 => QcResult::Failed,
                $quarantined > 0 && $accepted === 0.0 && $rejected === 0.0 => QcResult::Quarantined,
                $accepted < $inspected => QcResult::PartiallyPassed,
                default => QcResult::Passed,
            };

            $inspection = QcInspection::create([
                'inspection_number' => $this->nextInspectionNumber(),
                'goods_receipt_item_id' => $receiptItem->id,
                'goods_receipt_id' => $grn->id,
                'item_id' => $item->id,
                'warehouse_id' => $grn->warehouse_id,
                'qc_checklist_template_id' => $template?->id,
                'template_snapshot' => $snapshot,
                'responses' => $responses ?: null,
                'inspection_date' => $data['inspection_date'] ?? now()->toDateString(),
                'inspector_id' => $user->id,
                'inspected_quantity' => $inspected,
                'accepted_quantity' => $accepted,
                'rejected_quantity' => $rejected,
                'quarantined_quantity' => $quarantined,
                'result' => $result,
                'remarks' => $data['remarks'] ?? null,
            ]);

            if ($rejected > 0) {
                $this->ledger->record(
                    StockMovementType::QcRejection,
                    $grn->warehouse_id,
                    [[
                        'item_id' => $item->id,
                        'unit_id' => $receiptItem->unit_id,
                        'quantity' => $rejected,
                        'bucket' => StockLedgerService::BUCKET_QC_HOLD,
                        'direction' => 'out',
                        'inventory_batch_id' => $batch?->id,
                    ]],
                    $inspection,
                    "QC rejection on {$grn->grn_number}.",
                    $user->id,
                );
            }

            $this->logger->log('qc', 'inspect', "Recorded QC inspection {$inspection->inspection_number} ({$result->label()}).", $inspection);

            return $inspection;
        });
    }

    private function nextInspectionNumber(): string
    {
        $latest = QcInspection::query()->lockForUpdate()->max('id') ?? 0;

        return 'QC-'.str_pad((string) ($latest + 1), 6, '0', STR_PAD_LEFT);
    }
}
