<?php

use App\Enums\AllocationStatus;
use App\Enums\DemandStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\ActivityLog;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\BranchDemandItem;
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
    $this->branch = Warehouse::create(['code' => 'ALC-BR', 'name' => 'Alloc Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $this->whA = Warehouse::create(['code' => 'ALC-WA', 'name' => 'Source A', 'type' => WarehouseType::Central, 'is_active' => true]);
    $this->whB = Warehouse::create(['code' => 'ALC-WB', 'name' => 'Source B', 'type' => WarehouseType::Regional, 'is_active' => true]);
});

function alcUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = []): User
{
    $user = User::create([
        'name' => 'ALC '.uniqid(),
        'username' => 'alc-'.uniqid(),
        'email' => 'alc-'.uniqid().'@test.dev',
        'password' => bcrypt('password'),
        'access_scope' => $scope,
        'is_active' => true,
    ]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    if ($warehouseIds !== []) {
        $user->warehouses()->sync($warehouseIds);
    }

    return $user;
}

function alcItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'ALC-'.$n.'-'.uniqid(),
        'name' => 'Alloc Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function alcPcs(): int
{
    return Unit::where('abbreviation', 'PCS')->first()->id;
}

function alcCtn(): int
{
    return Unit::where('abbreviation', 'CTN')->first()->id;
}

/**
 * Create a submitted branch demand with a single line.
 */
function alcDemand(Warehouse $branch, Item $item, float $qty, ?int $unitId = null, ?User $requester = null): BranchDemand
{
    $demand = BranchDemand::create([
        'demand_number' => 'DEM-'.strtoupper(uniqid()),
        'warehouse_id' => $branch->id,
        'status' => DemandStatus::Submitted,
        'requested_by' => ($requester ?? User::first())->id,
        'submitted_by' => ($requester ?? User::first())->id,
        'submitted_at' => now(),
    ]);

    $demand->items()->create([
        'item_id' => $item->id,
        'unit_id' => $unitId ?? alcPcs(),
        'requested_quantity' => $qty,
    ]);

    return $demand->fresh('items');
}

function alcBin(Warehouse $warehouse, string $code, bool $active = true): WarehouseBin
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
        'is_active' => $active,
    ]);
}

function alcBatch(Item $item, Warehouse $warehouse, ?string $expiresAt = null, string $status = 'active'): InventoryBatch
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

function alcPost(int $warehouseId, int $itemId, float $qty, ?int $binId = null, ?int $batchId = null, string $bucket = StockLedgerService::BUCKET_ON_HAND, string $direction = 'in'): void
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

function alcPayload(BranchDemand $demand, array $entries): array
{
    return [
        'branch_demand_id' => $demand->id,
        'allocations' => $entries,
    ];
}

function alcEntry(BranchDemandItem $line, Warehouse $warehouse, float $qty): array
{
    return [
        'branch_demand_item_id' => $line->id,
        'source_warehouse_id' => $warehouse->id,
        'allocated_quantity' => $qty,
    ];
}

// ---------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------

test('draft allocation is created with AL number and stock row breakdown', function (): void {
    $item = alcItem();
    $bin = alcBin($this->whA, 'A1');
    alcPost($this->whA->id, $item->id, 100, $bin->id);

    $demand = alcDemand($this->branch, $item, 40);
    $user = alcUser(['allocations.create', 'allocations.view']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 40),
    ]))->assertRedirect();

    $allocation = BranchDemandAllocation::firstOrFail();
    expect($allocation->allocation_number)->toMatch('/^AL-\d{5}$/')
        ->and($allocation->status)->toBe(AllocationStatus::Draft)
        ->and($allocation->revision)->toBe(1)
        ->and((float) $allocation->allocated_quantity)->toBe(40.0)
        ->and($allocation->unit_id)->toBe(alcPcs())
        ->and($allocation->lines)->toHaveCount(1);

    $line = $allocation->lines->first();
    expect($line->warehouse_bin_id)->toBe($bin->id)
        ->and((float) $line->allocated_quantity)->toBe(40.0)
        ->and((float) $line->base_quantity)->toBe(40.0)
        ->and($line->status->value)->toBe('active');
});

