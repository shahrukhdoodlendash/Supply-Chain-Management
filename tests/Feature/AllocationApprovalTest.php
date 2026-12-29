<?php

use App\Enums\AllocationStatus;
use App\Enums\DemandStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\ActivityLog;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->branch = Warehouse::create(['code' => 'APR-BR', 'name' => 'Approval Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $this->whA = Warehouse::create(['code' => 'APR-WA', 'name' => 'Source A', 'type' => WarehouseType::Central, 'is_active' => true]);
    $this->whB = Warehouse::create(['code' => 'APR-WB', 'name' => 'Source B', 'type' => WarehouseType::Regional, 'is_active' => true]);
});

function apUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = [], array $roles = []): User
{
    $user = User::create([
        'name' => 'APR '.uniqid(),
        'username' => 'apr-'.uniqid(),
        'email' => 'apr-'.uniqid().'@test.dev',
        'password' => bcrypt('password'),
        'access_scope' => $scope,
        'is_active' => true,
    ]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    if ($roles !== []) {
        $user->syncRoles($roles);
    }

    if ($warehouseIds !== []) {
        $user->warehouses()->sync($warehouseIds);
    }

    return $user;
}

function apItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'APR-'.$n.'-'.uniqid(),
        'name' => 'Approval Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function apPcs(): int
{
    return Unit::where('abbreviation', 'PCS')->first()->id;
}

function apCtn(): int
{
    return Unit::where('abbreviation', 'CTN')->first()->id;
}

function apDemand(Warehouse $branch, Item $item, float $qty, ?int $unitId = null): BranchDemand
{
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();

    $demand = BranchDemand::create([
        'demand_number' => 'DEM-'.strtoupper(uniqid()),
        'warehouse_id' => $branch->id,
        'status' => DemandStatus::Submitted,
        'requested_by' => $admin->id,
        'submitted_by' => $admin->id,
        'submitted_at' => now(),
    ]);

    $demand->items()->create([
        'item_id' => $item->id,
        'unit_id' => $unitId ?? apPcs(),
        'requested_quantity' => $qty,
    ]);

    return $demand->fresh('items');
}

function apBin(Warehouse $warehouse, string $code): WarehouseBin
{
    static $n = 0;
    $n++;

    $zone = WarehouseZone::create([
        'warehouse_id' => $warehouse->id,
        'code' => 'Z-'.$n.'-'.uniqid(),
        'name' => 'Zone '.$n,
        'is_active' => true,
    ]);
    $rack = WarehouseRack::create([
        'warehouse_id' => $warehouse->id,
        'warehouse_zone_id' => $zone->id,
        'code' => 'R-'.$n.'-'.uniqid(),
        'name' => 'Rack '.$n,
        'is_active' => true,
    ]);

    return WarehouseBin::create([
        'warehouse_id' => $warehouse->id,
        'warehouse_zone_id' => $zone->id,
        'warehouse_rack_id' => $rack->id,
        'code' => $code.'-'.$n,
        'name' => 'Bin '.$code,
        'bin_type' => 'standard',
        'is_active' => true,
    ]);
}

function apBatch(Item $item, Warehouse $warehouse, ?string $expiresAt = null, string $status = 'active'): InventoryBatch
{
    static $n = 0;
    $n++;

    return InventoryBatch::create([
        'batch_number' => 'BAT-'.$n.'-'.uniqid(),
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'expires_at' => $expiresAt,
        'status' => $status,
        'received_quantity' => 0,
    ]);
}

function apPost(int $warehouseId, int $itemId, float $qty, ?int $binId = null, ?int $batchId = null, string $bucket = StockLedgerService::BUCKET_ON_HAND, string $direction = 'in'): void
{
    app(StockLedgerService::class)->record(
        StockMovementType::GoodsReceipt,
        $warehouseId,
        [[
            'item_id' => $itemId,
            'quantity' => $qty,
            'bucket' => $bucket,
            'direction' => $direction,
            'warehouse_bin_id' => $binId,
            'inventory_batch_id' => $batchId,
        ]],
        null,
        null,
        null,
    );
}

/**
 * Create a pending_approval allocation through the real routes.
 */
function apPending(User $actor, BranchDemand $demand, Warehouse $warehouse, float $qty): BranchDemandAllocation
{
    test()->actingAs($actor)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $demand->items->first()->id,
            'source_warehouse_id' => $warehouse->id,
            'allocated_quantity' => $qty,
        ]],
    ])->assertRedirect();

    $allocation = BranchDemandAllocation::latest('id')->firstOrFail();

    test()->actingAs($actor)->post(route('allocations.submit', $allocation))->assertRedirect();

    return $allocation->fresh('lines');
}

// ---------------------------------------------------------------------
// Approval lifecycle
// ---------------------------------------------------------------------

