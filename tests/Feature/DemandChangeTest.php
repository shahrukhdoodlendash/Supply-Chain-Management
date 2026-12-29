<?php

use App\Enums\AllocationStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\ChangeRequestType;
use App\Enums\DemandStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\ActivityLog;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\BranchDemandChangeRequest;
use App\Models\BranchDemandItem;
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
    $this->branch = Warehouse::create(['code' => 'DCB', 'name' => 'DC Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $this->otherBranch = Warehouse::create(['code' => 'DCO', 'name' => 'Other Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $this->whA = Warehouse::create(['code' => 'DCWA', 'name' => 'DC Source A', 'type' => WarehouseType::Central, 'is_active' => true]);
    $this->whB = Warehouse::create(['code' => 'DCWB', 'name' => 'DC Source B', 'type' => WarehouseType::Regional, 'is_active' => true]);
});

function dcUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = [], array $roles = []): User
{
    $user = User::create([
        'name' => 'DC '.uniqid(),
        'username' => 'dc-'.uniqid(),
        'email' => 'dc-'.uniqid().'@test.dev',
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

function dcItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'DC-'.$n.'-'.uniqid(),
        'name' => 'DC Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function dcPcs(): int
{
    return Unit::where('abbreviation', 'PCS')->first()->id;
}

function dcCtn(): int
{
    return Unit::where('abbreviation', 'CTN')->first()->id;
}

/**
 * @param  list<array{item?: Item, qty: float, unit_id?: int, date?: string|null, notes?: string|null}>  $lines
 */
function dcDemand(Warehouse $branch, array $lines, string $status = 'submitted'): BranchDemand
{
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();

    $demand = BranchDemand::create([
        'demand_number' => 'DEM-'.strtoupper(uniqid()),
        'warehouse_id' => $branch->id,
        'period' => now()->format('Y-m'),
        'status' => $status === 'submitted' ? DemandStatus::Submitted : DemandStatus::Draft,
        'requested_by' => $admin->id,
        'submitted_by' => $status === 'submitted' ? $admin->id : null,
        'submitted_at' => $status === 'submitted' ? now() : null,
    ]);

    foreach ($lines as $line) {
        $item = $line['item'];
        $demand->items()->create([
            'item_id' => $item->id,
            'unit_id' => $line['unit_id'] ?? dcPcs(),
            'requested_quantity' => $line['qty'],
            'required_date' => $line['date'] ?? null,
            'notes' => $line['notes'] ?? null,
        ]);
    }

    return $demand->fresh('items.item', 'items.unit');
}

function dcBin(Warehouse $warehouse, string $code): WarehouseBin
{
    static $n = 0;
    $n++;

    $zone = WarehouseZone::create([
        'warehouse_id' => $warehouse->id,
        'code' => 'DZ-'.$n.'-'.uniqid(),
        'name' => 'Zone '.$n,
        'is_active' => true,
    ]);
    $rack = WarehouseRack::create([
        'warehouse_id' => $warehouse->id,
        'warehouse_zone_id' => $zone->id,
        'code' => 'DR-'.$n.'-'.uniqid(),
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

function dcPost(int $warehouseId, int $itemId, float $qty, ?int $binId = null, ?int $batchId = null, string $bucket = StockLedgerService::BUCKET_ON_HAND, string $direction = 'in'): void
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
 * Create + submit + approve an allocation through the real routes so
 * reservations exist. Returns the approved allocation.
 */
function dcApprovedAlloc(User $allocator, User $approver, BranchDemand $demand, Warehouse $warehouse, ?int $itemId = null, ?float $qty = null): BranchDemandAllocation
{
    $itemId = $itemId ?? $demand->items->first()->item_id;
    $qty = $qty ?? (float) $demand->items->firstWhere('item_id', $itemId)->requested_quantity;
    $line = $demand->items->firstWhere('item_id', $itemId);

    test()->actingAs($allocator)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $line->id,
            'source_warehouse_id' => $warehouse->id,
            'allocated_quantity' => $qty,
        ]],
    ])->assertRedirect();

    $allocation = BranchDemandAllocation::latest('id')->firstOrFail();

    test()->actingAs($allocator)->post(route('allocations.submit', $allocation))->assertRedirect();
    test()->actingAs($approver)->post(route('allocations.approve', $allocation))->assertRedirect();

    return $allocation->fresh('lines');
}

/**
 * Build the `lines` payload for an amendment request mirroring the
 * demand's current lines, with overrides applied.
 *
 * @param  array<int, array<string, mixed>>  $overrides  keyed by demand item id
 * @param  list<array<string, mixed>>  $extra  additional new lines
 */
function dcProposedLines(BranchDemand $demand, array $overrides = [], array $extra = []): array
{
    $lines = $demand->items->map(function ($l) use ($overrides) {
        $o = $overrides[$l->id] ?? [];

        return [
            'id' => $l->id,
            'item_id' => $o['item_id'] ?? $l->item_id,
            'unit_id' => $o['unit_id'] ?? $l->unit_id,
            'requested_quantity' => $o['requested_quantity'] ?? (string) $l->requested_quantity,
            'required_date' => array_key_exists('required_date', $o) ? $o['required_date'] : ($l->required_date?->toDateString()),
            'notes' => array_key_exists('notes', $o) ? $o['notes'] : $l->notes,
        ];
    })->all();

    return array_merge($lines, $extra);
}

function dcSubmitAmendment(User $requester, BranchDemand $demand, array $lines, string $reason = 'Need change'): BranchDemandChangeRequest
{
    test()->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'amendment',
        'reason' => $reason,
        'lines' => $lines,
    ])->assertRedirect();

    return BranchDemandChangeRequest::latest('id')->firstOrFail();
}

