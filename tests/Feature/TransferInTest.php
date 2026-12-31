<?php

use App\Enums\AccessScope;
use App\Enums\BinType;
use App\Enums\StockMovementType;
use App\Enums\TransferInStatus;
use App\Enums\TransferStatus;
use App\Enums\WarehouseType;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\TransferIn;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Models\WarehouseZone;
use App\Services\TransferInService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->source = Warehouse::create(['code' => 'TI-SRC', 'name' => 'TI Source', 'type' => WarehouseType::Central, 'is_active' => true]);
    $this->branch = Warehouse::create(['code' => 'TI-BR', 'name' => 'TI Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
});

function tiItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'TI-'.$n.'-'.uniqid(),
        'name' => 'TI Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

/**
 * An in-transit transfer source -> branch with one dispatched line.
 *
 * @return array{0: WarehouseTransfer, 1: WarehouseTransferItem}
 */
function tiTransfer(Warehouse $source, Warehouse $branch, Item $item, float $qty, array $wtiOverrides = []): array
{
    $transfer = WarehouseTransfer::create([
        'transfer_number' => 'TRF-TI-'.uniqid(),
        'source_warehouse_id' => $source->id,
        'destination_warehouse_id' => $branch->id,
        'transfer_date' => now()->toDateString(),
        'status' => TransferStatus::InTransit,
        'requested_by' => User::query()->value('id'),
    ]);

    $wti = $transfer->items()->create(array_merge([
        'item_id' => $item->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'requested_quantity' => $qty,
        'dispatched_quantity' => $qty,
    ], $wtiOverrides));

    return [$transfer->fresh('items'), $wti->fresh()];
}

function tiUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = []): User
{
    $user = User::create([
        'name' => 'TI '.uniqid(),
        'username' => 'ti-'.uniqid(),
        'email' => 'ti-'.uniqid().'@test.dev',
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

function tiBin(Warehouse $warehouse, string $code, bool $active = true): WarehouseBin
{
    $zone = WarehouseZone::create([
        'warehouse_id' => $warehouse->id, 'code' => 'Z-'.$code, 'name' => 'Zone '.$code, 'is_active' => true,
    ]);
    $rack = WarehouseRack::create([
        'warehouse_id' => $warehouse->id, 'warehouse_zone_id' => $zone->id,
        'code' => 'R-'.$code, 'name' => 'Rack '.$code, 'is_active' => true,
    ]);

    return WarehouseBin::create([
        'warehouse_id' => $warehouse->id, 'warehouse_zone_id' => $zone->id, 'warehouse_rack_id' => $rack->id,
        'code' => $code, 'name' => 'Bin '.$code, 'bin_type' => BinType::Standard, 'is_active' => $active,
    ]);
}

function tiBranchStock(int $itemId, int $branchId): float
{
    return (float) StockBalance::where('item_id', $itemId)
        ->where('warehouse_id', $branchId)
        ->sum('on_hand_quantity');
}

function tiVerify(TransferIn $ti, User $user, array $data = [], bool $override = true, bool $overReceive = true, bool $canReceiveExpired = true): TransferIn
{
    return app(TransferInService::class)->verify($ti, $user, $data, $override, $overReceive, $canReceiveExpired);
}

// ---------------------------------------------------------------------
// Creation
// ---------------------------------------------------------------------

it('creates a transfer-linked TI snapshotting in-transit lines', function (): void {
    $item = tiItem();
    [$transfer, $wti] = tiTransfer($this->source, $this->branch, $item, 100);

    $ti = app(TransferInService::class)->createForTransfer($transfer, $this->admin);

    expect($ti->status)->toBe(TransferInStatus::Draft);
    expect($ti->ti_number)->toStartWith('TI-');
    expect($ti->warehouse_id)->toBe($this->branch->id);
    expect($ti->warehouse_transfer_id)->toBe($transfer->id);
    expect($ti->source_warehouse_id)->toBe($this->source->id);
    expect($ti->items)->toHaveCount(1);
    expect((float) $ti->items->first()->expected_quantity)->toBe(100.0);
    expect($ti->items->first()->warehouse_transfer_item_id)->toBe($wti->id);
});

it('rejects TI creation for non-branch destinations and bad transfer states', function (): void {
    $item = tiItem();
    $regional = Warehouse::create(['code' => 'TI-REG', 'name' => 'Regional', 'type' => WarehouseType::Regional, 'is_active' => true]);
    [$regionalTransfer] = tiTransfer($this->source, $regional, $item, 10);

    expect(fn () => app(TransferInService::class)->createForTransfer($regionalTransfer, $this->admin))
        ->toThrow(ValidationException::class);

    [$draftTransfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $draftTransfer->update(['status' => TransferStatus::Draft]);

    expect(fn () => app(TransferInService::class)->createForTransfer($draftTransfer->fresh(), $this->admin))
        ->toThrow(ValidationException::class);
});

it('creates a manual TI requiring a reason and posting manual receipts', function (): void {
    $item = tiItem();

    $ti = app(TransferInService::class)->createManual($this->admin, [
        'warehouse_id' => $this->branch->id,
        'source_warehouse_id' => $this->source->id,
        'notes' => 'Found stock in delivery van',
        'lines' => [[
            'item_id' => $item->id,
            'physical_quantity' => 7,
            'accepted_quantity' => 7,
        ]],
    ]);

    expect($ti->warehouse_transfer_id)->toBeNull();
    expect($ti->items)->toHaveCount(1);

    $ti = app(TransferInService::class)->submit($ti, $this->admin);
    $ti = tiVerify($ti, $this->admin);

    expect($ti->status)->toBe(TransferInStatus::Verified);
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(7.0);

    $movement = StockMovement::where('type', StockMovementType::ManualReceipt)->latest('id')->firstOrFail();
    expect($movement->reference_id)->toBe($ti->id);
});

// ---------------------------------------------------------------------
// Lifecycle & immutability
// ---------------------------------------------------------------------

it('enforces the draft -> submitted -> verified lifecycle', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);

    // Cannot verify a draft
    expect(fn () => tiVerify($ti, $this->admin))->toThrow(ValidationException::class);

    // Cannot edit after submit
    $ti = $service->submit($ti, $this->admin);
    expect(fn () => $service->updateDraft($ti, ['notes' => 'x']))->toThrow(ValidationException::class);

    // Double verification is impossible
    $line = $ti->items->first();
    $line->update(['physical_quantity' => 10, 'accepted_quantity' => 10]);
    $ti = tiVerify($ti->fresh(), $this->admin);

    expect(fn () => tiVerify($ti->fresh(), $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $service->cancel($ti->fresh(), $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $service->updateDraft($ti->fresh(), ['notes' => 'x']))->toThrow(ValidationException::class);
});

it('cancels draft and submitted TIs but not verified ones', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti = $service->cancel($ti, $this->admin);
    expect($ti->status)->toBe(TransferInStatus::Cancelled);
    expect($ti->cancelled_by)->toBe($this->admin->id);

    [$transfer2] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti2 = $service->createForTransfer($transfer2, $this->admin);
    $ti2 = $service->submit($ti2, $this->admin);
    $ti2 = $service->cancel($ti2, $this->admin);
    expect($ti2->status)->toBe(TransferInStatus::Cancelled);
});

// ---------------------------------------------------------------------
// Quantity reconciliation — the canonical 100/95/85/5/5/5 example
// ---------------------------------------------------------------------

it('reconciles the full discrepancy example updating transfer and stock correctly', function (): void {
    $item = tiItem();
    [$transfer, $wti] = tiTransfer($this->source, $this->branch, $item, 100);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $line = $ti->items->first();
    $line->update([
        'physical_quantity' => 95,
        'accepted_quantity' => 85,
        'damaged_quantity' => 5,
        'rejected_quantity' => 5,
        'missing_quantity' => 5,
        'discrepancy_note' => '5 units damaged in transit, 5 rejected wrong batch, 5 missing',
    ]);

    $ti = $service->submit($ti->fresh(), $this->admin);
    $ti = tiVerify($ti, $this->admin);

    // Transfer item accumulation
    $wti->refresh();
    expect((float) $wti->received_quantity)->toBe(85.0);
    expect((float) $wti->damaged_quantity)->toBe(5.0);
    expect((float) $wti->rejected_quantity)->toBe(5.0);
    expect((float) $wti->shortage_quantity)->toBe(5.0);
    expect($wti->inTransitQuantity())->toBe(0.0);

    // Transfer completed
    expect($transfer->fresh()->status)->toBe(TransferStatus::Received);

    // Only accepted quantity hit branch stock
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(85.0);

    // Ledger movement is TransferIn type referencing the TI
    $movement = StockMovement::where('type', StockMovementType::TransferIn)->latest('id')->firstOrFail();
    expect($movement->warehouse_id)->toBe($this->branch->id);
    expect($movement->reference_id)->toBe($ti->id);

    // Line marked as posted
    expect($ti->items->first()->ledger_posted_at)->not->toBeNull();
});

it('supports partial receipts across multiple TIs', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 100);
    $service = app(TransferInService::class);

    // TI-1: receive 60
    $ti1 = $service->createForTransfer($transfer, $this->admin);
    $ti1->items->first()->update(['physical_quantity' => 60, 'accepted_quantity' => 60]);
    $ti1 = $service->submit($ti1->fresh(), $this->admin);
    tiVerify($ti1, $this->admin);

    expect($transfer->fresh()->status)->toBe(TransferStatus::PartiallyReceived);
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(60.0);

    // TI-2: receive remaining 40
    $ti2 = $service->createForTransfer($transfer->fresh(), $this->admin);
    expect((float) $ti2->items->first()->expected_quantity)->toBe(40.0);
    $ti2->items->first()->update(['physical_quantity' => 40, 'accepted_quantity' => 40]);
    $ti2 = $service->submit($ti2->fresh(), $this->admin);
    tiVerify($ti2, $this->admin);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Received);
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(100.0);
});

