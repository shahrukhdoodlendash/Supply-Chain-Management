<?php

use App\Enums\AllocationStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\DemandStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\BranchDemandAllocationLine;
use App\Models\BranchDemandChangeRequest;
use App\Models\BranchDemandItem;
use App\Models\DemandTemplate;
use App\Models\DemandTemplateItem;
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
use App\Services\BranchDemandService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->branch = Warehouse::create(['code' => 'LCB', 'name' => 'LC Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $this->whA = Warehouse::create(['code' => 'LCWA', 'name' => 'LC Source A', 'type' => WarehouseType::Central, 'is_active' => true]);
    $this->whB = Warehouse::create(['code' => 'LCWB', 'name' => 'LC Source B', 'type' => WarehouseType::Regional, 'is_active' => true]);
});

function lcUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = [], array $roles = []): User
{
    $user = User::create([
        'name' => 'LC '.uniqid(),
        'username' => 'lc-'.uniqid(),
        'email' => 'lc-'.uniqid().'@test.dev',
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

function lcItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'LC-'.$n.'-'.uniqid(),
        'name' => 'LC Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function lcPcs(): int
{
    return Unit::where('abbreviation', 'PCS')->first()->id;
}

function lcTemplate(Item $item, float $qty = 10): DemandTemplate
{
    $template = DemandTemplate::create([
        'name' => 'LC Template '.uniqid(),
        'is_active' => true,
        'created_by' => User::where('email', 'admin@gmail.com')->first()->id,
    ]);

    DemandTemplateItem::create([
        'demand_template_id' => $template->id,
        'item_id' => $item->id,
        'unit_id' => lcPcs(),
        'quantity' => $qty,
    ]);

    return $template;
}

/**
 * Create + submit a demand through BranchDemandService.
 *
 * @param  list<array{item: Item, qty: float, unit_id?: int}>  $lines
 */
function lcDemand(Warehouse $branch, array $lines, ?DemandTemplate $template = null): BranchDemand
{
    $user = User::where('email', 'admin@gmail.com')->firstOrFail();
    $service = app(BranchDemandService::class);

    $demand = $service->createDraft($user, [
        'warehouse_id' => $branch->id,
        'demand_template_id' => $template?->id,
        'period' => now()->format('Y-m'),
        'lines' => array_map(fn ($l) => [
            'item_id' => $l['item']->id,
            'unit_id' => $l['unit_id'] ?? lcPcs(),
            'requested_quantity' => $l['qty'],
        ], $lines),
    ]);

    return $service->submit($demand, $user)->fresh('items');
}

function lcBin(Warehouse $warehouse, string $code): WarehouseBin
{
    static $n = 0;
    $n++;

    $zone = WarehouseZone::create([
        'warehouse_id' => $warehouse->id,
        'code' => 'LZ-'.$n.'-'.uniqid(),
        'name' => 'Zone '.$n,
        'is_active' => true,
    ]);
    $rack = WarehouseRack::create([
        'warehouse_id' => $warehouse->id,
        'warehouse_zone_id' => $zone->id,
        'code' => 'LR-'.$n.'-'.uniqid(),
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

function lcPost(int $warehouseId, int $itemId, float $qty, ?int $binId = null, ?int $batchId = null): void
{
    app(StockLedgerService::class)->record(
        StockMovementType::GoodsReceipt,
        $warehouseId,
        [[
            'item_id' => $itemId,
            'quantity' => $qty,
            'bucket' => StockLedgerService::BUCKET_ON_HAND,
            'direction' => 'in',
            'warehouse_bin_id' => $binId,
            'inventory_batch_id' => $batchId,
        ]],
        null,
        null,
        null,
    );
}

/**
 * Full allocate → submit → approve cycle through the real routes.
 */
function lcApprovedAlloc(User $allocator, User $approver, BranchDemand $demand, Warehouse $warehouse, int $itemId, float $qty): BranchDemandAllocation
{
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

function lcProposed(BranchDemand $demand, array $overrides = [], array $dropIds = [], array $extra = []): array
{
    $lines = $demand->items
        ->reject(fn ($l) => in_array($l->id, $dropIds, true))
        ->map(function ($l) use ($overrides) {
            $o = $overrides[$l->id] ?? [];

            return [
                'id' => $l->id,
                'item_id' => $o['item_id'] ?? $l->item_id,
                'unit_id' => $o['unit_id'] ?? $l->unit_id,
                'requested_quantity' => $o['requested_quantity'] ?? (string) $l->requested_quantity,
                'required_date' => $o['required_date'] ?? $l->required_date?->toDateString(),
                'notes' => array_key_exists('notes', $o) ? $o['notes'] : $l->notes,
            ];
        })->values()->all();

    return array_merge($lines, $extra);
}

function lcAmendment(User $requester, BranchDemand $demand, array $lines): BranchDemandChangeRequest
{
    test()->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'amendment',
        'reason' => 'Lifecycle test amendment',
        'lines' => $lines,
    ])->assertRedirect();

    return BranchDemandChangeRequest::latest('id')->firstOrFail();
}

function lcBalance(int $itemId, int $warehouseId): StockBalance
{
    return StockBalance::where('item_id', $itemId)->where('warehouse_id', $warehouseId)->sole();
}

/**
 * Per-line reconciliation: for fully processed allocation lines,
 * base allocated == base reserved + base released.
 */
function lcAssertLineInvariant(BranchDemandAllocation $allocation): void
{
    foreach ($allocation->lines as $line) {
        $line->refresh();
        $allocated = (float) $line->base_quantity;
        $held = (float) $line->reserved_quantity + (float) $line->released_quantity;

        // released_quantity accumulates; reserved is current holding.
        // allocated(base) == reserved(current) + released(cumulative) + consumed/picked (0 in 5b).
        expect(abs($allocated - $held))->toBeLessThan(0.0001,
            "Line {$line->id}: base {$allocated} != reserved+released {$held}");
    }
}

// ---------------------------------------------------------------------
// End-to-end lifecycle
// ---------------------------------------------------------------------

test('full lifecycle: template to demand to reservation to amendment reconciliation', function (): void {
    $itemA = lcItem();
    $itemB = lcItem();
    $template = lcTemplate($itemA);

    // Template → demand → submit (real service path).
    $demand = lcDemand($this->branch, [
        ['item' => $itemA, 'qty' => 100],
        ['item' => $itemB, 'qty' => 50],
    ], $template);

    expect($demand->demand_template_id)->toBe($template->id)
        ->and($demand->status)->toBe(DemandStatus::Submitted)
        ->and($demand->demand_number)->toStartWith('DEM-');

    // Stock across two bins for item A (multi-row split).
    $binA1 = lcBin($this->whA, 'A1');
    $binA2 = lcBin($this->whA, 'A2');
    lcPost($this->whA->id, $itemA->id, 60, $binA1->id);
    lcPost($this->whA->id, $itemA->id, 60, $binA2->id);
    lcPost($this->whA->id, $itemB->id, 50);

    $allocator = lcUser(['allocations.create', 'allocations.submit', 'allocations.view']);
    $approver = lcUser(['allocations.approve']);

    $allocA = lcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemA->id, 100);
    $allocB = lcApprovedAlloc($allocator, $approver, $demand, $this->whA, $itemB->id, 50);

    expect($allocA->allocation_number)->toMatch('/^AL-\d+$/')
        ->and($allocA->lines)->toHaveCount(2) // split across two balance rows
        ->and($allocA->status)->toBe(AllocationStatus::Approved);

    // Reservation state: on_hand untouched, reserved rose, available fell.
    // itemA spans two balance rows (two bins) — aggregate.
    $rowsA = StockBalance::where('item_id', $itemA->id)->where('warehouse_id', $this->whA->id)->get();
    $balB = lcBalance($itemB->id, $this->whA->id);
    expect((float) $rowsA->sum('on_hand_quantity'))->toBe(120.0)
        ->and((float) $rowsA->sum('reserved_quantity'))->toBe(100.0)
        ->and((float) $rowsA->sum(fn ($b) => $b->availableQuantity()))->toBe(20.0)
        ->and((float) $balB->reserved_quantity)->toBe(50.0);

    expect(StockMovement::where('type', StockMovementType::Reservation)->count())->toBe(3); // 2 lines A + 1 line B
    lcAssertLineInvariant($allocA);
    lcAssertLineInvariant($allocB);

    // Amendment: A 100→70 (release 30), B removed entirely.
    $requester = lcUser(['demand_changes.request'], 'branch', [$this->branch->id], ['Branch Manager']);
    $reviewer = lcUser(['demand_changes.approve']);
    $lineA = $demand->items->firstWhere('item_id', $itemA->id);
    $lineB = $demand->items->firstWhere('item_id', $itemB->id);

    $cr = lcAmendment($requester, $demand, lcProposed($demand, [
        $lineA->id => ['requested_quantity' => '70'],
    ], [$lineB->id]));
    expect($cr->change_number)->toMatch('/^CR-\d+$/')
        ->and($cr->status)->toBe(ChangeRequestStatus::Pending);

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    // Post-amendment reconciliation.
    $allocA->refresh();
    $allocB->refresh();
    $rowsA = StockBalance::where('item_id', $itemA->id)->where('warehouse_id', $this->whA->id)->get();
    $balB->refresh();

    expect((float) $rowsA->sum('on_hand_quantity'))->toBe(120.0)
        ->and((float) $rowsA->sum('reserved_quantity'))->toBe(70.0)
        ->and((float) $rowsA->sum(fn ($b) => $b->availableQuantity()))->toBe(50.0)
        ->and((float) $balB->on_hand_quantity)->toBe(50.0)
        ->and((float) $balB->reserved_quantity)->toBe(0.0);

    expect($allocA->status)->toBe(AllocationStatus::Approved)
        ->and((float) $allocA->allocated_quantity)->toBe(100.0) // history preserved
        ->and((float) $allocA->reserved_quantity)->toBe(70.0)
        ->and((float) $allocA->released_quantity)->toBe(30.0)
        ->and($allocB->status)->toBe(AllocationStatus::Cancelled)
        ->and((float) $allocB->reserved_quantity)->toBe(0.0);

    // Demand now has one active line; removed line is soft-deleted.
    expect($demand->items()->count())->toBe(1)
        ->and($demand->items()->sole()->item_id)->toBe($itemA->id)
        ->and(BranchDemandItem::withTrashed()->where('id', $lineB->id)->sole()->trashed())->toBeTrue();

    // Line-level invariant holds after partial + full release.
    lcAssertLineInvariant($allocA);
    lcAssertLineInvariant($allocB);

    // Every release references an allocation line; counts reconcile.
    $releases = StockMovement::where('type', StockMovementType::ReservationRelease)->get();
    expect($releases)->not->toBeEmpty();
    $expectedMorph = (new BranchDemandAllocationLine)->getMorphClass();
    foreach ($releases as $release) {
        expect($release->reference_type)->toBe($expectedMorph);
    }
    expect(StockMovement::where('type', StockMovementType::ReservationRelease)->count())->toBe(2); // B's 1 line + A's touched lines... see below
});

test('cancellation lifecycle releases everything and cancels the demand', function (): void {
    $item = lcItem();
    lcPost($this->whA->id, $item->id, 100);
    lcPost($this->whB->id, $item->id, 50);
    $demand = lcDemand($this->branch, [['item' => $item, 'qty' => 120]]);

    $allocator = lcUser(['allocations.create', 'allocations.submit']);
    $approver = lcUser(['allocations.approve']);
    $allocA = lcApprovedAlloc($allocator, $approver, $demand, $this->whA, $item->id, 100);
    $allocB = lcApprovedAlloc($allocator, $approver, $demand, $this->whB, $item->id, 20);

    $requester = lcUser(['demand_changes.request']);
    $reviewer = lcUser(['demand_changes.approve']);

    test()->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => 'Branch closed',
    ])->assertRedirect();
    $cr = BranchDemandChangeRequest::sole();

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();

    expect($demand->fresh()->status)->toBe(DemandStatus::Cancelled)
        ->and($allocA->fresh()->status)->toBe(AllocationStatus::Cancelled)
        ->and($allocB->fresh()->status)->toBe(AllocationStatus::Cancelled);

    foreach ([$this->whA->id, $this->whB->id] as $whId) {
        $balance = StockBalance::where('item_id', $item->id)->where('warehouse_id', $whId)->sole();
        expect((float) $balance->on_hand_quantity)->toBe($whId === $this->whA->id ? 100.0 : 50.0)
            ->and((float) $balance->reserved_quantity)->toBe(0.0);
    }

    lcAssertLineInvariant($allocA);
    lcAssertLineInvariant($allocB);
});

// ---------------------------------------------------------------------
// Cancelled-demand guards
// ---------------------------------------------------------------------

test('cancelled demand rejects new allocations and change requests', function (): void {
    $item = lcItem();
    lcPost($this->whA->id, $item->id, 100);
    $demand = lcDemand($this->branch, [['item' => $item, 'qty' => 50]]);

    $allocator = lcUser(['allocations.create', 'allocations.submit']);
    $approver = lcUser(['allocations.approve']);
    lcApprovedAlloc($allocator, $approver, $demand, $this->whA, $item->id, 50);

    $requester = lcUser(['demand_changes.request']);
    $reviewer = lcUser(['demand_changes.approve']);
    test()->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => 'x',
    ]);
    $cr = BranchDemandChangeRequest::sole();
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();
    expect($demand->fresh()->status)->toBe(DemandStatus::Cancelled);

    // New allocation blocked.
    $this->actingAs($allocator)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $demand->items->first()->id,
            'source_warehouse_id' => $this->whA->id,
            'allocated_quantity' => 10,
        ]],
    ])->assertSessionHasErrors('status');

    // New change request blocked.
    $this->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'amendment',
        'reason' => 'x',
        'lines' => lcProposed($demand->fresh('items')),
    ])->assertSessionHasErrors('status');

    // Demand submit/edit endpoints unaffected (already non-draft).
    expect($demand->fresh()->status)->toBe(DemandStatus::Cancelled);
});