function dcSubmitCancellation(User $requester, BranchDemand $demand, string $reason = 'No longer needed'): BranchDemandChangeRequest
{
    test()->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => $reason,
    ])->assertRedirect();

    return BranchDemandChangeRequest::latest('id')->firstOrFail();
}

function dcBalance(int $itemId, int $warehouseId): StockBalance
{
    return StockBalance::where('item_id', $itemId)->where('warehouse_id', $warehouseId)->sole();
}

// ---------------------------------------------------------------------
// Request creation
// ---------------------------------------------------------------------

test('amendment request stores immutable original and proposed snapshots', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100, 'date' => '2026-02-01']]);
    $requester = dcUser(['demand_changes.request', 'demand_changes.view'], 'branch', [$this->branch->id], ['Branch Manager']);

    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '70']]));

    expect($cr->change_number)->toStartWith('CR-')
        ->and($cr->type)->toBe(ChangeRequestType::Amendment)
        ->and($cr->status)->toBe(ChangeRequestStatus::Pending)
        ->and($cr->original_payload['lines'])->toHaveCount(1)
        ->and($cr->original_payload['lines'][0]['requested_quantity'])->toBe('100.0000')
        ->and($cr->proposed_payload['lines'][0]['requested_quantity'])->toBe('70')
        ->and($cr->proposed_payload['lines'][0]['was']['requested_quantity'])->toBe('100.0000')
        ->and($cr->requested_by)->toBe($requester->id);
});

test('cancellation request requires a reason', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);
    $requester = dcUser(['demand_changes.request']);

    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => '',
    ])->assertSessionHasErrors('reason');

    expect(BranchDemandChangeRequest::count())->toBe(0);
});

test('a second pending request for the same demand is blocked', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);
    $requester = dcUser(['demand_changes.request']);

    dcSubmitCancellation($requester, $demand);

    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'amendment',
        'reason' => 'another',
        'lines' => dcProposedLines($demand),
    ])->assertSessionHasErrors('status');
});

test('draft demands cannot receive change requests', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]], 'draft');
    $requester = dcUser(['demand_changes.request']);

    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => 'x',
    ])->assertSessionHasErrors('status');
});