it('blocks cumulative over-receipt across sequential TIs', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 50);
    $service = app(TransferInService::class);

    $ti1 = $service->createForTransfer($transfer, $this->admin);
    $ti1->items->first()->update(['physical_quantity' => 50, 'accepted_quantity' => 50]);
    $ti1 = $service->submit($ti1->fresh(), $this->admin);
    tiVerify($ti1, $this->admin);

    // Transfer now fully received — a second TI cannot even be created
    // against remaining quantities, but draft state may exist; simulate
    // a stale draft created before completion.
    $ti2 = TransferIn::create([
        'ti_number' => 'TI-STALE',
        'warehouse_id' => $this->branch->id,
        'warehouse_transfer_id' => $transfer->id,
        'ti_date' => now()->toDateString(),
        'status' => TransferInStatus::Submitted,
        'created_by' => $this->admin->id,
    ]);
    $ti2->items()->create([
        'warehouse_transfer_item_id' => $transfer->items->first()->id,
        'item_id' => $item->id,
        'expected_quantity' => 50,
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
    ]);

    // remaining = 0, physical 10 > 0 → over-receipt path; without
    // permission it must fail even though transfer status is 'received'.
    expect(fn () => tiVerify($ti2, $this->admin, [], false, false))
        ->toThrow(ValidationException::class);

    // With permission + reason it is allowed and flagged.
    $ti2 = tiVerify($ti2->fresh(), $this->admin, ['over_receive_reasons' => [$ti2->items->first()->id => 'Driver had extra units']], true, true);
    expect($ti2->items->first()->over_received)->toBeTrue();
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(60.0);
});

// ---------------------------------------------------------------------
// Over-receipt
// ---------------------------------------------------------------------

it('blocks over-receipt by default and allows it with permission and reason', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 50);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $line = $ti->items->first();
    $line->update(['physical_quantity' => 60, 'accepted_quantity' => 60]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // No over-receive permission → hard block
    expect(fn () => tiVerify($ti, $this->admin, [], true, false))->toThrow(ValidationException::class);

    // Permission but no reason → block
    expect(fn () => tiVerify($ti->fresh(), $this->admin, [], true, true))->toThrow(ValidationException::class);

    // Permission + reason → allowed, flagged, stock posted
    $ti = tiVerify($ti->fresh(), $this->admin, [
        'over_receive_reasons' => [$line->id => 'Supplier sent extra units'],
    ], true, true);

    expect($ti->items->first()->over_received)->toBeTrue();
    expect($ti->items->first()->over_receive_reason)->toBe('Supplier sent extra units');
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(60.0);
});