// ---------------------------------------------------------------------
// Invariants & edge cases
// ---------------------------------------------------------------------

test('draft and pending allocations hold no stock', function (): void {
    $item = lcItem();
    lcPost($this->whA->id, $item->id, 100);
    $demand = lcDemand($this->branch, [['item' => $item, 'qty' => 50]]);

    $allocator = lcUser(['allocations.create', 'allocations.submit']);
    $line = $demand->items->first();

    test()->actingAs($allocator)->post(route('allocations.store'), [
        'branch_demand_id' => $demand->id,
        'allocations' => [[
            'branch_demand_item_id' => $line->id,
            'source_warehouse_id' => $this->whA->id,
            'allocated_quantity' => 50,
        ]],
    ]);
    $draft = BranchDemandAllocation::sole();

    test()->actingAs($allocator)->post(route('allocations.submit', $draft));
    $draft->refresh();

    $balance = lcBalance($item->id, $this->whA->id);
    expect((float) $balance->reserved_quantity)->toBe(0.0)
        ->and(StockMovement::where('type', StockMovementType::Reservation)->count())->toBe(0)
        ->and((float) $draft->reserved_quantity)->toBe(0.0);
});

test('document numbers are sequential per type and unique', function (): void {
    $item = lcItem();
    lcPost($this->whA->id, $item->id, 200);
    $demand = lcDemand($this->branch, [['item' => $item, 'qty' => 100]]);

    $allocator = lcUser(['allocations.create', 'allocations.submit']);
    $approver = lcUser(['allocations.approve']);
    lcApprovedAlloc($allocator, $approver, $demand, $this->whA, $item->id, 50);

    $requester = lcUser(['demand_changes.request']);
    test()->actingAs($requester)->post(route('demand-changes.store'), [
        'branch_demand_id' => $demand->id,
        'type' => 'cancellation',
        'reason' => 'x',
    ]);

    $alloc = BranchDemandAllocation::sole();
    $cr = BranchDemandChangeRequest::sole();

    expect($alloc->allocation_number)->toBe('AL-00001')
        ->and($cr->change_number)->toBe('CR-00001');
});