test('invalid proposed item or quantity is rejected at request time', function (): void {
    $item = dcItem();
    $inactive = dcItem(['is_active' => false]);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);
    $requester = dcUser(['demand_changes.request']);

    $line = $demand->items->first();

    // Inactive item.
    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'amendment',
        'reason' => 'bad item',
        'lines' => dcProposedLines($demand, [$line->id => ['item_id' => $inactive->id]]),
    ])->assertSessionHasErrors('lines.0.item_id');

    // Non-positive quantity.
    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'amendment',
        'reason' => 'bad qty',
        'lines' => dcProposedLines($demand, [$line->id => ['requested_quantity' => '0']]),
    ])->assertSessionHasErrors();

    // Line id belonging to a different demand.
    $other = dcDemand($this->branch, [['item' => $item, 'qty' => 5]]);
    $foreignId = $other->items->first()->id;
    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'amendment',
        'reason' => 'foreign line',
        'lines' => [[
            'id' => $foreignId,
            'item_id' => $item->id,
            'unit_id' => dcPcs(),
            'requested_quantity' => '10',
        ]],
    ])->assertSessionHasErrors('lines.0.id');

    expect(BranchDemandChangeRequest::count())->toBe(0);
});

test('branch manager cannot request changes for another branch', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->otherBranch, [['item' => $item, 'qty' => 50]]);
    $manager = dcUser(['demand_changes.request'], 'branch', [$this->branch->id], ['Branch Manager']);

    $this->actingAs($manager)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => 'x',
    ])->assertForbidden();
});

// ---------------------------------------------------------------------
// Amendment — quantity reconciliation
// ---------------------------------------------------------------------

test('quantity decrease releases only the excess reservation', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 100);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    expect((float) dcBalance($item->id, $this->whA->id)->reserved_quantity)->toBe(100.0);

    $requester = dcUser(['demand_changes.request'], 'branch', [$this->branch->id], ['Branch Manager']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '70']]));

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    $balance = dcBalance($item->id, $this->whA->id);
    expect((float) $balance->on_hand_quantity)->toBe(100.0)
        ->and((float) $balance->reserved_quantity)->toBe(70.0)
        ->and($balance->availableQuantity())->toBe(30.0);

    $alloc->refresh();
    expect((float) $alloc->allocated_quantity)->toBe(100.0)   // history preserved
        ->and((float) $alloc->reserved_quantity)->toBe(70.0)
        ->and((float) $alloc->released_quantity)->toBe(30.0)
        ->and($alloc->status)->toBe(AllocationStatus::Approved);

    $demandItem = $demand->items->first()->fresh();
    expect((float) $demandItem->requested_quantity)->toBe(70.0);

    // One ReservationRelease movement referencing the allocation line.
    // The ledger stores 'out' movements as negative base quantities.
    $release = StockMovement::where('type', StockMovementType::ReservationRelease)->sole();
    expect($release->reference_id)->toBe($alloc->lines->first()->id)
        ->and((float) $release->items->sole()->base_quantity)->toBe(-30.0);

    expect(StockMovement::where('type', StockMovementType::Reservation)->count())->toBe(1);
});

test('decrease distributes release proportionally across allocations', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 60);
    dcPost($this->whB->id, $item->id, 40);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    dcApprovedAlloc($allocator, $approver, $demand, $this->whA, null, 60.0);
    dcApprovedAlloc($allocator, $approver, $demand, $this->whB, null, 40.0);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '70']]));

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    $allocA = BranchDemandAllocation::where('source_warehouse_id', $this->whA->id)->sole();
    $allocB = BranchDemandAllocation::where('source_warehouse_id', $this->whB->id)->sole();

    // 30 released proportionally: 18 from A (60%), 12 from B (40%).
    expect((float) $allocA->fresh()->reserved_quantity)->toBe(42.0)
        ->and((float) $allocA->released_quantity)->toBe(18.0)
        ->and((float) $allocB->fresh()->reserved_quantity)->toBe(28.0)
        ->and((float) $allocB->released_quantity)->toBe(12.0);

    expect((float) dcBalance($item->id, $this->whA->id)->reserved_quantity)->toBe(42.0)
        ->and((float) dcBalance($item->id, $this->whB->id)->reserved_quantity)->toBe(28.0);
});