// ---------------------------------------------------------------------
// Hard blocks
// ---------------------------------------------------------------------

it('hard-blocks invalid quantity combinations', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 50);
    $service = app(TransferInService::class);

    // accepted+damaged+rejected > physical
    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 8, 'damaged_quantity' => 5]);
    $ti = $service->submit($ti->fresh(), $this->admin);
    expect(fn () => tiVerify($ti, $this->admin))->toThrow(ValidationException::class);

    // missing exceeding what did not arrive
    [$transfer2] = tiTransfer($this->source, $this->branch, $item, 50);
    $ti2 = $service->createForTransfer($transfer2, $this->admin);
    $ti2->items->first()->update([
        'physical_quantity' => 40, 'accepted_quantity' => 40,
        'missing_quantity' => 20, 'discrepancy_note' => 'x',
    ]);
    $ti2 = $service->submit($ti2->fresh(), $this->admin);
    expect(fn () => tiVerify($ti2, $this->admin))->toThrow(ValidationException::class);

    // damaged without discrepancy note
    [$transfer3] = tiTransfer($this->source, $this->branch, $item, 50);
    $ti3 = $service->createForTransfer($transfer3, $this->admin);
    $ti3->items->first()->update(['physical_quantity' => 50, 'accepted_quantity' => 45, 'damaged_quantity' => 5]);
    $ti3 = $service->submit($ti3->fresh(), $this->admin);
    expect(fn () => tiVerify($ti3, $this->admin))->toThrow(ValidationException::class);
});

it('rejects bins outside the branch or inactive', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $service = app(TransferInService::class);

    // Bin belonging to the source warehouse
    $foreignBin = tiBin($this->source, 'FB1');

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 10, 'bin_id' => $foreignBin->id]);
    $ti = $service->submit($ti->fresh(), $this->admin);
    expect(fn () => tiVerify($ti, $this->admin))->toThrow(ValidationException::class);

    // Inactive branch bin
    $deadBin = tiBin($this->branch, 'DB1', false);

    [$transfer2] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti2 = $service->createForTransfer($transfer2, $this->admin);
    $ti2->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 10, 'bin_id' => $deadBin->id]);
    $ti2 = $service->submit($ti2->fresh(), $this->admin);
    expect(fn () => tiVerify($ti2, $this->admin))->toThrow(ValidationException::class);
});

it('posts accepted stock into a valid branch bin', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $service = app(TransferInService::class);

    $bin = tiBin($this->branch, 'BB1');

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 10, 'bin_id' => $bin->id]);
    $ti = $service->submit($ti->fresh(), $this->admin);
    tiVerify($ti, $this->admin);

    $balance = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('warehouse_bin_id', $bin->id)
        ->firstOrFail();
    expect((float) $balance->on_hand_quantity)->toBe(10.0);
});

// ---------------------------------------------------------------------
// Batches
// ---------------------------------------------------------------------

