<?php

namespace App\Services;

use App\Enums\AllocationLineStatus;
use App\Enums\AllocationStatus;
use App\Enums\DemandStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\BranchDemandAllocationLine;
use App\Models\BranchDemandItem;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Branch demand allocation core (Stage 5b-i).
 *
 * An allocation header binds one demand line to one source warehouse
 * (one revision). Its lines preserve the exact stock-balance-row
 * breakdown — bin, batch and quantity — that a later stage will
 * reserve against. Quantities on the header stay in the demand line's
 * transaction unit; line quantities are stock (base) units.
 *
 * Stage 5b-i performs ZERO stock mutations: no reservations, no ledger
 * writes. Approval and Reservation posting arrive in 5b-ii.
 *
 * Canonical lock order used here: demand → demand items → allocations
 * → stock balances (always ORDER BY id within each level).
 */
class AllocationService
{
    /**
     * Statuses that still count against a demand line's requested
     * quantity and block a duplicate allocation for the same
     * (demand item, source warehouse) pair.
     *
     * @var list<AllocationStatus>
     */
    private const ACTIVE_STATUSES = [
        AllocationStatus::Draft,
        AllocationStatus::PendingApproval,
        AllocationStatus::Approved,
        AllocationStatus::PartiallyFulfilled,
        AllocationStatus::Fulfilled,
    ];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly UnitConversionService $units,
        private readonly StockLedgerService $ledger,
        private readonly DocumentNumberService $numbers,
    ) {}

    /**
     * Create draft allocations for a submitted demand.
     *
     * Each entry: ['branch_demand_item_id' => int, 'source_warehouse_id' => int,
     *              'allocated_quantity' => numeric, 'notes' => ?string]
     * One entry produces one allocation header plus its balance-row lines.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return Collection<int, BranchDemandAllocation>
     */
    public function createDrafts(User $user, BranchDemand $demand, array $entries): Collection
    {
        return DB::transaction(function () use ($user, $demand, $entries): Collection {
            // 1-2. Lock demand then its items (canonical order).
            $locked = $this->lockDemandWithItems($demand);

            $this->assertSubmitted($locked);

            if ($entries === []) {
                throw ValidationException::withMessages(['allocations' => 'At least one allocation entry is required.']);
            }

            $allocations = new Collection;

            foreach ($entries as $index => $entry) {
                $allocations->push($this->createOne($user, $locked, $entry, "allocations.{$index}"));
            }

            $this->logger->log(
                'allocations',
                'create',
                "Created {$allocations->count()} draft allocation(s) for demand {$locked->demand_number}.",
                $locked,
                ['allocation_ids' => $allocations->pluck('id')->all()]
            );

            return $allocations->load('lines');
        });
    }

    /**
     * Edit a draft allocation: quantity (re-splits balance rows) and
     * notes. Demand line and source warehouse are fixed for the
     * revision — changing either means a new allocation.
     */
    public function updateDraft(BranchDemandAllocation $allocation, string|int|float $quantity, ?string $notes): BranchDemandAllocation
    {
        $this->assertDraft($allocation);

        return DB::transaction(function () use ($allocation, $quantity, $notes): BranchDemandAllocation {
            // Lock order: demand → items → allocation.
            $demand = $this->lockDemandWithItems($allocation->demand);
            $this->assertSubmitted($demand);

            $lockedAllocation = BranchDemandAllocation::query()
                ->whereKey($allocation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertDraft($lockedAllocation);

            $demandItem = $demand->items->firstWhere('id', $lockedAllocation->branch_demand_item_id);

            if ($demandItem === null) {
                throw ValidationException::withMessages(['status' => 'The demand line no longer exists on this demand.']);
            }

            $baseNeeded = $this->toBase($demandItem->item, (int) $demandItem->unit_id, $quantity);
            $this->assertWithinRequested($demandItem, $lockedAllocation, (string) $quantity);

            $warehouse = $this->eligibleSourceWarehouse($lockedAllocation->source_warehouse_id);
            $lines = $this->splitAcrossBalances($demandItem->item, $warehouse, $baseNeeded);

            $lockedAllocation->lines()->delete();
            $lockedAllocation->update([
                'allocated_quantity' => $quantity,
                'notes' => $notes,
            ]);
            $this->syncLines($lockedAllocation, $lines);

            $this->logger->log(
                'allocations',
                'update',
                "Updated draft allocation {$lockedAllocation->allocation_number}.",
                $lockedAllocation
            );

            return $lockedAllocation->fresh('lines');
        });
    }

    /**
     * Submit a draft allocation for approval (5b-ii). Stamps the
     * submitting actor; approval itself is a later stage.
     */
    public function submit(BranchDemandAllocation $allocation, User $user): BranchDemandAllocation
    {
        return DB::transaction(function () use ($allocation, $user): BranchDemandAllocation {
            $locked = BranchDemandAllocation::query()
                ->whereKey($allocation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertDraft($locked);

            if (! $locked->lines()->exists()) {
                throw ValidationException::withMessages(['status' => 'Cannot submit an allocation without stock lines.']);
            }

            $locked->update([
                'status' => AllocationStatus::PendingApproval,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
            ]);

            $this->logger->log(
                'allocations',
                'submit',
                "Submitted allocation {$locked->allocation_number} for approval.",
                $locked
            );

            return $locked->fresh('lines');
        });
    }

    /**
     * Delete a draft allocation (soft delete). Removes its line rows;
     * submitted/approved allocations are never deleted here.
     */
    public function deleteDraft(BranchDemandAllocation $allocation): void
    {
        $this->assertDraft($allocation);

        DB::transaction(function () use ($allocation): void {
            $locked = BranchDemandAllocation::query()
                ->whereKey($allocation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertDraft($locked);

            $number = $locked->allocation_number;
            $locked->lines()->delete();
            $locked->delete();

            $this->logger->log('allocations', 'delete', "Deleted draft allocation {$number}.", $locked);
        });
    }

    /**
     * Approve a pending allocation and reserve its exact stock rows.
     *
     * For every allocation line a `Reservation` movement is posted
     * through StockLedgerService (reserved bucket, direction in) with
     * the allocation line as the polymorphic reference. on_hand is
     * never touched; reserved_quantity rises by the line's base
     * quantity. If ANY line fails revalidation or posting, the whole
     * transaction rolls back — approvals are all-or-nothing.
     *
     * Canonical lock order: demand → demand items → allocation →
     * stock balances (ORDER BY id).
     */
    public function approve(BranchDemandAllocation $allocation, User $user): BranchDemandAllocation
    {
        return DB::transaction(function () use ($allocation, $user): BranchDemandAllocation {
            // 1-2. Lock demand and its items.
            $demand = BranchDemand::query()
                ->whereKey($allocation->branch_demand_id)
                ->lockForUpdate()
                ->firstOrFail();
            $demand->setRelation('items', $demand->items()->orderBy('id')->lockForUpdate()->get());

            // 3. Lock the allocation.
            $locked = BranchDemandAllocation::query()
                ->whereKey($allocation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== AllocationStatus::PendingApproval) {
                throw ValidationException::withMessages([
                    'status' => "Only pending allocations can be approved (current: {$locked->status->label()}).",
                ]);
            }

            $this->assertSubmitted($demand);

            $demandItem = $demand->items->firstWhere('id', $locked->branch_demand_item_id);

            if ($demandItem === null) {
                throw ValidationException::withMessages(['status' => 'The demand line no longer exists on this demand.']);
            }

            $item = Item::query()->active()->find($demandItem->item_id);

            if ($item === null) {
                throw ValidationException::withMessages(['status' => 'The demand line item is invalid or inactive.']);
            }

            $warehouse = $this->eligibleSourceWarehouse($locked->source_warehouse_id);

            $lines = $locked->lines()->orderBy('stock_balance_id')->orderBy('id')->get();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Cannot approve an allocation without stock lines.']);
            }

            // 4. Lock every referenced balance row, ordered by id.
            $balanceIds = $lines->pluck('stock_balance_id')->filter()->unique()->values()->all();
            $balances = StockBalance::query()
                ->whereIn('id', $balanceIds === [] ? [0] : $balanceIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // 5. Revalidate every line under lock — any failure aborts
            //    the entire approval before a single movement posts.
            foreach ($lines as $line) {
                $this->assertLineReservable($line, $balances, $item, $warehouse);
            }

            // 6. Post one Reservation movement per allocation line.
            //    Lines are already ordered by stock_balance_id, matching
            //    the canonical balance lock order.
            foreach ($lines as $line) {
                $this->ledger->record(
                    StockMovementType::Reservation,
                    $warehouse->id,
                    [[
                        'item_id' => $line->item_id,
                        'quantity' => (string) $line->base_quantity,
                        'unit_id' => (int) $line->unit_id,
                        'bucket' => StockLedgerService::BUCKET_RESERVED,
                        'direction' => 'in',
                        'warehouse_bin_id' => $line->warehouse_bin_id,
                        'inventory_batch_id' => $line->inventory_batch_id,
                    ]],
                    $line,
                    "Reservation for allocation {$locked->allocation_number}.",
                    $user->id,
                );

                $line->update(['reserved_quantity' => $line->base_quantity]);
            }

            // 7. Header: approval reserves the full allocated quantity,
            //    so reserved == allocated in the demand unit.
            $locked->update([
                'reserved_quantity' => $locked->allocated_quantity,
                'status' => AllocationStatus::Approved,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            $this->logger->log(
                'allocations',
                'approve',
                "Approved allocation {$locked->allocation_number} for demand {$demand->demand_number}; reserved stock at {$warehouse->name}.",
                $locked,
                [
                    'branch_demand_id' => $demand->id,
                    'source_warehouse_id' => $warehouse->id,
                    'reserved_quantity' => (string) $locked->allocated_quantity,
                ]
            );

            return $locked->fresh('lines');
        });
    }

    /**
     * Reject a pending allocation. No stock is touched; the reason is
     * mandatory and preserved on the record.
     */
    public function reject(BranchDemandAllocation $allocation, User $user, string $reason): BranchDemandAllocation
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required.']);
        }

        return DB::transaction(function () use ($allocation, $user, $reason): BranchDemandAllocation {
            // Canonical order: demand before allocation.
            BranchDemand::query()->whereKey($allocation->branch_demand_id)->lockForUpdate()->firstOrFail();

            $locked = BranchDemandAllocation::query()
                ->whereKey($allocation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== AllocationStatus::PendingApproval) {
                throw ValidationException::withMessages([
                    'status' => "Only pending allocations can be rejected (current: {$locked->status->label()}).",
                ]);
            }

            $locked->update([
                'status' => AllocationStatus::Rejected,
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->logger->log(
                'allocations',
                'reject',
                "Rejected allocation {$locked->allocation_number}: {$reason}",
                $locked,
                ['reason' => $reason]
            );

            return $locked->fresh();
        });
    }

    /**
     * Revalidate one allocation line against its locked balance row:
     * correct item/warehouse, eligible bin/batch, sufficient
     * availability. Throws ValidationException on any failure.
     *
     * @param  \Illuminate\Support\Collection<int, StockBalance>  $balances
     */
    private function assertLineReservable(BranchDemandAllocationLine $line, $balances, Item $item, Warehouse $warehouse): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['status' => $message]);

        if ($line->stock_balance_id === null) {
            $fail('An allocation line is missing its stock balance reference.');
        }

        /** @var StockBalance|null $balance */
        $balance = $balances->get($line->stock_balance_id);

        if ($balance === null
            || (int) $balance->item_id !== (int) $line->item_id
            || (int) $balance->warehouse_id !== (int) $warehouse->id) {
            $fail('A stock balance row is missing or no longer matches the allocation line.');
        }

        if ((int) $line->item_id !== (int) $item->id) {
            $fail('An allocation line references a different item than the demand line.');
        }

        if ($line->warehouse_bin_id !== null) {
            $bin = WarehouseBin::query()->find($line->warehouse_bin_id);

            if ($bin === null || ! $bin->is_active || (int) $bin->warehouse_id !== (int) $warehouse->id) {
                $fail('An allocation line references an inactive or foreign storage bin.');
            }
        }

        if ($line->inventory_batch_id !== null) {
            $batch = InventoryBatch::query()->find($line->inventory_batch_id);

            if ($batch === null
                || $batch->status !== 'active'
                || ($batch->expires_at !== null && $batch->expires_at->lt(now()->startOfDay()))) {
                $fail('An allocation line references an expired or inactive batch.');
            }
        }

        $needed = (string) $line->base_quantity;
        $available = number_format($balance->availableQuantity(), 4, '.', '');

        if (bccomp($available, $needed, 4) < 0) {
            $fail("Insufficient available stock for allocation line #{$line->id} (available: {$available}).");
        }
    }

    /**
     * Remaining (unallocated) quantity for a demand line in its own
     * transaction unit, across all non-terminal allocations.
     */
    public function remainingForItem(BranchDemandItem $item): float
    {
        $allocated = (float) BranchDemandAllocation::query()
            ->where('branch_demand_item_id', $item->id)
            ->whereIn('status', collect(self::ACTIVE_STATUSES)->map->value->all())
            ->sum('allocated_quantity');

        return (float) $item->requested_quantity - $allocated;
    }

    /**
     * Stock-balance rows eligible for allocation of an item at a
     * warehouse — the same eligibility rules the ledger applies
     * (active batch, unexpired, active bin, positive available).
     *
     * @return Collection<int, StockBalance>
     */
    public function eligibleBalances(int $itemId, int $warehouseId): Collection
    {
        return $this->ledger->allocatableBalances($itemId, $warehouseId, null, null, true);
    }

    /**
     * Active, non-branch source warehouses the user may allocate
     * from. Ordered by name for the allocation form.
     *
     * @param  list<int>|null  $accessibleIds
     * @return Collection<int, Warehouse>
     */
    public function sourceWarehouseOptions(?array $accessibleIds): Collection
    {
        return Warehouse::query()
            ->where('is_active', true)
            ->where('type', '!=', WarehouseType::Branch)
            ->when($accessibleIds !== null, fn ($q) => $q->whereIn('id', $accessibleIds === [] ? [0] : $accessibleIds))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'type']);
    }

    /**
     * Total eligible (available) base-unit quantity of an item at a
     * warehouse — used for allocation-form hints.
     */
    public function availableBaseQuantity(int $itemId, int $warehouseId): float
    {
        return (float) $this->eligibleBalances($itemId, $warehouseId)
            ->sum(fn (StockBalance $b) => $b->availableQuantity());
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * @return array{demand: BranchDemand, items: Collection<int, BranchDemandItem>}
     */
    private function lockDemandWithItems(BranchDemand $demand): BranchDemand
    {
        $locked = BranchDemand::query()
            ->whereKey($demand->id)
            ->lockForUpdate()
            ->firstOrFail();

        $locked->setRelation('items', $locked->items()->orderBy('id')->lockForUpdate()->get());

        return $locked;
    }

    private function assertSubmitted(BranchDemand $demand): void
    {
        if ($demand->status !== DemandStatus::Submitted) {
            throw ValidationException::withMessages([
                'status' => "Allocations can only be created for submitted demands (current: {$demand->status->label()}).",
            ]);
        }
    }

    private function assertDraft(BranchDemandAllocation $allocation): void
    {
        if (! $allocation->isEditable()) {
            throw ValidationException::withMessages([
                'status' => "Allocation can only be modified while draft (current: {$allocation->status->label()}).",
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function createOne(User $user, BranchDemand $demand, array $entry, string $key): BranchDemandAllocation
    {
        $demandItem = $demand->items->firstWhere('id', (int) ($entry['branch_demand_item_id'] ?? 0));

        if ($demandItem === null) {
            throw ValidationException::withMessages([$key.'.branch_demand_item_id' => 'The demand line does not belong to this demand.']);
        }

        $quantity = $entry['allocated_quantity'] ?? null;

        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            throw ValidationException::withMessages([$key.'.allocated_quantity' => 'Allocated quantity must be greater than zero.']);
        }

        $item = Item::query()->active()->find($demandItem->item_id);

        if ($item === null) {
            throw ValidationException::withMessages([$key.'.branch_demand_item_id' => 'The demand line item is invalid or inactive.']);
        }

        $warehouse = $this->eligibleSourceWarehouse((int) ($entry['source_warehouse_id'] ?? 0), $key);

        $this->assertNoActiveAllocation($demandItem, (int) $warehouse->id, $key);
        $this->assertWithinRequested($demandItem, null, (string) $quantity, $key);

        $baseNeeded = $this->toBase($item, (int) $demandItem->unit_id, $quantity);
        $lines = $this->splitAcrossBalances($item, $warehouse, $baseNeeded, $key);

        $revision = $this->nextRevision($demandItem->id, (int) $warehouse->id);

        $allocation = BranchDemandAllocation::create([
            'allocation_number' => $this->numbers->next('allocation', 'AL'),
            'branch_demand_id' => $demand->id,
            'branch_demand_item_id' => $demandItem->id,
            'item_id' => (int) $demandItem->item_id,
            'source_warehouse_id' => $warehouse->id,
            'unit_id' => (int) $demandItem->unit_id,
            'revision' => $revision,
            'allocated_quantity' => $quantity,
            'status' => AllocationStatus::Draft,
            'created_by' => $user->id,
            'notes' => $entry['notes'] ?? null,
        ]);

        $this->syncLines($allocation, $lines);

        return $allocation;
    }

    /**
     * Source warehouse must exist, be active, non-branch, and hold (or
     * be checked for) the item — warehouse-level access is enforced by
     * the controller; eligibility is re-verified here.
     */
    private function eligibleSourceWarehouse(int $warehouseId, string $key = 'source_warehouse_id'): Warehouse
    {
        $warehouse = Warehouse::query()->find($warehouseId);

        if ($warehouse === null || ! $warehouse->is_active || $warehouse->type === WarehouseType::Branch) {
            throw ValidationException::withMessages([$key => 'The selected source warehouse is invalid or ineligible.']);
        }

        return $warehouse;
    }

    /**
     * One non-terminal allocation per (demand item, source warehouse).
     * Runs under the demand-item lock taken by the caller, so
     * concurrent creators serialize on the demand row.
     */
    private function assertNoActiveAllocation(BranchDemandItem $demandItem, int $warehouseId, string $key): void
    {
        $exists = BranchDemandAllocation::query()
            ->where('branch_demand_item_id', $demandItem->id)
            ->where('source_warehouse_id', $warehouseId)
            ->whereIn('status', collect(self::ACTIVE_STATUSES)->map->value->all())
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                $key.'.source_warehouse_id' => 'An active allocation already exists for this demand line and warehouse.',
            ]);
        }
    }

    /**
     * Allocated quantity for a demand line may never exceed its
     * requested quantity. When $excludeAllocation is given (edits),
     * that allocation's own quantity is subtracted from the total.
     */
    private function assertWithinRequested(BranchDemandItem $demandItem, ?BranchDemandAllocation $exclude, string|int|float $quantity, string $key = 'allocated_quantity'): void
    {
        $query = BranchDemandAllocation::query()
            ->where('branch_demand_item_id', $demandItem->id)
            ->whereIn('status', collect(self::ACTIVE_STATUSES)->map->value->all());

        if ($exclude !== null) {
            $query->whereKeyNot($exclude->id);
        }

        $allocated = (float) $query->sum('allocated_quantity');
        $remaining = (float) $demandItem->requested_quantity - $allocated;

        if ((float) $quantity - $remaining > 0.0001) {
            throw ValidationException::withMessages([
                $key => "Allocated quantity exceeds the unallocated remainder ({$remaining}) for this demand line.",
            ]);
        }
    }

    private function nextRevision(int $demandItemId, int $warehouseId): int
    {
        // withTrashed: soft-deleted drafts still occupy a revision slot —
        // the unique index covers them, so revisions must never reuse one.
        $max = BranchDemandAllocation::query()
            ->withTrashed()
            ->where('branch_demand_item_id', $demandItemId)
            ->where('source_warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->max('revision');

        return ((int) $max) + 1;
    }

    private function toBase(Item $item, int $unitId, string|int|float $quantity): string
    {
        return $this->units->toBase($item, $unitId, (string) $quantity)['base_quantity'];
    }

    /**
     * Walk eligible balance rows (bin/batch ordered, expired/inactive
     * excluded, QC-held never counted) and split the required base
     * quantity across them. Throws when stock is insufficient —
     * nothing is written.
     *
     * @return list<array<string, mixed>>
     */
    private function splitAcrossBalances(Item $item, Warehouse $warehouse, string $baseNeeded, string $key = 'allocated_quantity'): array
    {
        $balances = $this->eligibleBalances($item->id, $warehouse->id);

        $remaining = $baseNeeded;
        $lines = [];

        foreach ($balances as $balance) {
            if (bccomp($remaining, '0', 4) <= 0) {
                break;
            }

            $available = number_format($balance->availableQuantity(), 4, '.', '');

            if (bccomp($available, '0', 4) <= 0) {
                continue;
            }

            $take = bccomp($available, $remaining, 4) >= 0 ? $remaining : $available;
            $remaining = bcsub($remaining, $take, 4);

            $lines[] = [
                'stock_balance_id' => $balance->id,
                'item_id' => $item->id,
                'unit_id' => (int) $item->unit_id,
                'warehouse_bin_id' => $balance->warehouse_bin_id,
                'inventory_batch_id' => $balance->inventory_batch_id,
                'allocated_quantity' => $take,
                'base_quantity' => $take,
            ];
        }

        if ($lines === [] || bccomp($remaining, '0', 4) > 0) {
            throw ValidationException::withMessages([
                $key.'.source_warehouse_id' => 'Insufficient eligible stock at the selected source warehouse.',
            ]);
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function syncLines(BranchDemandAllocation $allocation, array $lines): void
    {
        foreach ($lines as $line) {
            $allocation->lines()->create($line + [
                'status' => AllocationLineStatus::Active,
            ]);
        }
    }
}