test('quantity increase preserves reservations and reserves nothing new', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 200);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '150']]));

    $movementsBefore = StockMovement::count();
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    expect((float) $demand->items->first()->fresh()->requested_quantity)->toBe(150.0)
        ->and((float) $alloc->fresh()->reserved_quantity)->toBe(100.0)
        ->and((float) dcBalance($item->id, $this->whA->id)->reserved_quantity)->toBe(100.0)
        ->and(StockMovement::count())->toBe($movementsBefore);
});

test('removing a line releases all its reservations and cancels allocations', function (): void {
    $itemA = dcItem();
    $itemB = dcItem();
    dcPost($this->whA->id, $itemA->id, 50);
    dcPost($this->whA->id, $itemB->id, 30);
    $demand = dcDemand($this->branch, [
        ['item' => $itemA, 'qty' => 50],
        ['item' => $itemB, 'qty' => 30],
    ]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $allocA = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemA->id, 50);
    $allocB = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemB->id, 30);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);

    // Proposed state keeps only item A's line — item B's line is absent.
    $keepLine = $demand->items->firstWhere('item_id', $itemA->id);
    $lines = [[
        'id' => $keepLine->id,
        'item_id' => $keepLine->item_id,
        'unit_id' => $keepLine->unit_id,
        'requested_quantity' => (string) $keepLine->requested_quantity,
        'required_date' => $keepLine->required_date?->toDateString(),
        'notes' => $keepLine->notes,
    ]];
    $cr = dcSubmitAmendment($requester, $demand, $lines);

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    expect($demand->items()->count())->toBe(1)
        ->and($demand->items()->sole()->item_id)->toBe($itemA->id);

    expect($allocA->fresh()->status)->toBe(AllocationStatus::Approved)
        ->and((float) $allocA->fresh()->reserved_quantity)->toBe(50.0)
        ->and($allocB->fresh()->status)->toBe(AllocationStatus::Cancelled)
        ->and((float) $allocB->fresh()->reserved_quantity)->toBe(0.0);

    $balanceB = dcBalance($itemB->id, $this->whA->id);
    expect((float) $balanceB->on_hand_quantity)->toBe(30.0)
        ->and((float) $balanceB->reserved_quantity)->toBe(0.0);

    // Historical allocation lines and movements preserved.
    expect($allocB->lines()->count())->toBeGreaterThan(0)
        ->and(StockMovement::where('type', StockMovementType::Reservation)->count())->toBe(2)
        ->and(StockMovement::where('type', StockMovementType::ReservationRelease)->count())->toBe(1);
});

test('changing item identity releases old reservations without transferring them', function (): void {
    $oldItem = dcItem();
    $newItem = dcItem();
    dcPost($this->whA->id, $oldItem->id, 50);
    $demand = dcDemand($this->branch, [['item' => $oldItem, 'qty' => 50]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $oldItem->id, 50);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['item_id' => $newItem->id]]));

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    $demandLine = $demand->items->first()->fresh();
    expect($demandLine->item_id)->toBe($newItem->id);

    // Old item's reservation fully released; allocation cancelled.
    expect($alloc->fresh()->status)->toBe(AllocationStatus::Cancelled)
        ->and((float) dcBalance($oldItem->id, $this->whA->id)->reserved_quantity)->toBe(0.0)
        ->and((float) dcBalance($oldItem->id, $this->whA->id)->on_hand_quantity)->toBe(50.0);

    // New item has no reservation and no allocation.
    expect(StockBalance::where('item_id', $newItem->id)->count())->toBe(0)
        ->and(BranchDemandAllocation::where('branch_demand_item_id', $demandLine->id)->where('status', '!=', AllocationStatus::Cancelled)->count())->toBe(0);
});