it('creates a destination batch preserving source batch details and reuses it', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'SRC-BAT-1',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'manufactured_at' => '2026-01-01',
        'expires_at' => '2027-01-01',
        'received_quantity' => 100,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 50, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    // Batch details prefilled from the source batch
    expect($ti->items->first()->batch_number)->toBe('SRC-BAT-1');
    expect($ti->items->first()->expires_at->toDateString())->toBe('2027-01-01');

    $ti->items->first()->update(['physical_quantity' => 50, 'accepted_quantity' => 50]);
    $ti = $service->submit($ti->fresh(), $this->admin);
    tiVerify($ti, $this->admin);

    // A NEW batch at the branch — never the source warehouse's row
    $branchBatch = InventoryBatch::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('batch_number', 'SRC-BAT-1')
        ->sole();

    expect($branchBatch->id)->not->toBe($sourceBatch->id);
    expect($branchBatch->transfer_in_item_id)->toBe($ti->items->first()->id);
    expect($branchBatch->manufactured_at->toDateString())->toBe('2026-01-01');
    expect($branchBatch->expires_at->toDateString())->toBe('2027-01-01');

    // Batch-scoped balance posted
    $balance = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('inventory_batch_id', $branchBatch->id)
        ->firstOrFail();
    expect((float) $balance->on_hand_quantity)->toBe(50.0);

    // Second TI with same batch number resolves the SAME branch batch
    [$transfer2] = tiTransfer($this->source, $this->branch, $item, 20, ['inventory_batch_id' => $sourceBatch->id]);
    $ti2 = $service->createForTransfer($transfer2->fresh(), $this->admin);
    $ti2->items->first()->update(['physical_quantity' => 20, 'accepted_quantity' => 20]);
    $ti2 = $service->submit($ti2->fresh(), $this->admin);
    tiVerify($ti2, $this->admin);

    expect(InventoryBatch::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('batch_number', 'SRC-BAT-1')->count())->toBe(1);

    $branchBatch->refresh();
    expect((float) $branchBatch->received_quantity)->toBe(70.0);
});

it('requires override permission for expired batches and incorrect items', function (): void {
    $item = tiItem();
    $otherItem = tiItem();
    $service = app(TransferInService::class);

    // Expired batch - requires receive_expired permission and expiry_exception_reason
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10, 'accepted_quantity' => 10,
        'expires_at' => now()->subDay()->toDateString(),
        'expiry_exception_reason' => 'authorized expired receipt',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // Without receive_expired - should fail
    expect(fn () => tiVerify($ti, $this->admin, [], true, true, false))->toThrow(ValidationException::class);
    // With receive_expired - should succeed
    tiVerify($ti->fresh(), $this->admin, [], true, true, true);

    // Expired stock goes to qc_hold, not on_hand
    $qcHold = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->sum('qc_hold_quantity');
    expect((float) $qcHold)->toBe(10.0);

    // Incorrect item — posts the RECEIVED item, not the expected one
    [$transfer2] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti2 = $service->createForTransfer($transfer2->fresh(), $this->admin);
    $ti2->items->first()->update([
        'physical_quantity' => 10, 'accepted_quantity' => 10,
        'received_item_id' => $otherItem->id,
        'discrepancy_note' => 'warehouse picked wrong item',
    ]);
    $ti2 = $service->submit($ti2->fresh(), $this->admin);

    expect(fn () => tiVerify($ti2, $this->admin, [], false, true))->toThrow(ValidationException::class);
    tiVerify($ti2->fresh(), $this->admin, [], true, true);

    expect(tiBranchStock($otherItem->id, $this->branch->id))->toBe(10.0);
    // First TI had expired batch - stock goes to qc_hold not on_hand
    $qcHold = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->sum('qc_hold_quantity');
    expect((float) $qcHold)->toBe(10.0);
});

it('does not require an expiry override for a batch expiring today', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'EXP-TODAY', 'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->toDateString(),
        'received_quantity' => 50, 'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 10]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // The expiry date is the last valid day — no override or note needed.
    tiVerify($ti, $this->admin, [], false, true);

    expect(tiBranchStock($item->id, $this->branch->id))->toBe(10.0);
});

it('flags batch mismatch against the source batch as an override', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'EXPECTED-1', 'item_id' => $item->id,
        'warehouse_id' => $this->source->id, 'received_quantity' => 50, 'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10, 'accepted_quantity' => 10,
        'batch_number' => 'DIFFERENT-BATCH',
        'discrepancy_note' => 'relabeled at branch',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    expect(fn () => tiVerify($ti, $this->admin, [], false, true))->toThrow(ValidationException::class);
    tiVerify($ti->fresh(), $this->admin, [], true, true);

    expect(InventoryBatch::where('warehouse_id', $this->branch->id)
        ->where('batch_number', 'DIFFERENT-BATCH')->exists())->toBeTrue();
});

// ---------------------------------------------------------------------
// Expiry Enforcement (Stage 6B-ii)
// ---------------------------------------------------------------------