test('rejected change request leaves demand and inventory untouched', function (): void {
    $item = lcItem();
    lcPost($this->whA->id, $item->id, 100);
    $demand = lcDemand($this->branch, [['item' => $item, 'qty' => 80]]);

    $allocator = lcUser(['allocations.create', 'allocations.submit']);
    $approver = lcUser(['allocations.approve']);
    $alloc = lcApprovedAlloc($allocator, $approver, $demand, $this->whA, $item->id, 80);

    $requester = lcUser(['demand_changes.request']);
    $reviewer = lcUser(['demand_changes.reject']);
    $line = $demand->items->first();
    $cr = lcAmendment($requester, $demand, lcProposed($demand, [$line->id => ['requested_quantity' => '10']]));

    $movementsBefore = StockMovement::count();
    $this->actingAs($reviewer)->post(route('demand-changes.reject', $cr), ['review_notes' => 'too aggressive'])->assertRedirect();

    expect($cr->fresh()->status)->toBe(ChangeRequestStatus::Rejected)
        ->and((float) $demand->items->first()->fresh()->requested_quantity)->toBe(80.0)
        ->and((float) $alloc->fresh()->reserved_quantity)->toBe(80.0)
        ->and((float) lcBalance($item->id, $this->whA->id)->reserved_quantity)->toBe(80.0)
        ->and(StockMovement::count())->toBe($movementsBefore);
});