test('date and notes only changes create no stock movements', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 50);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => [
        'required_date' => '2027-01-15',
        'notes' => 'Updated notes',
    ]]));

    $movementsBefore = StockMovement::count();
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    $fresh = $demand->items->first()->fresh();
    expect($fresh->required_date->toDateString())->toBe('2027-01-15')
        ->and($fresh->notes)->toBe('Updated notes')
        ->and(StockMovement::count())->toBe($movementsBefore)
        ->and((float) $alloc->fresh()->reserved_quantity)->toBe(50.0)
        ->and($alloc->fresh()->status)->toBe(AllocationStatus::Approved);
});

test('new lines can be added by amendment and stay unallocated', function (): void {
    $itemA = dcItem();
    $itemB = dcItem();
    $demand = dcDemand($this->branch, [['item' => $itemA, 'qty' => 50]]);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [], [[
        'item_id' => $itemB->id,
        'unit_id' => dcPcs(),
        'requested_quantity' => '25',
    ]]));

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    expect($demand->items()->count())->toBe(2)
        ->and($demand->items()->where('item_id', $itemB->id)->sole()->requested_quantity)->toBe('25.0000');
});

// ---------------------------------------------------------------------
// Cancellation
// ---------------------------------------------------------------------

test('cancellation releases all reservations and cancels the demand', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 100);
    dcPost($this->whB->id, $item->id, 50);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, null, 80.0);

    // Pending allocation for the remaining 20 against warehouse B.
    test()->actingAs($allocator)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $demand->items->first()->id,
            'source_warehouse_id' => $this->whB->id,
            'allocated_quantity' => 20,
        ]],
    ]);
    $pending = BranchDemandAllocation::where('source_warehouse_id', $this->whB->id)->sole();
    test()->actingAs($allocator)->post(route('allocations.submit', $pending));

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $cr = dcSubmitCancellation($requester, $demand);

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    $balance = dcBalance($item->id, $this->whA->id);
    expect($demand->fresh()->status)->toBe(DemandStatus::Cancelled)
        ->and((float) $balance->on_hand_quantity)->toBe(100.0)
        ->and((float) $balance->reserved_quantity)->toBe(0.0)
        ->and($alloc->fresh()->status)->toBe(AllocationStatus::Cancelled)
        ->and((float) $alloc->fresh()->reserved_quantity)->toBe(0.0)
        ->and((float) $alloc->fresh()->released_quantity)->toBe(80.0)
        ->and($pending->fresh()->status)->toBe(AllocationStatus::Cancelled);

    expect(StockMovement::where('type', StockMovementType::ReservationRelease)->count())->toBe(1);
    expect($cr->fresh()->status)->toBe(ChangeRequestStatus::Approved)
        ->and($cr->fresh()->reviewed_by)->toBe($reviewer->id);
});

test('cancellation is blocked when downstream activity exists', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 100);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 80]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    // Simulate future picking activity via the persisted counter.
    $alloc->update(['picked_quantity' => 10]);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $cr = dcSubmitCancellation($requester, $demand);

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertSessionHasErrors('status');

    // Nothing changed: reservation intact, demand still submitted.
    expect($demand->fresh()->status)->toBe(DemandStatus::Submitted)
        ->and((float) dcBalance($item->id, $this->whA->id)->reserved_quantity)->toBe(80.0)
        ->and($alloc->fresh()->status)->toBe(AllocationStatus::Approved)
        ->and($cr->fresh()->status)->toBe(ChangeRequestStatus::Pending)
        ->and(StockMovement::where('type', StockMovementType::ReservationRelease)->count())->toBe(0);
});

test('a cancelled demand cannot be cancelled again', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);
    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);

    $cr1 = dcSubmitCancellation($requester, $demand);
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr1))->assertRedirect();
    expect($demand->fresh()->status)->toBe(DemandStatus::Cancelled);

    // New request rejected — demand no longer submitted.
    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => 'again',
    ])->assertSessionHasErrors('status');
});