test('allocation splits across multiple stock balance rows', function (): void {
    $item = alcItem();
    $binA = alcBin($this->whA, 'A1');
    $binB = alcBin($this->whA, 'A2');
    alcPost($this->whA->id, $item->id, 30, $binA->id);
    alcPost($this->whA->id, $item->id, 50, $binB->id);

    $demand = alcDemand($this->branch, $item, 60);
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 60),
    ]))->assertRedirect();

    $allocation = BranchDemandAllocation::firstOrFail();
    expect($allocation->lines)->toHaveCount(2);

    $qtys = $allocation->lines->pluck('allocated_quantity')->map(fn ($q) => (float) $q)->sort()->values()->all();
    expect($qtys)->toBe([30.0, 30.0]);
});

test('draft allocation can be edited and resubmitted quantity re-splits lines', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 50);
    $user = alcUser(['allocations.create', 'allocations.edit', 'allocations.submit', 'allocations.view']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]));
    $allocation = BranchDemandAllocation::firstOrFail();

    $this->actingAs($user)->put(route('allocations.update', $allocation), [
        'allocated_quantity' => 25,
        'notes' => 'reduced',
    ])->assertRedirect();

    $allocation->refresh();
    expect((float) $allocation->allocated_quantity)->toBe(25.0)
        ->and((float) $allocation->lines->sum('allocated_quantity'))->toBe(25.0);

    $this->actingAs($user)->post(route('allocations.submit', $allocation))->assertRedirect();
    expect($allocation->refresh()->status)->toBe(AllocationStatus::PendingApproval)
        ->and($allocation->submitted_by)->toBe($user->id)
        ->and($allocation->submitted_at)->not->toBeNull();
});

test('submitted allocation cannot be edited deleted or resubmitted', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 50);
    $user = alcUser(['allocations.create', 'allocations.edit', 'allocations.submit', 'allocations.delete']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]));
    $allocation = BranchDemandAllocation::firstOrFail();
    $this->actingAs($user)->post(route('allocations.submit', $allocation));

    $this->actingAs($user)->get(route('allocations.edit', $allocation))->assertForbidden();
    $this->actingAs($user)->put(route('allocations.update', $allocation), ['allocated_quantity' => 10])->assertForbidden();
    $this->actingAs($user)->post(route('allocations.submit', $allocation))->assertSessionHasErrors('status');
    $this->actingAs($user)->delete(route('allocations.destroy', $allocation))->assertSessionHasErrors('status');
});

test('draft allocation can be deleted and recreated', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 50);
    $user = alcUser(['allocations.create', 'allocations.delete']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]));
    $allocation = BranchDemandAllocation::firstOrFail();

    $this->actingAs($user)->delete(route('allocations.destroy', $allocation))->assertRedirect(route('allocations.index'));
    expect(BranchDemandAllocation::find($allocation->id))->toBeNull()
        ->and(BranchDemandAllocation::withTrashed()->find($allocation->id)->trashed())->toBeTrue();

    // Recreate works — the deleted draft no longer blocks the pair.
    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 30),
    ]))->assertRedirect();
    expect(BranchDemandAllocation::count())->toBe(1);
});

// ---------------------------------------------------------------------
// Multi-warehouse & quantity rules
// ---------------------------------------------------------------------

test('one demand line can be allocated across multiple warehouses', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 60);
    alcPost($this->whB->id, $item->id, 50);

    $demand = alcDemand($this->branch, $item, 100);
    $line = $demand->items->first();
    $user = alcUser(['allocations.create', 'allocations.view']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($line, $this->whA, 60),
        alcEntry($line, $this->whB, 40),
    ]))->assertRedirect();

    expect(BranchDemandAllocation::count())->toBe(2)
        ->and(BranchDemandAllocation::where('source_warehouse_id', $this->whA->id)->sole()->allocated_quantity)->toBe('60.0000')
        ->and(BranchDemandAllocation::where('source_warehouse_id', $this->whB->id)->sole()->allocated_quantity)->toBe('40.0000');
});

test('partial allocation below requested quantity is allowed', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 30);

    $demand = alcDemand($this->branch, $item, 100);
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 30),
    ]))->assertRedirect();

    expect(BranchDemandAllocation::sole()->allocated_quantity)->toBe('30.0000');
});