test('pending allocation is approved and reserves stock', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 60);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve', 'allocations.view']);
    $allocation = apPending($allocator, $demand, $this->whA, 60);

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertRedirect();

    $allocation->refresh();
    expect($allocation->status)->toBe(AllocationStatus::Approved)
        ->and($allocation->approved_by)->toBe($approver->id)
        ->and($allocation->approved_at)->not->toBeNull()
        ->and((float) $allocation->reserved_quantity)->toBe(60.0);

    $balance = StockBalance::where('item_id', $item->id)->where('warehouse_id', $this->whA->id)->sole();
    expect((float) $balance->on_hand_quantity)->toBe(100.0)
        ->and((float) $balance->reserved_quantity)->toBe(60.0)
        ->and($balance->availableQuantity())->toBe(40.0);
});

test('warehouse manager role can approve but branch manager cannot', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 40);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $allocation = apPending($allocator, $demand, $this->whA, 40);

    // Warehouse Officer lacks approve permission.
    $officer = apUser([], 'organization', [], ['Warehouse Officer']);
    $this->actingAs($officer)->post(route('allocations.approve', $allocation))->assertForbidden();

    // Branch Manager lacks approve permission even for own branch.
    $branchManager = apUser([], 'branch', [$this->branch->id], ['Branch Manager']);
    $this->actingAs($branchManager)->post(route('allocations.approve', $allocation))->assertForbidden();

    // Warehouse Manager role approves.
    $whManager = apUser([], 'organization', [], ['Warehouse Manager']);
    $this->actingAs($whManager)->post(route('allocations.approve', $allocation))->assertRedirect();
    expect($allocation->refresh()->status)->toBe(AllocationStatus::Approved);
});

test('draft approved rejected or re-approved allocations are blocked', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 40);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve', 'allocations.reject']);

    // Draft cannot be approved or rejected.
    $this->actingAs($allocator)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $demand->items->first()->id,
            'source_warehouse_id' => $this->whA->id,
            'allocated_quantity' => 40,
        ]],
    ]);
    $draft = BranchDemandAllocation::sole();

    $this->actingAs($approver)->post(route('allocations.approve', $draft))->assertSessionHasErrors('status');
    $this->actingAs($approver)->post(route('allocations.reject', $draft), ['reason' => 'no'])->assertSessionHasErrors('status');
    expect($draft->refresh()->status)->toBe(AllocationStatus::Draft);

    // Approve once, then double-approve and approve-after-reject blocked.
    $this->actingAs($allocator)->post(route('allocations.submit', $draft));
    $this->actingAs($approver)->post(route('allocations.approve', $draft))->assertRedirect();
    $this->actingAs($approver)->post(route('allocations.approve', $draft))->assertSessionHasErrors('status');

    // Reject after approval blocked.
    $this->actingAs($approver)->post(route('allocations.reject', $draft), ['reason' => 'late'])->assertSessionHasErrors('status');
});

test('approval fails when parent demand is no longer submitted', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 40);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 40);

    // Force the demand back to draft (only possible outside the UI —
    // simulates an amendment/cancellation edge case).
    $demand->update(['status' => DemandStatus::Draft]);

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertSessionHasErrors('status');
    expect($allocation->refresh()->status)->toBe(AllocationStatus::PendingApproval);
});

// ---------------------------------------------------------------------
// Reservation accounting
// ---------------------------------------------------------------------

test('reservation posts correct movements referencing allocation lines', function (): void {
    $item = apItem();
    $bin = apBin($this->whA, 'R1');
    apPost($this->whA->id, $item->id, 100, $bin->id);
    $demand = apDemand($this->branch, $item, 60);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 60);
    $movementsBefore = StockMovement::count();

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertRedirect();

    $movements = StockMovement::where('type', StockMovementType::Reservation)->get();
    expect($movements)->toHaveCount(1);

    $movement = $movements->sole();
    expect($movement->warehouse_id)->toBe($this->whA->id)
        ->and($movement->reference_type)->toBe($allocation->lines->first()->getMorphClass())
        ->and($movement->reference_id)->toBe($allocation->lines->first()->id)
        ->and($movement->created_by)->toBe($approver->id);

    $movementItem = $movement->items->sole();
    expect((float) $movementItem->base_quantity)->toBe(60.0)
        ->and($movementItem->warehouse_bin_id)->toBe($bin->id);

    // Line and header reconcile.
    $line = $allocation->lines->first()->fresh();
    expect((float) $line->reserved_quantity)->toBe(60.0)
        ->and((float) $allocation->fresh()->reserved_quantity)->toBe(60.0);

    expect(StockMovement::count())->toBe($movementsBefore + 1);
});