// ---------------------------------------------------------------------
// Review lifecycle, atomicity, authorization
// ---------------------------------------------------------------------

test('approved and rejected requests are immutable', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);
    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve', 'demand_changes.reject']);

    $cr = dcSubmitCancellation($requester, $demand);
    $this->actingAs($reviewer)->post(route('demand-changes.reject', $cr), ['review_notes' => 'not justified'])->assertRedirect();
    expect($cr->fresh()->status)->toBe(ChangeRequestStatus::Rejected)
        ->and($cr->fresh()->review_notes)->toBe('not justified');

    // Cannot approve or reject again.
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertSessionHasErrors('status');
    $this->actingAs($reviewer)->post(route('demand-changes.reject', $cr))->assertSessionHasErrors('status');

    // Demand untouched.
    expect($demand->fresh()->status)->toBe(DemandStatus::Submitted);
});

test('amendment approval fails when the demand drifted since the request', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100]]);
    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '70']]));

    // Simulate out-of-band change after the snapshot.
    $line->update(['requested_quantity' => 90]);

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertSessionHasErrors('status');

    expect($cr->fresh()->status)->toBe(ChangeRequestStatus::Pending)
        ->and((float) $line->fresh()->requested_quantity)->toBe(90.0);
});

test('failed amendment approval leaves no partial changes', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 100);
    $demand = dcDemand($this->branch, [
        ['item' => $item, 'qty' => 100],
        ['item' => dcItem(), 'qty' => 50],
    ]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);

    // Keep line 1 at 100, remove line 2 — but line 2's item is inactive
    // at approval? No: drift instead — change line 1 qty out of band.
    $line1 = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line1->id => ['requested_quantity' => '70']]));
    $line1->update(['notes' => 'drifted']);

    $movementsBefore = StockMovement::count();
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertSessionHasErrors('status');

    expect(StockMovement::count())->toBe($movementsBefore)
        ->and((float) dcBalance($item->id, $this->whA->id)->reserved_quantity)->toBe(100.0)
        ->and($demand->items()->count())->toBe(2);
});

test('scm and warehouse manager can review; branch manager cannot approve own request', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);

    $branchManager = dcUser(['demand_changes.request', 'demand_changes.view'], 'branch', [$this->branch->id], ['Branch Manager']);
    $cr = dcSubmitCancellation($branchManager, $demand);

    // Branch Manager lacks approve/reject permissions entirely.
    $this->actingAs($branchManager)->post(route('demand-changes.approve', $cr))->assertForbidden();
    $this->actingAs($branchManager)->post(route('demand-changes.reject', $cr))->assertForbidden();

    // Warehouse Officer cannot review either.
    $officer = dcUser([], 'organization', [], ['Warehouse Officer']);
    $this->actingAs($officer)->post(route('demand-changes.approve', $cr))->assertForbidden();

    // SCM approves.
    $scm = dcUser([], 'organization', [], ['Supply Chain Manager']);
    $this->actingAs($scm)->post(route('demand-changes.approve', $cr))->assertRedirect();
    expect($cr->fresh()->status)->toBe(ChangeRequestStatus::Approved)
        ->and($demand->fresh()->status)->toBe(DemandStatus::Cancelled);
});

test('warehouse manager role can approve change requests', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 50]]);
    $requester = dcUser(['demand_changes.request']);
    $cr = dcSubmitCancellation($requester, $demand);

    $whManager = dcUser([], 'organization', [], ['Warehouse Manager']);
    $this->actingAs($whManager)->post(route('demand-changes.approve', $cr))->assertRedirect();
    expect($cr->fresh()->status)->toBe(ChangeRequestStatus::Approved);
});