it('expired receipt without either permission is blocked', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-BLOCKED',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // No permissions - should fail
    expect(fn () => tiVerify($ti, $this->admin, [], false, true, false))
        ->toThrow(ValidationException::class, 'transfer_in.receive_expired');
});

it('verify_override alone cannot authorize expired receipt', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-OVERRIDE-ONLY',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        'expiry_exception_reason' => 'Authorized',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // With verify_override but without receive_expired - should fail
    expect(fn () => tiVerify($ti, $this->admin, [], true, true, false))
        ->toThrow(ValidationException::class, 'transfer_in.receive_expired');
});

it('receive_expired alone can authorize expired receipt with reason', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-EXP-ONLY',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        'expiry_exception_reason' => 'Authorized expired receipt',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // With receive_expired but without verify_override - should succeed for expiry
    tiVerify($ti, $this->admin, [], false, true, true);

    $qcHold = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->sum('qc_hold_quantity');
    expect((float) $qcHold)->toBe(10.0);
});

it('expiry permission without expiry reason is blocked', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-NO-REASON',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        // No expiry_exception_reason
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // With receive_expired but no reason - should fail
    expect(fn () => tiVerify($ti, $this->admin, [], false, true, true))
        ->toThrow(ValidationException::class, 'expiry exception reason');
});

it('discrepancy permission alone still authorizes only legitimate discrepancy overrides', function (): void {
    $item = tiItem();
    $otherItem = tiItem();
    $service = app(TransferInService::class);

    // Incorrect item - discrepancy override should still work
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        'received_item_id' => $otherItem->id,
        'discrepancy_note' => 'warehouse picked wrong item',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // With verify_override but without receive_expired - should succeed for discrepancy
    tiVerify($ti, $this->admin, [], true, true, false);

    expect(tiBranchStock($otherItem->id, $this->branch->id))->toBe(10.0);
});

it('expiry permission does not authorize discrepancy overrides', function (): void {
    $item = tiItem();
    $otherItem = tiItem();
    $service = app(TransferInService::class);

    // Incorrect item - should require verify_override, not receive_expired
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        'received_item_id' => $otherItem->id,
        'expiry_exception_reason' => 'Authorized',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // With receive_expired but without verify_override - should fail
    expect(fn () => tiVerify($ti, $this->admin, [], false, true, true))
        ->toThrow(ValidationException::class, 'transfer_in.verify_override');
});

it('both permissions allow both independent operations when their respective reasons are supplied', function (): void {
    $item = tiItem();
    $otherItem = tiItem();
    $service = app(TransferInService::class);

    // Expired batch with incorrect item - requires BOTH permissions
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        'expires_at' => now()->subDay()->toDateString(),
        'received_item_id' => $otherItem->id,
        'expiry_exception_reason' => 'Authorized expired receipt',
        'discrepancy_note' => 'Incorrect item received',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // With both permissions - should succeed
    tiVerify($ti, $this->admin, [], true, true, true);

    // Expired stock goes to qc_hold
    $qcHold = StockBalance::where('item_id', $otherItem->id)
        ->where('warehouse_id', $this->branch->id)
        ->sum('qc_hold_quantity');
    expect((float) $qcHold)->toBe(10.0);
});

it('receives expired batch with authorization into qc_hold', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-EXPIRED-QC',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        'expiry_exception_reason' => 'Authorized expired receipt per supplier agreement',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    tiVerify($ti, $this->admin, [], true, true, true);

    // Expired stock should be in qc_hold, not on_hand
    $qcHold = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('inventory_batch_id', '!=', null)
        ->sum('qc_hold_quantity');

    $onHand = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('inventory_batch_id', '!=', null)
        ->sum('on_hand_quantity');

    expect((float) $qcHold)->toBe(10.0);
    expect((float) $onHand)->toBe(0.0);
});

it('expired batch quantity never increases branch on_hand', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-NO-ONHAND',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 10,
        'expiry_exception_reason' => 'Authorized',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    tiVerify($ti, $this->admin, [], true, true, true);

    $onHand = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('inventory_batch_id', '!=', null)
        ->sum('on_hand_quantity');

    expect((float) $onHand)->toBe(0.0);
});