test('multi-row allocation reserves each balance row separately', function (): void {
    $item = apItem();
    $binA = apBin($this->whA, 'MA');
    $binB = apBin($this->whA, 'MB');
    apPost($this->whA->id, $item->id, 30, $binA->id);
    apPost($this->whA->id, $item->id, 50, $binB->id);

    $demand = apDemand($this->branch, $item, 70);
    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 70);

    expect($allocation->lines)->toHaveCount(2);

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertRedirect();

    $movements = StockMovement::where('type', StockMovementType::Reservation)->get();
    expect($movements)->toHaveCount(2);

    $balances = StockBalance::where('item_id', $item->id)->orderBy('warehouse_bin_id')->get();
    $reserved = $balances->map(fn ($b) => (float) $b->reserved_quantity)->sort()->values()->all();
    expect($reserved)->toBe([30.0, 40.0]);

    foreach ($allocation->lines as $line) {
        expect((float) $line->fresh()->reserved_quantity)->toBe((float) $line->base_quantity);
    }
});

test('carton allocation reserves base-unit quantities', function (): void {
    $item = apItem(['purchase_unit_id' => apCtn(), 'purchase_conversion_factor' => 12]);
    apPost($this->whA->id, $item->id, 120);
    $demand = apDemand($this->branch, $item, 10, apCtn());

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 10);

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertRedirect();

    $balance = StockBalance::where('item_id', $item->id)->sole();
    expect((float) $balance->on_hand_quantity)->toBe(120.0)
        ->and((float) $balance->reserved_quantity)->toBe(120.0)
        ->and((float) $allocation->fresh()->reserved_quantity)->toBe(10.0); // doc unit CTN
});

// ---------------------------------------------------------------------
// Atomicity & concurrency
// ---------------------------------------------------------------------

test('approval rolls back entirely when one line cannot be reserved', function (): void {
    $item = apItem();
    $bin = apBin($this->whA, 'AT');
    apPost($this->whA->id, $item->id, 50, $bin->id);
    $demand = apDemand($this->branch, $item, 50);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 50);

    // Drain the stock between submission and approval via a competing
    // reservation posted directly through the ledger.
    apPost($this->whA->id, $item->id, 50, $bin->id, null, StockLedgerService::BUCKET_RESERVED);

    $movementsBefore = StockMovement::where('type', StockMovementType::Reservation)->count();
    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertSessionHasErrors('status');

    expect($allocation->refresh()->status)->toBe(AllocationStatus::PendingApproval)
        ->and((float) $allocation->reserved_quantity)->toBe(0.0)
        ->and(StockMovement::where('type', StockMovementType::Reservation)->count())->toBe($movementsBefore)
        ->and((float) $allocation->lines->first()->fresh()->reserved_quantity)->toBe(0.0);
});

test('approval fails when the balance row disappears', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 50);
    $demand = apDemand($this->branch, $item, 50);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 50);

    // Simulate the balance row being removed (nullOnDelete clears the
    // allocation line's stock_balance_id).
    StockBalance::where('item_id', $item->id)->delete();

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertSessionHasErrors('status');
    expect($allocation->refresh()->status)->toBe(AllocationStatus::PendingApproval);
});

test('approval fails when the batch expires after submission', function (): void {
    $item = apItem();
    $batch = apBatch($item, $this->whA, now()->addDays(10)->toDateString());
    apPost($this->whA->id, $item->id, 50, null, $batch->id);
    $demand = apDemand($this->branch, $item, 50);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 50);

    $batch->update(['expires_at' => now()->subDay()->toDateString()]);

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertSessionHasErrors('status');
    expect($allocation->refresh()->status)->toBe(AllocationStatus::PendingApproval);
});

test('competing allocations cannot over-reserve the same stock', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 50);

    $demand1 = apDemand($this->branch, $item, 50);
    $demand2 = apDemand($this->branch, $item, 50);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);

    $alloc1 = apPending($allocator, $demand1, $this->whA, 40);
    $alloc2 = apPending($allocator, $demand2, $this->whA, 40);

    $this->actingAs($approver)->post(route('allocations.approve', $alloc1))->assertRedirect();

    // Only 10 remain available — second approval must fail cleanly.
    $this->actingAs($approver)->post(route('allocations.approve', $alloc2))->assertSessionHasErrors('status');

    expect($alloc2->refresh()->status)->toBe(AllocationStatus::PendingApproval);

    $balance = StockBalance::where('item_id', $item->id)->sole();
    expect((float) $balance->reserved_quantity)->toBe(40.0)
        ->and($balance->availableQuantity())->toBe(10.0);
});

test('double approval cannot reserve twice', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 60);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve']);
    $allocation = apPending($allocator, $demand, $this->whA, 60);

    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertRedirect();
    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertSessionHasErrors('status');

    expect(StockMovement::where('type', StockMovementType::Reservation)->count())->toBe(1);
    expect((float) StockBalance::where('item_id', $item->id)->sole()->reserved_quantity)->toBe(60.0);
});