test('branch-scoped user cannot view or review another branch\'s request', function (): void {
    $item = dcItem();
    $demand = dcDemand($this->otherBranch, [['item' => $item, 'qty' => 50]]);
    $outsider = dcUser(['demand_changes.view', 'demand_changes.request'], 'branch', [$this->branch->id], ['Branch Manager']);

    $requester = dcUser(['demand_changes.request']);
    $cr = dcSubmitCancellation($requester, $demand);

    $this->actingAs($outsider)->get(route('demand-changes.show', $cr))->assertForbidden();
    $this->actingAs($outsider)->post(route('demand-changes.approve', $cr))->assertForbidden();
});

test('change requests and releases are activity logged', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 100);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '60']]));

    expect(ActivityLog::where('action', 'request_amendment')->exists())->toBeTrue();

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    expect(ActivityLog::where('action', 'approve')->where('subject_id', $cr->id)->exists())->toBeTrue();
});

test('release movements reference the exact allocation line in base units', function (): void {
    $item = dcItem(['purchase_unit_id' => dcCtn(), 'purchase_conversion_factor' => 10]);
    dcPost($this->whA->id, $item->id, 100);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 10, 'unit_id' => dcCtn()]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '6']]));

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    // 10 CTN → 6 CTN releases 4 CTN = 40 base units (stored negative for 'out').
    $release = StockMovement::where('type', StockMovementType::ReservationRelease)->sole();
    expect($release->reference_id)->toBe($alloc->lines->first()->id)
        ->and((float) $release->items->sole()->base_quantity)->toBe(-40.0);

    $balance = dcBalance($item->id, $this->whA->id);
    expect((float) $balance->reserved_quantity)->toBe(60.0)
        ->and($balance->availableQuantity())->toBe(40.0);
});

// ---------------------------------------------------------------------
// Historical relationship integrity (soft-deleted demand items)
// ---------------------------------------------------------------------

test('removed demand line preserves allocation history and item identity', function (): void {
    $itemA = dcItem();
    $itemB = dcItem();
    dcPost($this->whA->id, $itemA->id, 50);
    dcPost($this->whA->id, $itemB->id, 30);
    $demand = dcDemand($this->branch, [
        ['item' => $itemA, 'qty' => 50],
        ['item' => $itemB, 'qty' => 30],
    ]);

    $allocator = dcUser(['allocations.create', 'allocations.submit', 'allocations.view']);
    $approver = dcUser(['allocations.approve']);
    $allocA = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemA->id, 50);
    $allocB = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemB->id, 30);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $keepLine = $demand->items->firstWhere('item_id', $itemA->id);
    $cr = dcSubmitAmendment($requester, $demand, [[
        'id' => $keepLine->id,
        'item_id' => $keepLine->item_id,
        'unit_id' => $keepLine->unit_id,
        'requested_quantity' => (string) $keepLine->requested_quantity,
        'required_date' => null,
        'notes' => null,
    ]]);
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    // Normal relationship excludes the removed line; withTrashed sees it.
    expect($demand->items()->count())->toBe(1)
        ->and(BranchDemandItem::withTrashed()->where('branch_demand_id', $demand->id)->count())->toBe(2);

    // Historical allocation still resolves its original demand item.
    $allocB->refresh();
    expect($allocB->demandItem)->not->toBeNull()
        ->and($allocB->demandItem->item_id)->toBe($itemB->id)
        ->and($allocB->demandItem->trashed())->toBeTrue()
        ->and($allocB->item_id)->toBe($itemB->id) // header snapshot
        ->and($allocB->revision)->toBe(1);

    // Allocation detail page still displays the removed item's identity.
    $this->actingAs($allocator)->get(route('allocations.show', $allocB))
        ->assertOk()
        ->assertSee($itemB->sku);

    // Allocation lines and both movement types remain intact.
    expect($allocB->lines()->count())->toBeGreaterThan(0)
        ->and(StockMovement::where('type', StockMovementType::Reservation)->count())->toBe(2)
        ->and(StockMovement::where('type', StockMovementType::ReservationRelease)->count())->toBe(1);

    // The kept line's allocation is untouched.
    expect($allocA->fresh()->status)->toBe(AllocationStatus::Approved)
        ->and((float) $allocA->fresh()->reserved_quantity)->toBe(50.0);
});