test('allocation exceeding requested quantity is rejected', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    alcPost($this->whB->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 50);
    $line = $demand->items->first();
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($line, $this->whA, 40),
        alcEntry($line, $this->whB, 20), // 40+20 > 50 requested
    ]))->assertSessionHasErrors();

    expect(BranchDemandAllocation::count())->toBe(0);
});

test('allocation exceeding available stock is rejected', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 25);

    $demand = alcDemand($this->branch, $item, 100);
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 60),
    ]))->assertSessionHasErrors();

    expect(BranchDemandAllocation::count())->toBe(0);
});

test('duplicate active allocation for same demand line and warehouse is rejected', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 100);
    $line = $demand->items->first();
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($line, $this->whA, 40),
    ]))->assertRedirect();

    // Second draft for the same pair is blocked even though qty fits.
    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($line, $this->whA, 10),
    ]))->assertSessionHasErrors();

    expect(BranchDemandAllocation::count())->toBe(1);
});

test('new revision is created after a terminal allocation', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 50);
    $line = $demand->items->first();
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($line, $this->whA, 40),
    ]));
    $first = BranchDemandAllocation::firstOrFail();

    // Simulate a terminal state (rejected/cancelled arrive in 5b-ii/iii).
    $first->update(['status' => AllocationStatus::Cancelled]);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($line, $this->whA, 30),
    ]))->assertRedirect();

    $second = BranchDemandAllocation::where('id', '!=', $first->id)->sole();
    expect($second->revision)->toBe(2)
        ->and($second->allocation_number)->not->toBe($first->allocation_number);
});

test('allocations require a submitted demand', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);

    $demand = BranchDemand::create([
        'demand_number' => 'DEM-DRAFT-'.uniqid(),
        'warehouse_id' => $this->branch->id,
        'status' => DemandStatus::Draft,
        'requested_by' => $this->admin->id,
    ]);
    $demand->items()->create(['item_id' => $item->id, 'unit_id' => alcPcs(), 'requested_quantity' => 10]);

    $user = alcUser(['allocations.create']);
    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand->fresh('items'), [
        alcEntry($demand->items->first(), $this->whA, 10),
    ]))->assertSessionHasErrors('status');

    expect(BranchDemandAllocation::count())->toBe(0);
});

// ---------------------------------------------------------------------
// Inventory eligibility
// ---------------------------------------------------------------------

test('expired and inactive batches and inactive bins are excluded', function (): void {
    $item = alcItem();

    // Expired batch stock.
    $expired = alcBatch($item, $this->whA, now()->subDay()->toDateString());
    alcPost($this->whA->id, $item->id, 50, null, $expired->id);

    // Inactive batch stock.
    $inactive = alcBatch($item, $this->whA, null, 'blocked');
    alcPost($this->whA->id, $item->id, 50, null, $inactive->id);

    // Inactive bin stock.
    $deadBin = alcBin($this->whA, 'DEAD', false);
    alcPost($this->whA->id, $item->id, 50, $deadBin->id);

    // QC-held stock only counts toward qc_hold, never available.
    alcPost($this->whA->id, $item->id, 50, null, null, StockLedgerService::BUCKET_QC_HOLD);

    $demand = alcDemand($this->branch, $item, 10);
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 10),
    ]))->assertSessionHasErrors();

    expect(BranchDemandAllocation::count())->toBe(0)
        ->and(app(StockLedgerService::class)->availableInWarehouse($item->id, $this->whA->id, null, true))->toBe(0.0);
});

test('inactive warehouse and inactive item are rejected', function (): void {
    $item = alcItem();
    $deadWh = Warehouse::create(['code' => 'ALC-DEAD', 'name' => 'Dead WH', 'type' => WarehouseType::Central, 'is_active' => false]);
    alcPost($deadWh->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 10);
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $deadWh, 10),
    ]))->assertSessionHasErrors();

    // Inactive item: deactivate after demand creation.
    $item2 = alcItem();
    alcPost($this->whA->id, $item2->id, 100);
    $demand2 = alcDemand($this->branch, $item2, 10);
    $item2->update(['is_active' => false]);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand2, [
        alcEntry($demand2->items->first(), $this->whA, 10),
    ]))->assertSessionHasErrors();

    expect(BranchDemandAllocation::count())->toBe(0);
});

