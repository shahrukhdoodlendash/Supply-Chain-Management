<?php

namespace App\Services;

use App\Enums\AllocationLineStatus;
use App\Enums\AllocationStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\ChangeRequestType;
use App\Enums\DemandStatus;
use App\Enums\StockMovementType;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\BranchDemandAllocationLine;
use App\Models\BranchDemandChangeRequest;
use App\Models\BranchDemandItem;
use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Demand amendment & cancellation requests (Stage 5b-iii).
 *
 * Submitted demands stay immutable — every change flows through a
 * BranchDemandChangeRequest with immutable original/proposed JSON
 * snapshots. Approval reconciles allocations and posts
 * ReservationRelease movements through StockLedgerService; nothing
 * here touches stock_balances directly.
 *
 * Canonical lock order: demand → demand items → allocations →
 * stock balances → change request (documented extension — the CR row
 * is always locked last because every path already holds the demand
 * lock, which serializes all operations on that demand).
 */
class DemandChangeService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly UnitConversionService $units,
        private readonly StockLedgerService $ledger,
        private readonly DocumentNumberService $numbers,
    ) {}

    // ------------------------------------------------------------------
    // Request creation
    // ------------------------------------------------------------------

    /**
     * Request an amendment to a submitted demand.
     *
     * @param  list<array<string, mixed>>  $proposedLines  full proposed line set;
     *                                                     lines carrying `id` update that demand item, lines without
     *                                                     `id` are additions, missing ids are removals.
     */
    public function requestAmendment(User $user, BranchDemand $demand, array $proposedLines, string $reason, array $proposedHeader = []): BranchDemandChangeRequest
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for the amendment request.']);
        }

        if ($proposedLines === []) {
            throw ValidationException::withMessages(['lines' => 'An amendment must keep at least one demand line.']);
        }

        return DB::transaction(function () use ($user, $demand, $proposedLines, $reason, $proposedHeader): BranchDemandChangeRequest {
            $locked = $this->lockDemand($demand);
            $this->assertSubmittableDemand($locked);
            $this->assertNoPendingRequest($locked);

            $validated = $this->validateProposedLines($locked, $proposedLines);
            $original = $this->snapshot($locked);
            $proposed = $this->proposedSnapshot($locked, $validated, $proposedHeader);

            $request = BranchDemandChangeRequest::create([
                'change_number' => $this->numbers->next('change_request', 'CR'),
                'branch_demand_id' => $locked->id,
                'type' => ChangeRequestType::Amendment,
                'status' => ChangeRequestStatus::Pending,
                'original_payload' => $original,
                'proposed_payload' => $proposed,
                'reason' => $reason,
                'requested_by' => $user->id,
            ]);

            $this->logger->log(
                'demand_changes',
                'request_amendment',
                "Amendment {$request->change_number} requested for demand {$locked->demand_number}.",
                $request,
                ['branch_demand_id' => $locked->id, 'reason' => $reason]
            );

            return $request;
        });
    }

    /**
     * Request cancellation of a submitted demand.
     */
    public function requestCancellation(User $user, BranchDemand $demand, string $reason): BranchDemandChangeRequest
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for the cancellation request.']);
        }

        return DB::transaction(function () use ($user, $demand, $reason): BranchDemandChangeRequest {
            $locked = $this->lockDemand($demand);
            $this->assertSubmittableDemand($locked);
            $this->assertNoPendingRequest($locked);

            $request = BranchDemandChangeRequest::create([
                'change_number' => $this->numbers->next('change_request', 'CR'),
                'branch_demand_id' => $locked->id,
                'type' => ChangeRequestType::Cancellation,
                'status' => ChangeRequestStatus::Pending,
                'original_payload' => $this->snapshot($locked),
                'proposed_payload' => null,
                'reason' => $reason,
                'requested_by' => $user->id,
            ]);

            $this->logger->log(
                'demand_changes',
                'request_cancellation',
                "Cancellation {$request->change_number} requested for demand {$locked->demand_number}.",
                $request,
                ['branch_demand_id' => $locked->id, 'reason' => $reason]
            );

            return $request;
        });
    }

    // ------------------------------------------------------------------
    // Review
    // ------------------------------------------------------------------

    /**
     * Approve a pending change request. Dispatches to the amendment or
     * cancellation workflow; everything runs in one transaction.
     */
    public function approve(BranchDemandChangeRequest $request, User $user, ?string $notes = null): BranchDemandChangeRequest
    {
        return DB::transaction(function () use ($request, $user, $notes): BranchDemandChangeRequest {
            // Canonical order: demand → items → allocations → balances → CR.
            $demand = $this->lockDemand($request->demand);
            $demand->setRelation('items', $demand->items()->orderBy('id')->lockForUpdate()->get());
            $allocations = BranchDemandAllocation::query()
                ->where('branch_demand_id', $demand->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $locked = BranchDemandChangeRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ChangeRequestStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => "Only pending change requests can be reviewed (current: {$locked->status->label()}).",
                ]);
            }

            if ($locked->type === ChangeRequestType::Amendment) {
                $this->applyAmendment($locked, $demand, $user);
            } else {
                $this->applyCancellation($locked, $demand, $allocations, $user);
            }

            $locked->update([
                'status' => ChangeRequestStatus::Approved,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            $this->logger->log(
                'demand_changes',
                'approve',
                "{$locked->type->label()} {$locked->change_number} approved for demand {$demand->demand_number}.",
                $locked,
                ['branch_demand_id' => $demand->id, 'review_notes' => $notes]
            );

            return $locked->fresh();
        });
    }

    /**
     * Reject a pending change request. No demand or stock changes.
     */
    public function reject(BranchDemandChangeRequest $request, User $user, ?string $notes = null): BranchDemandChangeRequest
    {
        return DB::transaction(function () use ($request, $user, $notes): BranchDemandChangeRequest {
            BranchDemand::query()->whereKey($request->branch_demand_id)->lockForUpdate()->firstOrFail();

            $locked = BranchDemandChangeRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ChangeRequestStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => "Only pending change requests can be reviewed (current: {$locked->status->label()}).",
                ]);
            }

            $locked->update([
                'status' => ChangeRequestStatus::Rejected,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            $this->logger->log(
                'demand_changes',
                'reject',
                "{$locked->type->label()} {$locked->change_number} rejected for demand {$locked->demand->demand_number}.",
                $locked,
                ['branch_demand_id' => $locked->branch_demand_id, 'review_notes' => $notes]
            );

            return $locked->fresh();
        });
    }

    // ------------------------------------------------------------------
    // Amendment application
    // ------------------------------------------------------------------

    private function applyAmendment(BranchDemandChangeRequest $request, BranchDemand $demand, User $user): void
    {
        $this->assertSubmittableDemand($demand);

        // The demand must not have drifted since the snapshot was taken.
        // MySQL JSON columns reorder object keys, so compare canonically.
        if ($this->canonical($this->snapshot($demand)) !== $this->canonical($request->original_payload)) {
            throw ValidationException::withMessages([
                'status' => 'The demand changed after this request was created — request a new amendment.',
            ]);
        }

        $proposed = $request->proposed_payload;
        $proposedLines = $this->validateProposedLines($demand, $proposed['lines'] ?? []);

        if ($proposedLines === []) {
            throw ValidationException::withMessages(['lines' => 'An amendment must keep at least one demand line.']);
        }

        $proposedById = collect($proposedLines)
            ->filter(fn ($l) => $l['id'] !== null)
            ->keyBy('id');

        // Reconcile each existing demand item against the proposal.
        foreach ($demand->items as $item) {
            $line = $proposedById->get($item->id);

            if ($line === null) {
                // Removed line: release everything, cancel allocations, delete.
                $this->releaseAllForItem($item, 'amendment', $request, $user);
                $item->delete();

                continue;
            }

            $identityChanged = (int) $line['item_id'] !== (int) $item->item_id
                || (int) $line['unit_id'] !== (int) $item->unit_id;

            if ($identityChanged) {
                // Item/unit changed: reservations never transfer — release
                // all, cancel allocations, then apply the new identity.
                $this->releaseAllForItem($item, 'amendment', $request, $user);
            } elseif ($this->toBaseQty($item->item, (int) $item->unit_id, (string) $item->requested_quantity)
                > $this->toBaseQty($item->item, (int) $line['unit_id'], (string) $line['requested_quantity'])) {
                // Quantity decreased (same item+unit): release the excess.
                $this->reconcileDecrease($item, (string) $line['requested_quantity'], $request, $user);
            }
            // Increases and metadata-only changes need no release.

            $item->update([
                'item_id' => (int) $line['item_id'],
                'unit_id' => (int) $line['unit_id'],
                'requested_quantity' => $line['requested_quantity'],
                'required_date' => $line['required_date'],
                'notes' => $line['notes'],
            ]);
        }

        // New lines (no matching id) are appended.
        foreach ($proposedLines as $line) {
            if ($line['id'] !== null) {
                continue;
            }

            $demand->items()->create([
                'item_id' => (int) $line['item_id'],
                'unit_id' => (int) $line['unit_id'],
                'requested_quantity' => $line['requested_quantity'],
                'required_date' => $line['required_date'],
                'notes' => $line['notes'],
            ]);
        }

        $demand->update([
            'period' => $proposed['header']['period'] ?? $demand->period,
            'notes' => $proposed['header']['notes'] ?? $demand->notes,
        ]);
    }

    /**
     * Release the excess reservation when a demand line's quantity
     * shrinks. Release is distributed proportionally across approved
     * allocations by their held (reserved) quantity; within each
     * allocation, lines are released from highest id downward so the
     * earliest-picked rows stay reserved.
     */
    private function reconcileDecrease(BranchDemandItem $item, string $newQuantity, BranchDemandChangeRequest $request, User $user): void
    {
        $held = (float) BranchDemandAllocation::query()
            ->where('branch_demand_item_id', $item->id)
            ->where('status', AllocationStatus::Approved)
            ->sum('reserved_quantity');

        $releaseDoc = $held - (float) $newQuantity;

        if ($releaseDoc <= 0.0001) {
            return;
        }

        $allocations = BranchDemandAllocation::query()
            ->where('branch_demand_item_id', $item->id)
            ->where('status', AllocationStatus::Approved)
            ->where('reserved_quantity', '>', 0)
            ->orderBy('id')
            ->get();

        // Proportional shares; the last allocation absorbs rounding.
        $shares = [];
        $assigned = 0.0;
        $lastIndex = $allocations->count() - 1;

        foreach ($allocations as $i => $allocation) {
            $share = $i === $lastIndex
                ? $releaseDoc - $assigned
                : round($releaseDoc * ((float) $allocation->reserved_quantity / $held), 4);
            $assigned += $share;
            $shares[$allocation->id] = $share;
        }

        foreach ($allocations as $allocation) {
            $this->releaseFromAllocation($allocation, (string) $shares[$allocation->id], $request, $user);
        }
    }

    /**
     * Release every outstanding reservation on a demand item's
     * allocations and move all non-terminal allocations to cancelled.
     */
    private function releaseAllForItem(BranchDemandItem $item, string $cause, BranchDemandChangeRequest $request, User $user): void
    {
        $allocations = BranchDemandAllocation::query()
            ->where('branch_demand_item_id', $item->id)
            ->whereNotIn('status', [AllocationStatus::Rejected->value, AllocationStatus::Cancelled->value])
            ->orderBy('id')
            ->get();

        foreach ($allocations as $allocation) {
            if ($allocation->status === AllocationStatus::Approved && (float) $allocation->reserved_quantity > 0) {
                $this->releaseFromAllocation($allocation, (string) $allocation->reserved_quantity, $request, $user);
            }

            $allocation->lines()->where('status', AllocationLineStatus::Active->value)
                ->update(['status' => AllocationLineStatus::Cancelled->value]);

            $allocation->update(['status' => AllocationStatus::Cancelled]);
        }
    }

    /**
     * Release $releaseDoc (allocation/document units) from an approved
     * allocation: converts to base units once, then drains allocation
     * lines from the highest id downward, posting a
     * ReservationRelease movement per touched line.
     */
    private function releaseFromAllocation(BranchDemandAllocation $allocation, string $releaseDoc, BranchDemandChangeRequest $request, User $user): void
    {
        if (bccomp($releaseDoc, '0', 4) <= 0) {
            return;
        }

        $item = $allocation->demandItem?->item;

        if ($item === null) {
            throw ValidationException::withMessages(['status' => "Cannot release allocation {$allocation->allocation_number}: item missing."]);
        }

        $releaseBase = $this->units->toBase($item, (int) $allocation->unit_id, $releaseDoc)['base_quantity'];

        // lines() carries a default orderBy('id'); reorder for LIFO release.
        $lines = $allocation->lines()
            ->where('reserved_quantity', '>', 0)
            ->reorder()
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        $remaining = $releaseBase;

        foreach ($lines as $line) {
            if (bccomp($remaining, '0', 4) <= 0) {
                break;
            }

            $lineReserved = (string) $line->reserved_quantity;
            $take = bccomp($lineReserved, $remaining, 4) >= 0 ? $remaining : $lineReserved;

            if (bccomp($take, '0', 4) <= 0) {
                continue;
            }

            $this->postRelease($allocation, $line, $take, $request, $user);
            $remaining = bcsub($remaining, $take, 4);
        }

        if (bccomp($remaining, '0', 4) > 0) {
            throw ValidationException::withMessages([
                'status' => "Release quantity exceeds reserved stock on allocation {$allocation->allocation_number}.",
            ]);
        }

        $newReserved = bcsub((string) $allocation->reserved_quantity, $releaseDoc, 4);

        $allocation->update([
            'reserved_quantity' => $newReserved,
            'released_quantity' => bcadd((string) $allocation->released_quantity, $releaseDoc, 4),
            'status' => bccomp($newReserved, '0', 4) <= 0 ? AllocationStatus::Cancelled : $allocation->status,
        ]);
    }

    /**
     * Post a ReservationRelease movement for part of an allocation
     * line's held reservation and update the line counters.
     */
    private function postRelease(BranchDemandAllocation $allocation, BranchDemandAllocationLine $line, string $baseQty, BranchDemandChangeRequest $request, User $user): void
    {
        $this->ledger->record(
            StockMovementType::ReservationRelease,
            $allocation->source_warehouse_id,
            [[
                'item_id' => $line->item_id,
                'quantity' => $baseQty,
                'unit_id' => (int) $line->unit_id,
                'bucket' => StockLedgerService::BUCKET_RESERVED,
                'direction' => 'out',
                'warehouse_bin_id' => $line->warehouse_bin_id,
                'inventory_batch_id' => $line->inventory_batch_id,
            ]],
            $line,
            "Reservation release for {$request->change_number} (demand {$allocation->demand?->demand_number}).",
            $user->id,
        );

        $newReserved = bcsub((string) $line->reserved_quantity, $baseQty, 4);

        $line->update([
            'reserved_quantity' => $newReserved,
            'released_quantity' => bcadd((string) $line->released_quantity, $baseQty, 4),
            'status' => bccomp($newReserved, '0', 4) <= 0
                ? AllocationLineStatus::Released
                : AllocationLineStatus::Active,
        ]);
    }

    // ------------------------------------------------------------------
    // Cancellation application
    // ------------------------------------------------------------------

    private function applyCancellation(BranchDemandChangeRequest $request, BranchDemand $demand, $allocations, User $user): void
    {
        if ($demand->status === DemandStatus::Cancelled) {
            throw ValidationException::withMessages(['status' => 'This demand is already cancelled.']);
        }

        $this->assertSubmittableDemand($demand);
        $this->assertNoDownstreamActivity($allocations);

        // Release every outstanding reservation, then cancel all
        // non-terminal allocations (approved, pending, draft).
        foreach ($demand->items as $item) {
            $this->releaseAllForItem($item, 'cancellation', $request, $user);
        }

        $demand->update(['status' => DemandStatus::Cancelled]);
    }

    /**
     * Downstream guard. Picking/dispatch tables do not exist yet —
     * the persisted counters on allocations are the integration point.
     * Future stages MUST populate picked_quantity/dispatched_quantity
     * and this guard will block cancellation automatically.
     *
     * @param  Collection<int, BranchDemandAllocation>  $allocations
     */
    private function assertNoDownstreamActivity($allocations): void
    {
        $blocked = $allocations->first(
            fn (BranchDemandAllocation $a) => (float) $a->picked_quantity > 0 || (float) $a->dispatched_quantity > 0
        );

        if ($blocked !== null) {
            throw ValidationException::withMessages([
                'status' => "Cancellation blocked: allocation {$blocked->allocation_number} has downstream picking/dispatch activity.",
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Snapshots & validation
    // ------------------------------------------------------------------

    /**
     * Canonical snapshot of a demand for drift detection and review UI.
     *
     * @return array{header: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private function snapshot(BranchDemand $demand): array
    {
        // Load full relations — column-constrained eager loads would
        // leave attributes like unit_id null for later conversions.
        $demand->loadMissing(['items.item', 'items.unit']);

        return [
            'header' => [
                'period' => $demand->period,
                'notes' => $demand->notes,
                'status' => $demand->status->value,
            ],
            'lines' => $demand->items->map(fn (BranchDemandItem $l) => [
                'id' => $l->id,
                'item_id' => $l->item_id,
                'unit_id' => $l->unit_id,
                'requested_quantity' => (string) $l->requested_quantity,
                'required_date' => $l->required_date?->toDateString(),
                'notes' => $l->notes,
                'item' => $l->item ? "{$l->item->sku} — {$l->item->name}" : null,
                'unit' => $l->unit?->abbreviation,
            ])->values()->all(),
        ];
    }

    /**
     * Build the proposed snapshot from validated lines.
     *
     * @param  array{header?: array<string, mixed>}  $headerOverride
     * @return array{header: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private function proposedSnapshot(BranchDemand $demand, array $lines, array $headerOverride): array
    {
        $demand->loadMissing(['items.item', 'items.unit']);
        $existing = $demand->items->keyBy('id');

        $snapshotLines = [];

        foreach ($lines as $line) {
            $item = Item::query()->find($line['item_id']);
            $unit = Unit::query()->find($line['unit_id']);
            $existingItem = $line['id'] !== null ? $existing->get($line['id']) : null;

            $snapshotLines[] = [
                'id' => $line['id'],
                'item_id' => (int) $line['item_id'],
                'unit_id' => (int) $line['unit_id'],
                'requested_quantity' => (string) $line['requested_quantity'],
                'required_date' => $line['required_date'],
                'notes' => $line['notes'],
                'item' => $item ? "{$item->sku} — {$item->name}" : null,
                'unit' => $unit?->abbreviation,
                'was' => $existingItem ? [
                    'item_id' => $existingItem->item_id,
                    'unit_id' => $existingItem->unit_id,
                    'requested_quantity' => (string) $existingItem->requested_quantity,
                    'required_date' => $existingItem->required_date?->toDateString(),
                    'notes' => $existingItem->notes,
                ] : null,
            ];
        }

        return [
            'header' => [
                'period' => $headerOverride['period'] ?? $demand->period,
                'notes' => $headerOverride['notes'] ?? $demand->notes,
                'status' => $demand->status->value,
            ],
            'lines' => $snapshotLines,
        ];
    }

    /**
     * Validate proposed demand lines server-side. Lines with `id` must
     * reference an existing item of THIS demand; lines without `id`
     * are additions. Same rules as demand creation: active item,
     * compatible unit, positive quantity, valid date.
     *
     * @return list<array<string, mixed>>
     */
    private function validateProposedLines(BranchDemand $demand, array $lines): array
    {
        $validIds = $demand->items->pluck('id')->all();
        $validated = [];

        foreach ($lines as $index => $line) {
            $key = 'lines.'.$index;
            $lineId = isset($line['id']) && $line['id'] !== null && $line['id'] !== '' ? (int) $line['id'] : null;

            if ($lineId !== null && ! in_array($lineId, $validIds, true)) {
                throw ValidationException::withMessages([$key.'.id' => 'The referenced demand line does not belong to this demand.']);
            }

            if (empty($line['item_id'])) {
                throw ValidationException::withMessages([$key.'.item_id' => 'A demand line requires an item.']);
            }

            $item = Item::query()->active()->find($line['item_id']);

            if ($item === null) {
                throw ValidationException::withMessages([$key.'.item_id' => 'The selected item is invalid or inactive.']);
            }

            $quantity = $line['requested_quantity'] ?? $line['quantity'] ?? null;

            if (! is_numeric($quantity) || (float) $quantity <= 0) {
                throw ValidationException::withMessages([$key.'.requested_quantity' => 'Requested quantity must be greater than zero.']);
            }

            $unitId = $line['unit_id'] ?? null;
            $unitId = $unitId !== null && $unitId !== '' ? (int) $unitId : (int) $item->unit_id;

            if (! Unit::query()->active()->whereKey($unitId)->exists()) {
                throw ValidationException::withMessages([$key.'.unit_id' => 'The selected unit is invalid or inactive.']);
            }

            try {
                $this->units->toBase($item, $unitId, '1');
            } catch (ValidationException $e) {
                throw ValidationException::withMessages([
                    $key.'.unit_id' => $e->errors()['unit_id'][0] ?? 'The unit is not compatible with the item.',
                ]);
            }

            if (! empty($line['required_date']) && ! strtotime((string) $line['required_date'])) {
                throw ValidationException::withMessages([$key.'.required_date' => 'The required date is invalid.']);
            }

            $validated[] = [
                'id' => $lineId,
                'item_id' => (int) $item->id,
                'unit_id' => $unitId,
                'requested_quantity' => (string) $quantity,
                'required_date' => $line['required_date'] ?? null,
                'notes' => $line['notes'] ?? null,
            ];
        }

        return $validated;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function lockDemand(BranchDemand $demand): BranchDemand
    {
        return BranchDemand::query()->whereKey($demand->id)->lockForUpdate()->firstOrFail();
    }

    private function assertSubmittableDemand(BranchDemand $demand): void
    {
        if ($demand->status !== DemandStatus::Submitted) {
            throw ValidationException::withMessages([
                'status' => "Change requests require a submitted demand (current: {$demand->status->label()}).",
            ]);
        }
    }

    private function assertNoPendingRequest(BranchDemand $demand): void
    {
        $exists = BranchDemandChangeRequest::query()
            ->where('branch_demand_id', $demand->id)
            ->where('status', ChangeRequestStatus::Pending)
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'status' => 'A pending change request already exists for this demand.',
            ]);
        }
    }

    /**
     * Recursively sort array keys so JSON-round-tripped payloads
     * (MySQL reorders object keys) compare equal to fresh snapshots.
     */
    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn ($v) => $this->canonical($v), $value);
        }

        ksort($value);

        return array_map(fn ($v) => $this->canonical($v), $value);
    }

    private function toBaseQty(Item $item, int $unitId, string $quantity): string
    {
        return $this->units->toBase($item, $unitId, $quantity)['base_quantity'];
    }
}