test('item replacement keeps old item allocation history accessible', function (): void {
    $oldItem = dcItem();
    $newItem = dcItem();
    dcPost($this->whA->id, $oldItem->id, 50);
    $demand = dcDemand($this->branch, [['item' => $oldItem, 'qty' => 50]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit', 'allocations.view']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $oldItem->id, 50);

    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['item_id' => $newItem->id]]));
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    // The demand line now points at the new item, but the cancelled
    // allocation must still show the OLD item via its snapshot.
    expect($demand->items->first()->fresh()->item_id)->toBe($newItem->id)
        ->and($alloc->fresh()->item_id)->toBe($oldItem->id)
        ->and($alloc->fresh()->item?->sku)->toBe($oldItem->sku)
        ->and($alloc->lines->first()->item_id)->toBe($oldItem->id);

    $this->actingAs($allocator)->get(route('allocations.show', $alloc))
        ->assertOk()
        ->assertSee($oldItem->sku);
});

test('soft-deleted demand items do not interfere with new allocations', function (): void {
    $itemA = dcItem();
    $itemB = dcItem();
    dcPost($this->whA->id, $itemA->id, 50);
    dcPost($this->whA->id, $itemB->id, 50);
    $demand = dcDemand($this->branch, [
        ['item' => $itemA, 'qty' => 50],
        ['item' => $itemB, 'qty' => 50],
    ]);

    $allocator = dcUser(['allocations.create', 'allocations.submit', 'allocations.view']);
    $approver = dcUser(['allocations.approve']);
    dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemA->id, 50);

    // Remove line A via amendment.
    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $keepLine = $demand->items->firstWhere('item_id', $itemB->id);
    $cr = dcSubmitAmendment($requester, $demand, [[
        'id' => $keepLine->id,
        'item_id' => $keepLine->item_id,
        'unit_id' => $keepLine->unit_id,
        'requested_quantity' => (string) $keepLine->requested_quantity,
    ]]);
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    // New allocation against the surviving line works and gets revision 1
    // for ITS demand item (the removed line's revision history is separate).
    $allocB = dcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemB->id, 50);
    expect($allocB->revision)->toBe(1)
        ->and($allocB->item_id)->toBe($itemB->id);

    // The removed line cannot be targeted — it is absent from demand items.
    $removedLineId = BranchDemandItem::withTrashed()
        ->where('branch_demand_id', $demand->id)->where('item_id', $itemA->id)->sole()->id;

    $this->actingAs($allocator)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $removedLineId,
            'source_warehouse_id' => $this->whA->id,
            'allocated_quantity' => 10,
        ]],
    ])->assertSessionHasErrors();
});

test('historical allocations remain distinguishable from active lines', function (): void {
    $item = dcItem();
    dcPost($this->whA->id, $item->id, 100);
    $demand = dcDemand($this->branch, [['item' => $item, 'qty' => 100]]);

    $allocator = dcUser(['allocations.create', 'allocations.submit', 'allocations.view']);
    $approver = dcUser(['allocations.approve']);
    $alloc = dcApprovedAlloc($allocator, $approver, $demand, $this->whA);

    // Amend down to 60: partial release keeps the allocation approved.
    $requester = dcUser(['demand_changes.request']);
    $reviewer = dcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = dcSubmitAmendment($requester, $demand, dcProposedLines($demand, [$line->id => ['requested_quantity' => '60']]));
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    // Active view: allocation approved with reduced held qty; history
    // counters still show the original allocation and cumulative release.
    $alloc->refresh();
    expect($alloc->status)->toBe(AllocationStatus::Approved)
        ->and((float) $alloc->allocated_quantity)->toBe(100.0)
        ->and((float) $alloc->reserved_quantity)->toBe(60.0)
        ->and((float) $alloc->released_quantity)->toBe(40.0)
        ->and($alloc->item_id)->toBe($item->id);
});