test('reserved stock reduces allocatable quantity', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    // Reserve 70 directly through the ledger (5b-ii will do this via allocations).
    alcPost($this->whA->id, $item->id, 70, null, null, StockLedgerService::BUCKET_RESERVED);

    $demand = alcDemand($this->branch, $item, 50);
    $user = alcUser(['allocations.create']);

    // Only 30 available — 50 must fail.
    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]))->assertSessionHasErrors();

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 30),
    ]))->assertRedirect();
});

// ---------------------------------------------------------------------
// Unit conversion
// ---------------------------------------------------------------------

test('carton demand converts to base pieces on allocation lines', function (): void {
    // Item stocked in PCS; CTN is its purchase unit at 12 PCS per carton.
    $item = alcItem(['purchase_unit_id' => alcCtn(), 'purchase_conversion_factor' => 12]);
    $bin = alcBin($this->whA, 'CTN');
    alcPost($this->whA->id, $item->id, 120, $bin->id);

    // Demand: 10 cartons.
    $demand = alcDemand($this->branch, $item, 10, alcCtn());
    $user = alcUser(['allocations.create']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 10),
    ]))->assertRedirect();

    $allocation = BranchDemandAllocation::firstOrFail();
    expect((float) $allocation->allocated_quantity)->toBe(10.0)
        ->and($allocation->unit_id)->toBe(alcCtn());

    $line = $allocation->lines->sole();
    expect((float) $line->allocated_quantity)->toBe(120.0)
        ->and((float) $line->base_quantity)->toBe(120.0)
        ->and($line->unit_id)->toBe(alcPcs());
});

// ---------------------------------------------------------------------
// Authorization & scoping
// ---------------------------------------------------------------------

test('permissions are enforced on every allocation action', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    $demand = alcDemand($this->branch, $item, 50);
    $owner = alcUser(['allocations.create', 'allocations.submit', 'allocations.edit', 'allocations.delete', 'allocations.view']);

    $this->actingAs($owner)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]));
    $allocation = BranchDemandAllocation::firstOrFail();

    $noPerms = alcUser();
    $this->actingAs($noPerms)->get(route('allocations.index'))->assertForbidden();
    $this->actingAs($noPerms)->get(route('allocations.show', $allocation))->assertForbidden();
    $this->actingAs($noPerms)->post(route('allocations.submit', $allocation))->assertForbidden();
    $this->actingAs($noPerms)->delete(route('allocations.destroy', $allocation))->assertForbidden();
    $this->actingAs($noPerms)->get(route('allocations.create'))->assertForbidden();
});

test('branch scoped user sees only own branch allocations', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    $otherBranch = Warehouse::create(['code' => 'ALC-BR2', 'name' => 'Other', 'type' => WarehouseType::Branch, 'is_active' => true]);

    $own = alcDemand($this->branch, $item, 20);
    $foreign = alcDemand($otherBranch, $item, 20);

    // Org user creates both allocations (branch-scoped users cannot
    // mutate — they can only reach branch-type warehouses).
    $org = alcUser(['allocations.create']);
    $this->actingAs($org)->post(route('allocations.store'), alcPayload($own, [
        alcEntry($own->items->first(), $this->whA, 20),
    ]));
    $ownAlloc = BranchDemandAllocation::sole();

    $this->actingAs($org)->post(route('allocations.store'), alcPayload($foreign, [
        alcEntry($foreign->items->first(), $this->whA, 20),
    ]));
    $foreignAlloc = BranchDemandAllocation::where('id', '!=', $ownAlloc->id)->sole();

    $user = alcUser(['allocations.view'], 'branch', [$this->branch->id]);

    $this->actingAs($user)->get(route('allocations.index'))
        ->assertOk()
        ->assertSee('>'.$ownAlloc->allocation_number.'</td>', false)
        ->assertDontSee('>'.$foreignAlloc->allocation_number.'</td>', false);

    $this->actingAs($user)->get(route('allocations.show', $foreignAlloc))->assertForbidden();
});

test('mutation requires access to both branch and source warehouse', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    $demand = alcDemand($this->branch, $item, 50);

    // Warehouse-scoped user can reach the branch but NOT the source.
    $user = alcUser(['allocations.create', 'allocations.edit', 'allocations.submit', 'allocations.delete', 'allocations.view'], 'warehouse', [$this->branch->id]);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]))->assertForbidden();

    // Grant source access — creation now succeeds.
    $user->warehouses()->sync([$this->branch->id, $this->whA->id]);
    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]))->assertRedirect();
});