it('batch expires while in transit - receipt-time check routes to qc_hold', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-IN-TRANSIT',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 10]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $ti->items->first()->update([
        'expiry_exception_reason' => 'Expired in transit, authorized receipt',
    ]);

    tiVerify($ti, $this->admin, [], true, true, true);

    $qcHold = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->branch->id)
        ->where('inventory_batch_id', '!=', null)
        ->sum('qc_hold_quantity');

    expect((float) $qcHold)->toBe(10.0);
});

it('partial accepted quantities with expiry remain correct', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-PARTIAL-EXP',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update([
        'physical_quantity' => 10,
        'accepted_quantity' => 7,
        'damaged_quantity' => 2,
        'rejected_quantity' => 1,
        'expiry_exception_reason' => 'Partial authorized',
        'discrepancy_note' => 'Partial authorized',
    ]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    tiVerify($ti, $this->admin, [], true, true, true);

    $tiLine = $ti->fresh()->items->first();
    expect((float) $tiLine->accepted_quantity)->toBe(7.0);
    expect((float) $tiLine->damaged_quantity)->toBe(2.0);
    expect((float) $tiLine->rejected_quantity)->toBe(1.0);
});

it('transaction rollback prevents partial receipt on expiry validation failure', function (): void {
    $item = tiItem();
    $sourceBatch = InventoryBatch::create([
        'batch_number' => 'TI-ROLLBACK-EXP',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 50,
        'status' => 'active',
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10, ['inventory_batch_id' => $sourceBatch->id]);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 10]);
    $ti = $service->submit($ti->fresh(), $this->admin);

    $movementCount = StockMovement::count();

    // No receive_expired permission - should fail and rollback
    expect(fn () => tiVerify($ti, $this->admin, [], true, true, false))
        ->toThrow(ValidationException::class);

    // Verify rollback: no new movements, TI status unchanged
    expect(StockMovement::count())->toBe($movementCount);
    expect($ti->fresh()->status)->toBe(TransferInStatus::Submitted);
});

// ---------------------------------------------------------------------
// Unit conversion
// ---------------------------------------------------------------------

it('normalizes accepted quantities into the item base unit', function (): void {
    $item = tiItem();
    $pcs = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $box = Unit::create([
        'name' => 'Box', 'abbreviation' => 'BOX-TI', 'dimension' => 'count',
        'base_unit_id' => $pcs->id, 'conversion_factor' => 12, 'is_active' => true,
    ]);

    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    // Transfer line is denominated in BOX
    $transfer->items->first()->update(['unit_id' => $box->id, 'dispatched_quantity' => 10, 'requested_quantity' => 10]);

    $service = app(TransferInService::class);
    $ti = $service->createForTransfer($transfer->fresh(), $this->admin);
    expect((int) $ti->items->first()->unit_id)->toBe($box->id);

    $ti->items->first()->update(['physical_quantity' => 2, 'accepted_quantity' => 2]); // 2 boxes
    $ti = $service->submit($ti->fresh(), $this->admin);
    tiVerify($ti, $this->admin);

    // 2 BOX * 12 = 24 PCS in stock; transfer write-back stays in boxes
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(24.0);
    expect((float) $transfer->items->first()->fresh()->received_quantity)->toBe(2.0);
});

// ---------------------------------------------------------------------
// Authorization (HTTP)
// ---------------------------------------------------------------------

it('enforces permissions and branch scoping over HTTP', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);

    // No permissions at all
    $nobody = tiUser();
    $this->actingAs($nobody)->getJson(route('transfer-in.index'))->assertForbidden();
    $this->actingAs($nobody)->postJson(route('transfer-in.store'), ['warehouse_transfer_id' => $transfer->id])->assertForbidden();

    // Receiver without verify permission
    $receiver = tiUser(['transfer_in.view', 'transfer_in.create', 'transfer_in.receive', 'transfer_in.cancel']);
    $ti = app(TransferInService::class)->createForTransfer($transfer, $this->admin);

    $this->actingAs($receiver)->getJson(route('transfer-in.show', $ti))->assertOk();
    $this->actingAs($receiver)->postJson(route('transfer-in.verify', $ti))->assertForbidden();
});

