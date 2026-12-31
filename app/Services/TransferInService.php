<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\TransferInStatus;
use App\Enums\TransferStatus;
use App\Enums\WarehouseType;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\TransferIn;
use App\Models\TransferInItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfer In (TI) — the authoritative branch receiving workflow for
 * stock dispatched from another warehouse.
 *
 * Only accepted quantities post to branch stock, always through
 * StockLedgerService. Verification recalculates all expectations under
 * row locks, so cumulative receipts across multiple TIs can never
 * exceed what was dispatched (unless an authorized over-receipt is
 * explicitly recorded).
 */
class TransferInService
{
    private const EPSILON = 0.0001;

    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly ActivityLogger $logger,
        private readonly UnitConversionService $units,
    ) {}

    // ------------------------------------------------------------------
    // Creation
    // ------------------------------------------------------------------

    /**
     * Create a TI against an in-transit warehouse transfer whose
     * destination is a branch. Lines are snapshotted from the transfer
     * items still in transit; expected quantities are refreshed on every
     * draft edit and re-validated under lock at verification.
     */
    public function createForTransfer(WarehouseTransfer $transfer, User $user, array $data = [], ?array $wtiIds = null): TransferIn
    {
        if (! in_array($transfer->status, [TransferStatus::InTransit, TransferStatus::PartiallyReceived], true)) {
            throw ValidationException::withMessages([
                'status' => "Transfer cannot be received in status {$transfer->status->label()}.",
            ]);
        }

        $destination = $transfer->destinationWarehouse;

        if ($destination?->type !== WarehouseType::Branch) {
            throw ValidationException::withMessages([
                'warehouse_transfer_id' => 'Transfer In requires a branch destination warehouse.',
            ]);
        }

        if (! $destination->is_active) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'The destination branch is inactive.',
            ]);
        }

        return DB::transaction(function () use ($transfer, $user, $data, $destination, $wtiIds): TransferIn {
            $ti = TransferIn::create([
                'ti_number' => $this->nextTiNumber(),
                'warehouse_id' => $destination->id,
                'warehouse_transfer_id' => $transfer->id,
                'source_warehouse_id' => $transfer->source_warehouse_id,
                'ti_date' => $data['ti_date'] ?? now()->toDateString(),
                'status' => TransferInStatus::Draft,
                'notes' => $data['notes'] ?? null,
                'invoice_number' => $data['invoice_number'] ?? null,
                'created_by' => $user->id,
            ]);

            $lines = [];
            $selected = $wtiIds !== null ? array_map('intval', $wtiIds) : null;

            if ($selected !== null) {
                $validIds = $transfer->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
                $invalid = array_diff($selected, $validIds);

                if ($invalid !== []) {
                    throw ValidationException::withMessages([
                        'items' => 'One or more selected lines do not belong to this transfer.',
                    ]);
                }
            }

            foreach ($transfer->items()->with('batch')->get() as $wti) {
                if ($selected !== null && ! in_array((int) $wti->id, $selected, true)) {
                    continue;
                }

                $remaining = $wti->inTransitQuantity();

                if ($remaining <= self::EPSILON) {
                    continue;
                }

                $lines[] = [
                    'warehouse_transfer_item_id' => $wti->id,
                    'item_id' => $wti->item_id,
                    'received_item_id' => null,
                    'unit_id' => $wti->unit_id,
                    'bin_id' => null,
                    'batch_number' => $wti->batch?->batch_number,
                    'manufactured_at' => $wti->batch?->manufactured_at?->toDateString(),
                    'expires_at' => $wti->batch?->expires_at?->toDateString(),
                    'expected_quantity' => $remaining,
                    'physical_quantity' => 0,
                    'accepted_quantity' => 0,
                    'damaged_quantity' => 0,
                    'rejected_quantity' => 0,
                    'missing_quantity' => 0,
                    'discrepancy_note' => null,
                ];
            }

            if ($lines === []) {
                throw ValidationException::withMessages([
                    'warehouse_transfer_id' => 'This transfer has no remaining in-transit quantities to receive.',
                ]);
            }

            $ti->items()->createMany($lines);

            $this->logger->log('transfer_in', 'create', "Created TI {$ti->ti_number} for transfer {$transfer->transfer_number}.", $ti);

            return $ti->fresh('items');
        });
    }

    /**
     * Create a manual TI — stock received at a branch without a linked
     * warehouse transfer. Requires a documented reason (notes) and an
     * optional source warehouse reference.
     */
    public function createManual(User $user, array $data): TransferIn
    {
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);

        if ($warehouse->type !== WarehouseType::Branch) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Manual Transfer In requires a branch warehouse.',
            ]);
        }

        if (! $warehouse->is_active) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'The branch warehouse is inactive.',
            ]);
        }

        if ($data['source_warehouse_id'] ?? null) {
            Warehouse::query()->findOrFail($data['source_warehouse_id']);
        }

        return DB::transaction(function () use ($user, $data, $warehouse): TransferIn {
            $ti = TransferIn::create([
                'ti_number' => $this->nextTiNumber(),
                'warehouse_id' => $warehouse->id,
                'warehouse_transfer_id' => null,
                'source_warehouse_id' => $data['source_warehouse_id'] ?? null,
                'ti_date' => $data['ti_date'] ?? now()->toDateString(),
                'status' => TransferInStatus::Draft,
                'notes' => $data['notes'],
                'invoice_number' => $data['invoice_number'] ?? null,
                'created_by' => $user->id,
            ]);

            $this->syncLines($ti, $data['lines'] ?? []);

            $this->logger->log('transfer_in', 'create', "Created manual TI {$ti->ti_number}.", $ti);

            return $ti->fresh('items');
        });
    }

    /**
     * Edit a draft TI: header fields plus a full line replacement.
     * Submitted/verified/cancelled TIs are immutable.
     */
    public function updateDraft(TransferIn $ti, array $data): TransferIn
    {
        $this->assertDraft($ti);

        return DB::transaction(function () use ($ti, $data): TransferIn {
            $ti->update(collect($data)->only(['ti_date', 'notes', 'invoice_number'])->all());

            if (array_key_exists('lines', $data)) {
                $ti->items()->delete();
                $this->syncLines($ti->fresh(), $data['lines']);
            }

            return $ti->fresh('items');
        });
    }

    /**
     * Replace a TI's lines. For transfer-linked TIs each line must
     * reference a warehouse transfer item of the linked transfer; item,
     * unit and expected quantity are always derived server-side so a
     * client cannot tamper with expectations.
     */
    private function syncLines(TransferIn $ti, array $lines): void
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'A Transfer In requires at least one line.']);
        }

        $linkedWtis = $ti->warehouse_transfer_id !== null
            ? WarehouseTransferItem::query()
                ->where('warehouse_transfer_id', $ti->warehouse_transfer_id)
                ->with('batch')
                ->get()
                ->keyBy('id')
            : collect();

        $seen = [];

        foreach ($lines as $index => $line) {
            $key = 'lines.'.$index;

            if ($ti->warehouse_transfer_id !== null) {
                $wtiId = $line['warehouse_transfer_item_id'] ?? null;
                $wti = $wtiId !== null ? $linkedWtis->get((int) $wtiId) : null;

                if ($wti === null) {
                    throw ValidationException::withMessages([
                        $key.'.warehouse_transfer_item_id' => 'The line does not reference an item of the linked transfer.',
                    ]);
                }

                if (isset($seen[$wti->id])) {
                    throw ValidationException::withMessages([
                        $key.'.warehouse_transfer_item_id' => 'The same transfer item cannot be added twice.',
                    ]);
                }

                $seen[$wti->id] = true;

                if ($wti->inTransitQuantity() <= self::EPSILON) {
                    throw ValidationException::withMessages([
                        $key.'.warehouse_transfer_item_id' => "No in-transit quantity remains for item {$wti->item->sku}.",
                    ]);
                }

                $attributes = [
                    'warehouse_transfer_item_id' => $wti->id,
                    'item_id' => $wti->item_id,
                    'unit_id' => $wti->unit_id,
                    'expected_quantity' => $wti->inTransitQuantity(),
                    'received_item_id' => $line['received_item_id'] ?? null,
                    'batch_number' => $line['batch_number'] ?? $wti->batch?->batch_number,
                    'manufactured_at' => $line['manufactured_at'] ?? $wti->batch?->manufactured_at?->toDateString(),
                    'expires_at' => $line['expires_at'] ?? $wti->batch?->expires_at?->toDateString(),
                ];
            } else {
                if (empty($line['item_id'])) {
                    throw ValidationException::withMessages([
                        $key.'.item_id' => 'A manual Transfer In line requires an item.',
                    ]);
                }

                Item::query()->active()->findOrFail($line['item_id']);

                $attributes = [
                    'warehouse_transfer_item_id' => null,
                    'item_id' => $line['item_id'],
                    'received_item_id' => $line['received_item_id'] ?? null,
                    'unit_id' => $line['unit_id'] ?? null,
                    'expected_quantity' => $line['expected_quantity'] ?? 0,
                    'batch_number' => $line['batch_number'] ?? null,
                    'manufactured_at' => $line['manufactured_at'] ?? null,
                    'expires_at' => $line['expires_at'] ?? null,
                ];
            }

            if (($attributes['received_item_id'] ?? null) !== null) {
                Item::query()->active()->findOrFail($attributes['received_item_id']);
            }

            $attributes['bin_id'] = $line['bin_id'] ?? null;

            if ($attributes['bin_id'] !== null) {
                $this->assertBin($ti->warehouse_id, (int) $attributes['bin_id']);
            }

            foreach (['physical_quantity', 'accepted_quantity', 'damaged_quantity', 'rejected_quantity', 'missing_quantity'] as $field) {
                $value = $line[$field] ?? 0;

                if (! is_numeric($value) || (float) $value < 0) {
                    throw ValidationException::withMessages([
                        $key.'.'.$field => 'Quantities cannot be negative.',
                    ]);
                }

                $attributes[$field] = $value;
            }

            $attributes['discrepancy_note'] = $line['discrepancy_note'] ?? null;

            if (! empty($attributes['manufactured_at']) && ! empty($attributes['expires_at'])
                && $attributes['expires_at'] < $attributes['manufactured_at']) {
                throw ValidationException::withMessages([
                    $key.'.expires_at' => 'Expiry date cannot be before the manufacturing date.',
                ]);
            }

            $ti->items()->create($attributes);
        }
    }

    // ------------------------------------------------------------------
    // Lifecycle
    // ------------------------------------------------------------------

    public function submit(TransferIn $ti, User $user): TransferIn
    {
        $this->assertDraft($ti);

        if (! $ti->items()->exists()) {
            throw ValidationException::withMessages(['status' => 'Cannot submit a Transfer In without lines.']);
        }

        $ti->update([
            'status' => TransferInStatus::Submitted,
            'submitted_by' => $user->id,
            'submitted_at' => now(),
        ]);

        $this->logger->log('transfer_in', 'submit', "Submitted TI {$ti->ti_number} for verification.", $ti);

        return $ti->fresh('items');
    }

    public function cancel(TransferIn $ti, User $user): TransferIn
    {
        if (! in_array($ti->status, [TransferInStatus::Draft, TransferInStatus::Submitted], true)) {
            throw ValidationException::withMessages([
                'status' => "TI cannot be cancelled in status {$ti->status->label()}.",
            ]);
        }

        $ti->update([
            'status' => TransferInStatus::Cancelled,
            'cancelled_by' => $user->id,
            'cancelled_at' => now(),
        ]);

        $this->logger->log('transfer_in', 'cancel', "Cancelled TI {$ti->ti_number}.", $ti);

        return $ti->fresh();
    }

    /**
     * Verify a submitted TI: validate quantities and discrepancies,
     * resolve destination batches, write back cumulative quantities on
     * the linked transfer, and post accepted stock through the ledger.
     *
     * Everything runs in one transaction with the TI header and all
     * linked transfer item rows locked, so concurrent verifications
     * serialize and re-read fresh remaining quantities.
     *
     * @param  array{over_receive_reasons?: array<int, string>}  $data
     */
    public function verify(
        TransferIn $ti,
        User $user,
        array $data = [],
        bool $canOverride = false,
        bool $canOverReceive = false,
        bool $canReceiveExpired = false,
    ): TransferIn {
        return DB::transaction(function () use ($ti, $user, $data, $canOverride, $canOverReceive, $canReceiveExpired): TransferIn {
            /** @var TransferIn $ti */
            $ti = TransferIn::query()->lockForUpdate()->findOrFail($ti->id);

            if ($ti->status !== TransferInStatus::Submitted) {
                throw ValidationException::withMessages([
                    'status' => "TI can only be verified from submitted status (current: {$ti->status->label()}).",
                ]);
            }

            $ti->load('items');

            if ($ti->items->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Cannot verify a TI without lines.']);
            }

            // Lock the linked transfer and its item rows so remaining
            // in-transit quantities are computed from committed state.
            $transfer = null;
            $wtis = collect();

            if ($ti->warehouse_transfer_id !== null) {
                $transfer = WarehouseTransfer::query()->lockForUpdate()->findOrFail($ti->warehouse_transfer_id);

                if (! in_array($transfer->status, [
                    TransferStatus::InTransit,
                    TransferStatus::PartiallyReceived,
                    TransferStatus::Received,
                ], true)) {
                    throw ValidationException::withMessages([
                        'status' => "Linked transfer {$transfer->transfer_number} can no longer receive stock ({$transfer->status->label()}).",
                    ]);
                }

                $wtiIds = $ti->items->pluck('warehouse_transfer_item_id')->filter()->all();
                $wtis = WarehouseTransferItem::query()
                    ->whereIn('id', $wtiIds)
                    ->with('batch')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');
            }

            $movementLines = [];
            $overReceiveEvents = [];
            $overrideEvents = [];
            $expiryEvents = [];
            $postedAt = now();

            foreach ($ti->items as $line) {
                $this->validateLine($line);

                $wti = $line->warehouse_transfer_item_id !== null
                    ? $wtis->get((int) $line->warehouse_transfer_item_id)
                    : null;

                if ($line->warehouse_transfer_item_id !== null) {
                    if ($wti === null || (int) $wti->warehouse_transfer_id !== (int) $ti->warehouse_transfer_id) {
                        throw ValidationException::withMessages([
                            'items' => "TI line {$line->id} references a transfer item outside this transfer.",
                        ]);
                    }
                }

                $accepted = (float) $line->accepted_quantity;
                $damaged = (float) $line->damaged_quantity;
                $rejected = (float) $line->rejected_quantity;
                $missing = (float) $line->missing_quantity;
                $physical = (float) $line->physical_quantity;

                // --- Over-receipt: physically counted more than remains --
                $overReceived = false;

                if ($wti !== null) {
                    $remaining = $wti->inTransitQuantity();

                    if ($physical > $remaining + self::EPSILON) {
                        $overReceived = true;

                        if ($missing > self::EPSILON) {
                            throw ValidationException::withMessages([
                                'items' => "Missing quantity cannot be recorded on an over-received line for item {$line->item->sku}.",
                            ]);
                        }
                    } elseif ($missing > max(0.0, $remaining - $physical) + self::EPSILON) {
                        throw ValidationException::withMessages([
                            'items' => "Missing quantity for item {$line->item->sku} exceeds the quantity that did not arrive.",
                        ]);
                    }
                }

                if ($overReceived) {
                    $reason = $data['over_receive_reasons'][$line->id] ?? null;

                    if (! $canOverReceive) {
                        throw ValidationException::withMessages([
                            'items' => "Over-receipt on item {$line->item->sku} requires the transfer_in.over_receive permission.",
                        ]);
                    }

                    if ($reason === null || trim((string) $reason) === '') {
                        throw ValidationException::withMessages([
                            'items' => "A reason is required for the over-receipt on item {$line->item->sku}.",
                        ]);
                    }

                    $line->over_received = true;
                    $line->over_receive_reason = trim((string) $reason);
                    $overReceiveEvents[] = [
                        'line_id' => $line->id,
                        'item_id' => $line->item_id,
                        'physical' => $physical,
                        'reason' => $line->over_receive_reason,
                    ];
                }

                // --- Discrepancy note for damaged / rejected / missing ---
                if (($damaged > self::EPSILON || $rejected > self::EPSILON || $missing > self::EPSILON)
                    && ($line->discrepancy_note === null || trim($line->discrepancy_note) === '')) {
                    throw ValidationException::withMessages([
                        'items' => "A discrepancy note is required for item {$line->item->sku} (damaged/rejected/missing quantities recorded).",
                    ]);
                }

                // --- Batch resolution (accepted stock only) ---
                $batch = null;

                if ($accepted > self::EPSILON) {
                    $batch = $this->resolveBatch($ti, $line, $wti, $accepted);
                }

                // --- Override-gated discrepancies ---
                $incorrectItem = $line->received_item_id !== null
                    && (int) $line->received_item_id !== (int) $line->item_id;

                if ($incorrectItem && ($accepted + $damaged + $rejected) > self::EPSILON) {
                    $this->assertOverride($canOverride, $line, 'incorrect item', $overrideEvents);
                }

                $effectiveExpiry = $batch?->expires_at ?? $line->expires_at;
                $isExpired = $effectiveExpiry !== null && $effectiveExpiry->lt(now()->startOfDay());

                if ($isExpired && $accepted > self::EPSILON) {
                    $this->assertExpiryAuthorization($canReceiveExpired, $line, $expiryEvents);
                }

                if ($wti?->batch !== null && $line->batch_number !== null && $line->batch_number !== ''
                    && $line->batch_number !== $wti->batch->batch_number
                    && $accepted > self::EPSILON) {
                    $this->assertOverride($canOverride, $line, 'batch mismatch', $overrideEvents);
                }

                // --- Bin must belong to the destination branch & be active ---
                if ($line->bin_id !== null) {
                    $this->assertBin((int) $ti->warehouse_id, (int) $line->bin_id);
                }

                // --- Unit must convert into the stocked item's base unit ---
                if ($accepted > self::EPSILON) {
                    $stockedItem = Item::query()->findOrFail($line->stockedItemId());
                    $this->units->toBase($stockedItem, $line->unit_id !== null ? (int) $line->unit_id : null, '1');
                }

                // --- Ledger line for accepted quantity ---
                if ($accepted > self::EPSILON) {
                    // Expired stock goes to qc_hold, normal stock to on_hand.
                    $bucket = $isExpired ? StockLedgerService::BUCKET_QC_HOLD : StockLedgerService::BUCKET_ON_HAND;

                    $movementLines[] = [
                        'item_id' => $line->stockedItemId(),
                        'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                        'quantity' => $accepted,
                        'bucket' => $bucket,
                        'direction' => 'in',
                        'warehouse_bin_id' => $line->bin_id !== null ? (int) $line->bin_id : null,
                        'inventory_batch_id' => $batch?->id,
                    ];
                }

                // --- Write back cumulative quantities on the transfer ---
                if ($wti !== null) {
                    $wti->received_quantity = (float) $wti->received_quantity + $accepted;
                    $wti->damaged_quantity = (float) $wti->damaged_quantity + $damaged;
                    $wti->rejected_quantity = (float) $wti->rejected_quantity + $rejected;
                    $wti->shortage_quantity = (float) $wti->shortage_quantity + $missing;
                    $wti->save();
                }

                $line->ledger_posted_at = $postedAt;
                $line->save();
            }

            // --- Refresh transfer status from committed item state ---
            if ($transfer !== null) {
                $transfer->load('items');
                $allReceived = $transfer->items->every(
                    fn (WarehouseTransferItem $i) => $i->inTransitQuantity() <= self::EPSILON
                );

                $transfer->status = $allReceived ? TransferStatus::Received : TransferStatus::PartiallyReceived;
                $transfer->received_by = $user->id;
                $transfer->save();
            }

            // --- Post accepted stock (single movement per TI) ---
            if ($movementLines !== []) {
                $this->ledger->record(
                    $ti->isManual() ? StockMovementType::ManualReceipt : StockMovementType::TransferIn,
                    (int) $ti->warehouse_id,
                    $movementLines,
                    $ti,
                    "TI {$ti->ti_number} verified.",
                    $user->id,
                );
            }

            $ti->update([
                'status' => TransferInStatus::Verified,
                'verified_by' => $user->id,
                'verified_at' => now(),
            ]);

            $properties = array_filter([
                'over_receipts' => $overReceiveEvents !== [] ? $overReceiveEvents : null,
                'overrides' => $overrideEvents !== [] ? $overrideEvents : null,
            ]);

            $this->logger->log(
                'transfer_in',
                'verify',
                "Verified TI {$ti->ti_number}.",
                $ti,
                $properties === [] ? null : $properties,
            );

            // Log expired batch receipts separately for audit trail.
            if ($expiryEvents !== []) {
                $this->logger->log(
                    'transfer_in',
                    'verify_expired',
                    "Verified TI {$ti->ti_number} with expired batch(es): ".$ti->items->whereIn('id', collect($expiryEvents)->pluck('line_id'))->map(fn ($line) => $line->item->sku)->implode(', ').'.',
                    $ti,
                    [
                        'expired_lines' => $expiryEvents,
                    ]
                );
            }

            return $ti->fresh('items');
        });
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Hard quantity/integrity validation for one TI line.
     */
    private function validateLine(TransferInItem $line): void
    {
        foreach (['physical_quantity', 'accepted_quantity', 'damaged_quantity', 'rejected_quantity', 'missing_quantity'] as $field) {
            if ((float) $line->{$field} < -self::EPSILON) {
                throw ValidationException::withMessages([
                    'items' => "Negative quantity is not allowed on TI line {$line->id}.",
                ]);
            }
        }

        $accepted = (float) $line->accepted_quantity;
        $damaged = (float) $line->damaged_quantity;
        $rejected = (float) $line->rejected_quantity;
        $physical = (float) $line->physical_quantity;

        if ($accepted + $damaged + $rejected > $physical + self::EPSILON) {
            throw ValidationException::withMessages([
                'items' => "Accepted + damaged + rejected cannot exceed the physically counted quantity on TI line {$line->id}.",
            ]);
        }
    }

    /**
     * Resolve (or create) the destination-branch batch for accepted
     * stock. Batches are unique per (item, warehouse, batch_number) —
     * the source warehouse's batch row is never attached directly.
     */
    private function resolveBatch(TransferIn $ti, TransferInItem $line, ?WarehouseTransferItem $wti, float $accepted): ?InventoryBatch
    {
        $batchNumber = $line->batch_number !== null ? trim($line->batch_number) : '';

        if ($batchNumber === '') {
            return null;
        }

        $stockedItemId = $line->stockedItemId();
        $sourceBatch = $wti?->batch;

        $manufacturedAt = $line->manufactured_at?->toDateString()
            ?? $sourceBatch?->manufactured_at?->toDateString();
        $expiresAt = $line->expires_at?->toDateString()
            ?? $sourceBatch?->expires_at?->toDateString();

        $batch = InventoryBatch::query()
            ->where('item_id', $stockedItemId)
            ->where('warehouse_id', $ti->warehouse_id)
            ->where('batch_number', $batchNumber)
            ->first();

        if ($batch !== null) {
            $batch = InventoryBatch::query()
                ->whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();
        } else {
            try {
                $batch = InventoryBatch::create([
                    'batch_number' => $batchNumber,
                    'item_id' => $stockedItemId,
                    'supplier_id' => null,
                    'goods_receipt_item_id' => null,
                    'transfer_in_item_id' => $line->id,
                    'warehouse_id' => $ti->warehouse_id,
                    'manufactured_at' => $manufacturedAt,
                    'expires_at' => $expiresAt,
                    'received_quantity' => 0,
                    'status' => 'active',
                ]);
            } catch (QueryException $e) {
                // A concurrent verification created the same branch batch
                // first — the unique index rejected our insert. Re-read.
                if ($e->getCode() !== '23000') {
                    throw $e;
                }

                $batch = InventoryBatch::query()
                    ->where('item_id', $stockedItemId)
                    ->where('warehouse_id', $ti->warehouse_id)
                    ->where('batch_number', $batchNumber)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
        }

        // Fill in dates the existing batch is missing (first-known wins) and
        // reject conflicting non-null dates. Audit-log successful fills.
        $fills = [];
        $dirty = false;
        $incomingDates = [
            'manufactured_at' => $manufacturedAt,
            'expires_at' => $expiresAt,
        ];

        foreach (['manufactured_at' => 'manufacture date', 'expires_at' => 'expiry date'] as $field => $label) {
            $incoming = $incomingDates[$field];

            if ($incoming === null) {
                continue;
            }

            $existing = $batch->{$field}?->toDateString();

            if ($existing === null) {
                $fills[$label] = ['from' => null, 'to' => $incoming];
                $batch->{$field} = $incoming;
                $dirty = true;

                continue;
            }

            if ($existing !== $incoming) {
                throw ValidationException::withMessages([
                    'items' => "Batch {$batch->batch_number} already records {$label} {$existing}; this TI supplies {$incoming}. Correct the batch dates or use a different batch number.",
                ]);
            }
        }

        if (! $dirty) {
            $batch->increment('received_quantity', $accepted);

            return $batch->fresh();
        }

        $batch->save();

        $this->logger->log('inventory_batch', 'dates_filled',
            "Filled batch {$batch->batch_number} dates from TI {$ti->ti_number}: ".collect($fills)->map(fn (array $f, string $label) => "{$label} {$f['from']} → {$f['to']}")->implode(', ').'.',
            $batch,
            [
                'ti_id' => $ti->id,
                'ti_number' => $ti->ti_number,
                'item_id' => $stockedItemId,
                'warehouse_id' => $ti->warehouse_id,
                'fields' => $fills,
            ]
        );

        $batch->increment('received_quantity', $accepted);

        return $batch->fresh();
    }

    /**
     * @param  array<int, array<string, mixed>>  $overrideEvents
     */
    private function assertOverride(bool $canOverride, TransferInItem $line, string $kind, array &$overrideEvents): void
    {
        if (! $canOverride) {
            throw ValidationException::withMessages([
                'items' => "{$kind} on item {$line->item->sku} requires the transfer_in.verify_override permission.",
            ]);
        }

        if ($line->discrepancy_note === null || trim($line->discrepancy_note) === '') {
            throw ValidationException::withMessages([
                'items' => "A discrepancy note (reason) is required for the {$kind} on item {$line->item->sku}.",
            ]);
        }

        $overrideEvents[] = [
            'line_id' => $line->id,
            'item_id' => $line->item_id,
            'kind' => $kind,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $expiryEvents
     */
    private function assertExpiryAuthorization(bool $canReceiveExpired, TransferInItem $line, array &$expiryEvents): void
    {
        if (! $canReceiveExpired) {
            throw ValidationException::withMessages([
                'items' => "Expired batch on item {$line->item->sku} requires the transfer_in.receive_expired permission.",
            ]);
        }

        if ($line->expiry_exception_reason === null || trim($line->expiry_exception_reason) === '') {
            throw ValidationException::withMessages([
                'items' => "An expiry exception reason is required for the expired batch on item {$line->item->sku}.",
            ]);
        }

        $expiryEvents[] = [
            'line_id' => $line->id,
            'item_id' => $line->item_id,
            'reason' => $line->expiry_exception_reason,
        ];
    }

    private function assertBin(int $warehouseId, int $binId): void
    {
        $bin = WarehouseBin::query()->find($binId);

        if ($bin === null || (int) $bin->warehouse_id !== $warehouseId || ! $bin->is_active) {
            throw ValidationException::withMessages([
                'bin_id' => 'The selected bin does not belong to this branch or is inactive.',
            ]);
        }
    }

    private function assertDraft(TransferIn $ti): void
    {
        if (! $ti->isEditable()) {
            throw ValidationException::withMessages([
                'status' => "TI can only be modified while draft (current: {$ti->status->label()}).",
            ]);
        }
    }

    public function nextTiNumber(): string
    {
        $latest = TransferIn::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'TI-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }
}