test('amendment cannot be approved twice and snapshots stay immutable', function (): void {
    $item = lcItem();
    lcPost($this->whA->id, $item->id, 100);
    $demand = lcDemand($this->branch, [['item' => $item, 'qty' => 80]]);

    $requester = lcUser(['demand_changes.request']);
    $reviewer = lcUser(['demand_changes.approve']);
    $line = $demand->items->first();
    $cr = lcAmendment($requester, $demand, lcProposed($demand, [$line->id => ['requested_quantity' => '60']]));

    $original = $cr->original_payload;
    $proposed = $cr->proposed_payload;

    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertRedirect();
    $this->actingAs($reviewer)->post(route('demand-changes.approve', $cr))->assertSessionHasErrors('status');

    $cr->refresh();
    expect($cr->status)->toBe(ChangeRequestStatus::Approved)
        ->and($cr->original_payload)->toBe($original)
        ->and($cr->proposed_payload)->toBe($proposed);
});

test('multi-warehouse partial allocation reconciles per warehouse', function (): void {
    $item = lcItem();
    lcPost($this->whA->id, $item->id, 60);
    lcPost($this->whB->id, $item->id, 40);
    $demand = lcDemand($this->branch, [['item' => $item, 'qty' => 80]]);

    $allocator = lcUser(['allocations.create', 'allocations.submit']);
    $approver = lcUser(['allocations.approve']);
    lcApprovedAlloc($allocator, $approver, $demand, $this->whA, $item->id, 50);
    lcApprovedAlloc($allocator, $approver, $demand, $this->whB, $item->id, 30);

    // 80 requested, 80 allocated across two warehouses.
    expect(BranchDemandAllocation::where('branch_demand_id', $demand->id)->count())->toBe(2)
        ->and((float) lcBalance($item->id, $this->whA->id)->reserved_quantity)->toBe(50.0)
        ->and((float) lcBalance($item->id, $this->whB->id)->reserved_quantity)->toBe(30.0)
        ->and((float) lcBalance($item->id, $this->whA->id)->on_hand_quantity)->toBe(60.0)
        ->and((float) lcBalance($item->id, $this->whB->id)->on_hand_quantity)->toBe(40.0);
});