it('scopes TI visibility to assigned branches', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $ti = app(TransferInService::class)->createForTransfer($transfer, $this->admin);

    $otherBranch = Warehouse::create(['code' => 'TI-OTH', 'name' => 'Other', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $branchUser = tiUser(
        ['transfer_in.view', 'transfer_in.create', 'transfer_in.receive', 'transfer_in.verify', 'transfer_in.cancel'],
        AccessScope::Branch->value,
        [$otherBranch->id],
    );

    $this->actingAs($branchUser)->getJson(route('transfer-in.show', $ti))->assertForbidden();
    $this->actingAs($branchUser)->getJson(route('transfer-in.index'))->assertOk()
        ->assertJsonMissing(['ti_number' => $ti->ti_number]);

    // Assigned to THIS branch → allowed
    $branchUser->warehouses()->sync([$this->branch->id]);
    $this->actingAs($branchUser)->getJson(route('transfer-in.show', $ti))->assertOk();
});

it('separates receive and verify permissions over HTTP', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);
    $service = app(TransferInService::class);

    $ti = $service->createForTransfer($transfer, $this->admin);
    $ti->items->first()->update(['physical_quantity' => 10, 'accepted_quantity' => 10]);

    $receiver = tiUser(['transfer_in.view', 'transfer_in.receive']);
    $verifier = tiUser(['transfer_in.view', 'transfer_in.verify', 'transfer_in.verify_override', 'transfer_in.over_receive']);

    // Receiver can submit but not verify
    $this->actingAs($receiver)->postJson(route('transfer-in.submit', $ti))->assertOk();
    $this->actingAs($receiver)->postJson(route('transfer-in.verify', $ti))->assertForbidden();

    // Verifier can verify (self-verification of another user's submit is fine)
    $this->actingAs($verifier)->postJson(route('transfer-in.verify', $ti))->assertOk();
    expect($ti->fresh()->status)->toBe(TransferInStatus::Verified);
    expect(tiBranchStock($item->id, $this->branch->id))->toBe(10.0);
});

it('creates TIs over HTTP for both linked and manual flows', function (): void {
    $item = tiItem();
    [$transfer] = tiTransfer($this->source, $this->branch, $item, 10);

    $creator = tiUser(['transfer_in.view', 'transfer_in.create']);

    $response = $this->actingAs($creator)->postJson(route('transfer-in.store'), [
        'warehouse_transfer_id' => $transfer->id,
    ]);
    $response->assertCreated();
    expect($response->json('warehouse_transfer_id'))->toBe($transfer->id);

    // Manual without notes → validation error
    $this->actingAs($creator)->postJson(route('transfer-in.store'), [
        'warehouse_id' => $this->branch->id,
        'lines' => [['item_id' => $item->id]],
    ])->assertUnprocessable();

    $response = $this->actingAs($creator)->postJson(route('transfer-in.store'), [
        'warehouse_id' => $this->branch->id,
        'notes' => 'Manual receipt',
        'lines' => [['item_id' => $item->id, 'accepted_quantity' => 3]],
    ]);
    $response->assertCreated();
    expect($response->json('warehouse_transfer_id'))->toBeNull();
});

it('blocks duplicate transfer item lines within one TI', function (): void {
    $item = tiItem();
    [$transfer, $wti] = tiTransfer($this->source, $this->branch, $item, 10);
    $service = app(TransferInService::class);

    $ti = TransferIn::create([
        'ti_number' => 'TI-DUP', 'warehouse_id' => $this->branch->id,
        'warehouse_transfer_id' => $transfer->id, 'ti_date' => now()->toDateString(),
        'status' => TransferInStatus::Draft, 'created_by' => $this->admin->id,
    ]);

    expect(fn () => $service->updateDraft($ti, ['lines' => [
        ['warehouse_transfer_item_id' => $wti->id],
        ['warehouse_transfer_item_id' => $wti->id],
    ]]))->toThrow(ValidationException::class);
});