test('index filters by status warehouse and search', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    alcPost($this->whB->id, $item->id, 100);

    $demand = alcDemand($this->branch, $item, 80);
    $line = $demand->items->first();
    $user = alcUser(['allocations.create', 'allocations.view', 'allocations.submit']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($line, $this->whA, 40),
        alcEntry($line, $this->whB, 40),
    ]));
    $allocA = BranchDemandAllocation::where('source_warehouse_id', $this->whA->id)->sole();
    $allocB = BranchDemandAllocation::where('source_warehouse_id', $this->whB->id)->sole();

    $this->actingAs($user)->post(route('allocations.submit', $allocA));

    $this->actingAs($user)->get(route('allocations.index', ['status' => 'draft']))
        ->assertOk()->assertSee('>'.$allocB->allocation_number.'</td>', false)->assertDontSee('>'.$allocA->allocation_number.'</td>', false);

    $this->actingAs($user)->get(route('allocations.index', ['status' => 'pending_approval']))
        ->assertOk()->assertSee('>'.$allocA->allocation_number.'</td>', false);

    $this->actingAs($user)->get(route('allocations.index', ['source_warehouse_id' => $this->whB->id]))
        ->assertOk()->assertSee('>'.$allocB->allocation_number.'</td>', false)->assertDontSee('>'.$allocA->allocation_number.'</td>', false);

    $this->actingAs($user)->get(route('allocations.index', ['search' => $allocA->allocation_number]))
        ->assertOk()->assertSee('>'.$allocA->allocation_number.'</td>', false);
});

test('allocation lifecycle events are activity logged', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    $demand = alcDemand($this->branch, $item, 50);
    $user = alcUser(['allocations.create', 'allocations.submit', 'allocations.edit', 'allocations.delete', 'allocations.view']);

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 50),
    ]));
    $allocation = BranchDemandAllocation::firstOrFail();
    $this->actingAs($user)->post(route('allocations.submit', $allocation));

    $actions = ActivityLog::where('module', 'allocations')->pluck('action')->all();
    expect($actions)->toContain('create')->toContain('submit');
});

// ---------------------------------------------------------------------
// Inventory isolation — mandatory
// ---------------------------------------------------------------------

test('allocation operations never touch stock balances or movements', function (): void {
    $item = alcItem();
    alcPost($this->whA->id, $item->id, 100);
    $item2 = alcItem();
    alcPost($this->whA->id, $item2->id, 50);

    $demand = alcDemand($this->branch, $item, 60);
    $demand2 = alcDemand($this->branch, $item2, 50);
    $user = alcUser(['allocations.create', 'allocations.edit', 'allocations.submit', 'allocations.delete', 'allocations.view']);

    $balancesBefore = StockBalance::orderBy('id')->get()->map(fn ($b) => [$b->id, (string) $b->on_hand_quantity, (string) $b->reserved_quantity, (string) $b->qc_hold_quantity])->all();
    $movementsBefore = StockMovement::count();

    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand, [
        alcEntry($demand->items->first(), $this->whA, 60),
    ]));
    $allocation = BranchDemandAllocation::firstOrFail();
    $this->actingAs($user)->put(route('allocations.update', $allocation), ['allocated_quantity' => 40]);
    $this->actingAs($user)->post(route('allocations.submit', $allocation));

    // A second draft on another demand, then delete it.
    $this->actingAs($user)->post(route('allocations.store'), alcPayload($demand2, [
        alcEntry($demand2->items->first(), $this->whA, 50),
    ]));
    $draft2 = BranchDemandAllocation::where('branch_demand_id', $demand2->id)->sole();
    $this->actingAs($user)->delete(route('allocations.destroy', $draft2));

    $balancesAfter = StockBalance::orderBy('id')->get()->map(fn ($b) => [$b->id, (string) $b->on_hand_quantity, (string) $b->reserved_quantity, (string) $b->qc_hold_quantity])->all();

    // Only the initial GoodsReceipt postings exist — no new movements.
    expect(StockMovement::count())->toBe($movementsBefore)
        ->and($balancesAfter)->toBe($balancesBefore);
});