// ---------------------------------------------------------------------
// Rejection
// ---------------------------------------------------------------------

test('pending allocation can be rejected with mandatory reason', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 40);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $rejector = apUser(['allocations.reject', 'allocations.view']);
    $allocation = apPending($allocator, $demand, $this->whA, 40);
    $movementsBefore = StockMovement::count();
    $reservedBefore = (float) StockBalance::where('item_id', $item->id)->sole()->reserved_quantity;

    // Reason is required.
    $this->actingAs($rejector)->post(route('allocations.reject', $allocation), ['reason' => ''])->assertSessionHasErrors('reason');
    expect($allocation->refresh()->status)->toBe(AllocationStatus::PendingApproval);

    $this->actingAs($rejector)->post(route('allocations.reject', $allocation), ['reason' => 'Insufficient forecast confidence.'])->assertRedirect();

    $allocation->refresh();
    expect($allocation->status)->toBe(AllocationStatus::Rejected)
        ->and($allocation->rejected_by)->toBe($rejector->id)
        ->and($allocation->rejected_at)->not->toBeNull()
        ->and($allocation->rejection_reason)->toBe('Insufficient forecast confidence.');

    // No stock effects.
    expect(StockMovement::count())->toBe($movementsBefore)
        ->and((float) StockBalance::where('item_id', $item->id)->sole()->reserved_quantity)->toBe($reservedBefore);

    // Repeated rejection and approval-after-reject are blocked.
    $this->actingAs($rejector)->post(route('allocations.reject', $allocation), ['reason' => 'again'])->assertSessionHasErrors('status');
    $this->actingAs(apUser(['allocations.approve']))->post(route('allocations.approve', $allocation))->assertSessionHasErrors('status');
});

test('rejected allocation frees the pair for a new revision', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 50);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $rejector = apUser(['allocations.reject']);
    $allocation = apPending($allocator, $demand, $this->whA, 40);
    $this->actingAs($rejector)->post(route('allocations.reject', $allocation), ['reason' => 'wrong warehouse']);

    // A fresh draft for the same pair is allowed and gets revision 2.
    $this->actingAs($allocator)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $demand->items->first()->id,
            'source_warehouse_id' => $this->whA->id,
            'allocated_quantity' => 30,
        ]],
    ])->assertRedirect();

    $second = BranchDemandAllocation::where('id', '!=', $allocation->id)->sole();
    expect($second->revision)->toBe(2)
        ->and($second->status)->toBe(AllocationStatus::Draft);
});

// ---------------------------------------------------------------------
// Authorization
// ---------------------------------------------------------------------

test('approve and reject require dedicated permissions', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 40);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $allocation = apPending($allocator, $demand, $this->whA, 40);

    $noPerms = apUser(['allocations.view']);
    $this->actingAs($noPerms)->post(route('allocations.approve', $allocation))->assertForbidden();
    $this->actingAs($noPerms)->post(route('allocations.reject', $allocation), ['reason' => 'x'])->assertForbidden();

    // approver without reject cannot reject, and vice versa.
    $approverOnly = apUser(['allocations.approve']);
    $this->actingAs($approverOnly)->post(route('allocations.reject', $allocation), ['reason' => 'x'])->assertForbidden();
});

test('approval requires access to branch and source warehouse', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    $demand = apDemand($this->branch, $item, 40);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $allocation = apPending($allocator, $demand, $this->whA, 40);

    // Warehouse-scoped approver without the branch warehouse → 403.
    $approver = apUser(['allocations.approve'], 'warehouse', [$this->whA->id]);
    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertForbidden();

    // With both warehouses → success.
    $approver->warehouses()->sync([$this->branch->id, $this->whA->id]);
    $this->actingAs($approver)->post(route('allocations.approve', $allocation))->assertRedirect();
});

test('approval and rejection are activity logged', function (): void {
    $item = apItem();
    apPost($this->whA->id, $item->id, 100);
    apPost($this->whB->id, $item->id, 100);
    $demand1 = apDemand($this->branch, $item, 40);
    $demand2 = apDemand($this->branch, $item, 40);

    $allocator = apUser(['allocations.create', 'allocations.submit']);
    $approver = apUser(['allocations.approve', 'allocations.reject']);

    $alloc1 = apPending($allocator, $demand1, $this->whA, 40);
    $this->actingAs($approver)->post(route('allocations.approve', $alloc1));

    $alloc2 = apPending($allocator, $demand2, $this->whB, 40);
    $this->actingAs($approver)->post(route('allocations.reject', $alloc2), ['reason' => 'duplicate demand']);

    $actions = ActivityLog::where('module', 'allocations')->pluck('action')->all();
    expect($actions)->toContain('approve')->toContain('reject');
});
