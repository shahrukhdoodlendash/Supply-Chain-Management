<?php

use App\Enums\AccessScope;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovementItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseZone;
use App\Services\StockLedgerService;
use App\Services\TransferService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->warehouse = Warehouse::create([
        'code' => 'WH-FND',
        'name' => 'Foundation Warehouse',
        'type' => WarehouseType::Central,
        'is_active' => true,
    ]);
});

function fndItem(array $overrides = []): Item
{
    static $sku = 0;
    $sku++;

    return Item::create(array_merge([
        'sku' => 'FND-'.$sku.'-'.uniqid(),
        'name' => 'Foundation Item '.$sku,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function fndUser(AccessScope $scope, array $warehouseIds = [], array $roleNames = ['Viewer']): User
{
    $user = User::create([
        'name' => 'Scoped '.uniqid(),
        'username' => 'scoped-'.uniqid(),
        'email' => 'scoped-'.uniqid().'@test.dev',
        'password' => bcrypt('password'),
        'access_scope' => $scope->value,
        'is_active' => true,
    ]);
    $user->syncRoles($roleNames);
    $user->warehouses()->sync($warehouseIds);

    return $user;
}

// ---------------------------------------------------------------------
// Fix A — stock_balances uniqueness
// ---------------------------------------------------------------------

it('keeps a single balance row for null bin and batch dimensions', function (): void {
    $item = fndItem();
    $ledger = app(StockLedgerService::class);

    $ledger->record(StockMovementType::GoodsReceipt, $this->warehouse->id, [
        ['item_id' => $item->id, 'quantity' => 10, 'bucket' => StockLedgerService::BUCKET_QC_HOLD, 'direction' => 'in'],
    ], null, null, $this->admin->id);

    $ledger->record(StockMovementType::Putaway, $this->warehouse->id, [
        ['item_id' => $item->id, 'quantity' => 4, 'bucket' => StockLedgerService::BUCKET_QC_HOLD, 'direction' => 'out'],
        ['item_id' => $item->id, 'quantity' => 4, 'bucket' => StockLedgerService::BUCKET_ON_HAND, 'direction' => 'in'],
    ], null, null, $this->admin->id);

    expect(StockBalance::where('item_id', $item->id)->where('warehouse_id', $this->warehouse->id)->count())->toBe(1);

    $balance = StockBalance::where('item_id', $item->id)->sole();
    expect((float) $balance->qc_hold_quantity)->toBe(6.0);
    expect((float) $balance->on_hand_quantity)->toBe(4.0);
});

it('rejects duplicate logical balance rows at the database level', function (): void {
    $item = fndItem();

    StockBalance::create([
        'item_id' => $item->id,
        'warehouse_id' => $this->warehouse->id,
        'warehouse_bin_id' => null,
        'inventory_batch_id' => null,
        'on_hand_quantity' => 0,
        'reserved_quantity' => 0,
        'qc_hold_quantity' => 0,
    ]);

    StockBalance::create([
        'item_id' => $item->id,
        'warehouse_id' => $this->warehouse->id,
        'warehouse_bin_id' => null,
        'inventory_batch_id' => null,
        'on_hand_quantity' => 5,
        'reserved_quantity' => 0,
        'qc_hold_quantity' => 0,
    ]);
})->throws(QueryException::class);

// ---------------------------------------------------------------------
// Fix B — explicit warehouse/location/batch availability
// ---------------------------------------------------------------------

function fndBin(Warehouse $warehouse, string $code, bool $active = true): WarehouseBin
{
    static $n = 0;
    $n++;

    $zone = WarehouseZone::create([
        'warehouse_id' => $warehouse->id,
        'code' => 'Z-'.$n,
        'name' => 'Zone '.$n,
        'is_active' => true,
    ]);
    $rack = WarehouseRack::create([
        'warehouse_id' => $warehouse->id,
        'warehouse_zone_id' => $zone->id,
        'code' => 'R-'.$n,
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

function fndBatch(Item $item, Warehouse $warehouse, ?string $expiresAt = null, string $status = 'active'): InventoryBatch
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

function fndPost(int $warehouseId, int $itemId, float $qty, ?int $binId = null, ?int $batchId = null, string $bucket = StockLedgerService::BUCKET_ON_HAND, string $direction = 'in', ?int $userId = null): void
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
        $userId,
    );
}

it('aggregates warehouse availability across locations and subtracts reservations', function (): void {
    $item = fndItem();
    $ledger = app(StockLedgerService::class);
    $binA = fndBin($this->warehouse, 'A');
    $binB = fndBin($this->warehouse, 'B');

    fndPost($this->warehouse->id, $item->id, 10);                    // unlocated
    fndPost($this->warehouse->id, $item->id, 5, $binA->id);          // bin A
    fndPost($this->warehouse->id, $item->id, 7, $binB->id);          // bin B
    fndPost($this->warehouse->id, $item->id, 3, $binA->id, null, StockLedgerService::BUCKET_RESERVED); // reserve 3 at bin A

    expect($ledger->availableInWarehouse($item->id, $this->warehouse->id))->toBe(19.0);
    expect($ledger->availableAtLocation($item->id, $this->warehouse->id, $binA->id))->toBe(2.0);
    expect($ledger->availableAtLocation($item->id, $this->warehouse->id, $binB->id))->toBe(7.0);

    // Legacy point-lookup semantics are unchanged: null dims match only
    // the unlocated balance row.
    expect($ledger->available($item->id, $this->warehouse->id))->toBe(10.0);
});

it('scopes availability by batch across locations', function (): void {
    $item = fndItem();
    $ledger = app(StockLedgerService::class);
    $binA = fndBin($this->warehouse, 'A');
    $binB = fndBin($this->warehouse, 'B');
    $batch1 = fndBatch($item, $this->warehouse);
    $batch2 = fndBatch($item, $this->warehouse);

    fndPost($this->warehouse->id, $item->id, 4, $binA->id, $batch1->id);
    fndPost($this->warehouse->id, $item->id, 3, null, $batch1->id);
    fndPost($this->warehouse->id, $item->id, 6, $binB->id, $batch2->id);

    expect($ledger->availableInBatch($item->id, $this->warehouse->id, $batch1->id))->toBe(7.0);
    expect($ledger->availableInWarehouse($item->id, $this->warehouse->id, $batch1->id))->toBe(7.0);
    expect($ledger->availableInWarehouse($item->id, $this->warehouse->id))->toBe(13.0);
});

it('excludes expired batches and inactive bins by default', function (): void {
    $item = fndItem();
    $ledger = app(StockLedgerService::class);
    $binA = fndBin($this->warehouse, 'A');
    $binDead = fndBin($this->warehouse, 'D', active: false);
    $expired = fndBatch($item, $this->warehouse, now()->subDay()->toDateString());
    $fresh = fndBatch($item, $this->warehouse, now()->addMonth()->toDateString());

    fndPost($this->warehouse->id, $item->id, 5, $binA->id, $expired->id);
    fndPost($this->warehouse->id, $item->id, 4, $binA->id, $fresh->id);
    fndPost($this->warehouse->id, $item->id, 8, $binDead->id);

    // Safe default excludes expired batches and inactive bins; the
    // physical total remains available via the explicit opt-out.
    expect($ledger->availableInWarehouse($item->id, $this->warehouse->id))->toBe(4.0);
    expect($ledger->availableInWarehouse($item->id, $this->warehouse->id, null, false))->toBe(17.0);
});

// ---------------------------------------------------------------------
// Fix E — warehouse / branch access enforcement
// ---------------------------------------------------------------------

it('lets organization users access any warehouse', function (): void {
    $other = Warehouse::create(['code' => 'WH-ORG', 'name' => 'Other', 'type' => WarehouseType::Central, 'is_active' => true]);
    $user = fndUser(AccessScope::Organization, [], ['Viewer']);

    expect($user->accessibleWarehouseIds())->toBeNull();
    expect($user->canAccessWarehouse($this->warehouse->id))->toBeTrue();
    expect($user->canAccessWarehouse($other->id))->toBeTrue();

    $this->actingAs($user)->get(route('warehouse.stock.summary', ['warehouse_id' => $other->id]))->assertOk();
});

it('restricts warehouse-scoped users to assigned warehouses', function (): void {
    $other = Warehouse::create(['code' => 'WH-SC2', 'name' => 'Other', 'type' => WarehouseType::Central, 'is_active' => true]);
    $user = fndUser(AccessScope::Warehouse, [$this->warehouse->id], ['Viewer']);

    expect($user->accessibleWarehouseIds())->toBe([$this->warehouse->id]);
    expect($user->canAccessWarehouse($this->warehouse->id))->toBeTrue();
    expect($user->canAccessWarehouse($other->id))->toBeFalse();

    // Record/filter-level enforcement: another warehouse's summary 403s.
    $this->actingAs($user)
        ->get(route('warehouse.stock.summary', ['warehouse_id' => $other->id]))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('warehouse.stock.summary', ['warehouse_id' => $this->warehouse->id]))
        ->assertOk();

    // Mutating endpoints reject foreign warehouse_ids too.
    $this->actingAs($user)
        ->post(route('warehouse.counts.store'), [
            'warehouse_id' => $other->id,
            'count_type' => 'full',
        ])
        ->assertForbidden();
});

it('limits branch-scoped users to branch-type warehouses only', function (): void {
    $branch = Warehouse::create(['code' => 'BR-1', 'name' => 'Branch One', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $central = Warehouse::create(['code' => 'WH-C1', 'name' => 'Central One', 'type' => WarehouseType::Central, 'is_active' => true]);

    // Even if a non-branch warehouse is (incorrectly) assigned, branch
    // scope must not grant access to it.
    $user = fndUser(AccessScope::Branch, [$branch->id, $central->id], ['Viewer']);

    expect($user->accessibleWarehouseIds())->toBe([$branch->id]);
    expect($user->canAccessWarehouse($branch->id))->toBeTrue();
    expect($user->canAccessWarehouse($central->id))->toBeFalse();
    expect($user->canAccessWarehouse($this->warehouse->id))->toBeFalse();
});

it('denies scoped users with no warehouse assignments', function (): void {
    $user = fndUser(AccessScope::Warehouse, [], ['Viewer']);

    expect($user->accessibleWarehouseIds())->toBe([]);
    expect($user->canAccessWarehouse($this->warehouse->id))->toBeFalse();

    $this->actingAs($user)
        ->get(route('warehouse.stock.summary', ['warehouse_id' => $this->warehouse->id]))
        ->assertForbidden();
});

// ---------------------------------------------------------------------
// Fix F — branch-destined transfers must not double-post via receive()
// ---------------------------------------------------------------------

it('blocks warehouse-transfer receive for branch destinations', function (): void {
    $branch = Warehouse::create(['code' => 'BR-RECV', 'name' => 'Recv Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $item = fndItem();

    $transfer = WarehouseTransfer::create([
        'transfer_number' => 'TRF-TST-1',
        'source_warehouse_id' => $this->warehouse->id,
        'destination_warehouse_id' => $branch->id,
        'transfer_date' => now()->toDateString(),
        'status' => 'in_transit',
        'requested_by' => $this->admin->id,
    ]);
    $transfer->items()->create([
        'item_id' => $item->id,
        'requested_quantity' => 5,
        'dispatched_quantity' => 5,
    ]);

    app(TransferService::class)->receive($transfer, [$transfer->items->first()->id => ['received' => 5]], $this->admin);
})->throws(ValidationException::class);

// ---------------------------------------------------------------------
// Fix C — unit conversion / normalized base quantities
// ---------------------------------------------------------------------

function fndDerivedUnit(string $abbr, int $baseUnitId, string $factor, string $dimension = 'count'): Unit
{
    static $n = 0;
    $n++;

    return Unit::create([
        'name' => 'Test '.$abbr.' '.$n,
        'abbreviation' => $abbr.'-'.$n.'-'.uniqid(),
        'dimension' => $dimension,
        'base_unit_id' => $baseUnitId,
        'conversion_factor' => $factor,
        'is_active' => true,
    ]);
}

function fndPostWithUnit(int $warehouseId, int $itemId, float $qty, ?int $unitId, ?int $userId = null): void
{
    app(StockLedgerService::class)->record(
        StockMovementType::GoodsReceipt,
        $warehouseId,
        [[
            'item_id' => $itemId,
            'quantity' => $qty,
            'unit_id' => $unitId,
            'bucket' => StockLedgerService::BUCKET_ON_HAND,
            'direction' => 'in',
        ]],
        null,
        null,
        $userId,
    );
}

it('normalizes transaction units into base-unit balances', function (): void {
    $item = fndItem(); // stock unit: PCS
    $pcs = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $ctn = fndDerivedUnit('CTN', $pcs->id, '12');

    fndPostWithUnit($this->warehouse->id, $item->id, 2, $ctn->id, $this->admin->id);

    // 2 cartons x 12 = 24 pieces in the balance.
    $balance = StockBalance::where('item_id', $item->id)->sole();
    expect((float) $balance->on_hand_quantity)->toBe(24.0);

    // The movement line preserves the transaction unit/quantity and
    // stores the normalized base quantity separately.
    $line = StockMovementItem::query()->latest('id')->firstOrFail();
    expect((int) $line->unit_id)->toBe($ctn->id);
    expect((float) $line->quantity)->toBe(2.0);
    expect((float) $line->base_quantity)->toBe(24.0);
});

it('walks multi-level unit chains with decimal-safe arithmetic', function (): void {
    $item = fndItem();
    $pcs = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $ctn = fndDerivedUnit('CTN', $pcs->id, '12');
    $sm = fndDerivedUnit('SM', $ctn->id, '0.5'); // 1 SM = 0.5 CTN = 6 PCS

    fndPostWithUnit($this->warehouse->id, $item->id, 2, $sm->id, $this->admin->id);

    $balance = StockBalance::where('item_id', $item->id)->sole();
    expect((float) $balance->on_hand_quantity)->toBe(12.0);
});

it('applies the item purchase-unit shortcut', function (): void {
    $pcs = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $pk = fndDerivedUnit('PK', $pcs->id, '6');
    $item = fndItem([
        'purchase_unit_id' => $pk->id,
        'purchase_conversion_factor' => '10', // 1 PK = 10 stock units (overrides chain)
    ]);

    fndPostWithUnit($this->warehouse->id, $item->id, 3, $pk->id, $this->admin->id);

    $balance = StockBalance::where('item_id', $item->id)->sole();
    expect((float) $balance->on_hand_quantity)->toBe(30.0);
});

it('rejects conversions that cannot reach the stock unit', function (): void {
    $item = fndItem(); // stock unit PCS (count)
    $litre = Unit::where('abbreviation', 'L')->firstOrFail(); // volume, no chain

    fndPostWithUnit($this->warehouse->id, $item->id, 1, $litre->id, $this->admin->id);
})->throws(ValidationException::class);

it('enforces insufficient-stock checks in base units', function (): void {
    $item = fndItem();
    $pcs = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $ctn = fndDerivedUnit('CTN', $pcs->id, '12');
    $ledger = app(StockLedgerService::class);

    fndPost($this->warehouse->id, $item->id, 10, null, null, StockLedgerService::BUCKET_ON_HAND, 'in', $this->admin->id);

    // 1 carton = 12 pieces > 10 available -> rejected.
    $ledger->record(StockMovementType::TransferOut, $this->warehouse->id, [
        ['item_id' => $item->id, 'quantity' => 1, 'unit_id' => $ctn->id, 'bucket' => StockLedgerService::BUCKET_ON_HAND, 'direction' => 'out'],
    ], null, null, $this->admin->id);
})->throws(ValidationException::class);

it('keeps decimal precision through conversion (no float drift)', function (): void {
    $item = fndItem();
    $pcs = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $third = fndDerivedUnit('THD', $pcs->id, '0.3');

    fndPostWithUnit($this->warehouse->id, $item->id, 1, $third->id, $this->admin->id);

    $balance = StockBalance::where('item_id', $item->id)->sole();
    expect((string) $balance->on_hand_quantity)->toBe('0.3000');
});
