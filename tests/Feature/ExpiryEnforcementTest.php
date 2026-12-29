<?php

use App\Enums\BinType;
use App\Enums\GrnStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Models\ActivityLog;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Services\PutawayService;
use App\Services\QcService;
use App\Services\ReceivingService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->warehouse = Warehouse::create([
        'code' => 'WH-EXP',
        'name' => 'Expiry Warehouse',
        'type' => 'central',
        'is_active' => true,
    ]);
});

afterEach(function (): void {
    $this->travelBack();
});

function expItem(array $overrides = []): Item
{
    static $sku = 0;
    $sku++;

    return Item::create(array_merge([
        'sku' => 'EXP-'.$sku.'-'.uniqid(),
        'name' => 'Expiry Item '.$sku,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function expSupplier(): Supplier
{
    static $i = 0;
    $i++;

    return Supplier::create([
        'code' => 'SUP-EXP-'.$i,
        'name' => 'Expiry Supplier '.$i,
        'type' => 'manufacturer',
        'is_active' => true,
    ]);
}

function expPo(Warehouse $warehouse, Supplier $supplier, Item $item, float $qty = 10): PurchaseOrder
{
    $po = PurchaseOrder::create([
        'po_number' => 'PO-EXP-'.uniqid(),
        'supplier_id' => $supplier->id,
        'warehouse_id' => $warehouse->id,
        'order_date' => now()->toDateString(),
        'status' => PurchaseOrderStatus::Submitted,
        'subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0,
        'shipping_charges' => 0, 'other_charges' => 0, 'grand_total' => 0,
    ]);

    PurchaseOrderItem::create([
        'purchase_order_id' => $po->id,
        'item_id' => $item->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'quantity' => $qty,
        'unit_price' => 10,
        'line_total' => $qty * 10,
    ]);

    return $po->load('items');
}

function expUser(array $permissions = []): User
{
    $user = User::create([
        'name' => 'EXP '.uniqid(),
        'username' => 'exp-'.uniqid(),
        'email' => 'exp-'.uniqid().'@test.dev',
        'password' => bcrypt('password'),
        'access_scope' => 'organization',
        'is_active' => true,
    ]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user;
}

/**
 * Create a draft GRN for the PO's first line.
 *
 * @param  array<string, mixed>  $line
 */
function expDraftGrn(PurchaseOrder $po, User $user, array $line, ?string $receivedDate = null): GoodsReceipt
{
    $poItem = $po->items->first();

    return app(ReceivingService::class)->createDraft($po, [
        'warehouse_id' => $po->warehouse_id,
        'received_date' => $receivedDate ?? now()->toDateString(),
    ], [
        $poItem->id => array_merge(['received_quantity' => 10], $line),
    ], $user);
}

function expBin(Warehouse $warehouse, string $code = 'B1'): WarehouseBin
{
    static $n = 0;
    $n++;

    $zone = WarehouseZone::create(['warehouse_id' => $warehouse->id, 'code' => 'Z'.$n, 'name' => 'Z'.$n, 'is_active' => true]);
    $rack = WarehouseRack::create(['warehouse_id' => $warehouse->id, 'warehouse_zone_id' => $zone->id, 'code' => 'R'.$n, 'name' => 'R'.$n, 'is_active' => true]);

    return WarehouseBin::create([
        'warehouse_id' => $warehouse->id,
        'warehouse_zone_id' => $zone->id,
        'warehouse_rack_id' => $rack->id,
        'code' => $code.$n,
        'name' => 'Bin '.$n,
        'bin_type' => BinType::Standard,
        'is_active' => true,
    ]);
}

function expQcInspect(GoodsReceiptItem $receiptItem, User $user, float $inspected, float $accepted, float $rejected = 0, float $quarantined = 0): void
{
    app(QcService::class)->inspect($receiptItem, [
        'inspected_quantity' => $inspected,
        'accepted_quantity' => $accepted,
        'rejected_quantity' => $rejected,
        'quarantined_quantity' => $quarantined,
        'inspection_date' => now()->toDateString(),
    ], [], $user);
}

// ---------------------------------------------------------------------------
// GRN expiry gate
// ---------------------------------------------------------------------------

it('receives a normal unexpired batch without any exception', function (): void {
    $this->actingAs($this->admin);

    $po = expPo($this->warehouse, expSupplier(), expItem());
    $grn = expDraftGrn($po, $this->admin, [
        'batch_number' => 'EXP-OK-1',
        'expires_at' => now()->addDays(60)->toDateString(),
    ]);

    app(ReceivingService::class)->confirm($grn, $this->admin);

    expect($grn->fresh()->status)->not->toBe(GrnStatus::Draft);
    expect(StockBalance::where('item_id', $po->items->first()->item_id)->sum('qc_hold_quantity'))->toBeGreaterThan(0);
});

it('blocks confirmation of an already-expired delivery by default', function (): void {
    $officer = expUser(['grn.create', 'grn.edit']); // no grn.receive_expired

    $po = expPo($this->warehouse, expSupplier(), expItem());
    $grn = expDraftGrn($po, $officer, [
        'batch_number' => 'EXP-OLD-1',
        'expires_at' => now()->subDay()->toDateString(),
    ]);

    expect(fn () => app(ReceivingService::class)->confirm($grn, $officer))
        ->toThrow(ValidationException::class);

    expect($grn->fresh()->status)->toBe(GrnStatus::Draft);
    expect(StockMovement::where('type', StockMovementType::GoodsReceipt)->exists())->toBeFalse();
});

it('blocks expired receipt without a reason even for authorized users', function (): void {
    $this->actingAs($this->admin); // Super Admin passes the permission check

    $po = expPo($this->warehouse, expSupplier(), expItem());
    $grn = expDraftGrn($po, $this->admin, [
        'batch_number' => 'EXP-OLD-2',
        'expires_at' => now()->subDay()->toDateString(),
    ]);

    expect(fn () => app(ReceivingService::class)->confirm($grn, $this->admin, null))
        ->toThrow(ValidationException::class);

    expect(fn () => app(ReceivingService::class)->confirm($grn->fresh(), $this->admin, '   '))
        ->toThrow(ValidationException::class);

    expect($grn->fresh()->status)->toBe(GrnStatus::Draft);
});

it('records an expired receipt under exception with reason and audit log', function (): void {
    $this->actingAs($this->admin);

    $item = expItem();
    $po = expPo($this->warehouse, expSupplier(), $item);
    $grn = expDraftGrn($po, $this->admin, [
        'batch_number' => 'EXP-OLD-3',
        'expires_at' => now()->subDay()->toDateString(),
    ]);

    app(ReceivingService::class)->confirm($grn, $this->admin, 'Supplier delivered short-dated stock; held for QC rejection.');

    $grn = $grn->fresh();
    expect($grn->status)->not->toBe(GrnStatus::Draft);

    // Physical stock exists in QC hold only — never sellable.
    $balance = StockBalance::where('item_id', $item->id)->where('warehouse_id', $this->warehouse->id)->firstOrFail();
    expect((float) $balance->qc_hold_quantity)->toBe(10.0);
    expect((float) $balance->on_hand_quantity)->toBe(0.0);

    expect(ActivityLog::where('module', 'grn')->where('action', 'confirm_expired')->exists())->toBeTrue();
    expect(app(StockLedgerService::class)->availableInWarehouse($item->id, $this->warehouse->id))->toBe(0.0);
});

it('rejects manufacture dates after expiry dates at draft creation', function (): void {
    $po = expPo($this->warehouse, expSupplier(), expItem());

    expect(fn () => expDraftGrn($po, $this->admin, [
        'manufactured_at' => now()->addDays(10)->toDateString(),
        'expires_at' => now()->addDays(5)->toDateString(),
    ]))->toThrow(ValidationException::class);
});

it('requires an exception when expiry falls before the received date', function (): void {
    $officer = expUser(['grn.create', 'grn.edit']);

    $po = expPo($this->warehouse, expSupplier(), expItem());
    // Received date is backdated past the expiry date.
    $grn = expDraftGrn($po, $officer, [
        'batch_number' => 'EXP-BACK-1',
        'expires_at' => now()->subDays(5)->toDateString(),
    ], now()->subDays(10)->toDateString());

    expect(fn () => app(ReceivingService::class)->confirm($grn, $officer))
        ->toThrow(ValidationException::class);
});

// ---------------------------------------------------------------------------
// QC expiry enforcement
// ---------------------------------------------------------------------------

it('blocks QC acceptance of an expired batch but allows rejection and quarantine', function (): void {
    $this->actingAs($this->admin);

    $item = expItem();
    $po = expPo($this->warehouse, expSupplier(), $item);
    $grn = expDraftGrn($po, $this->admin, [
        'batch_number' => 'EXP-QC-1',
        'expires_at' => now()->subDay()->toDateString(),
    ]);
    app(ReceivingService::class)->confirm($grn, $this->admin, 'Expired delivery recorded for audit.');

    $ri = $grn->items()->firstOrFail();

    expect(fn () => expQcInspect($ri->fresh(), $this->admin, 10, 10))
        ->toThrow(ValidationException::class);

    // Rejection is a supported disposition for expired stock.
    expQcInspect($ri->fresh(), $this->admin, 10, 0, 10, 0);

    $balance = StockBalance::where('item_id', $item->id)->where('warehouse_id', $this->warehouse->id)->firstOrFail();
    expect((float) $balance->qc_hold_quantity)->toBe(0.0);
    expect((float) $balance->on_hand_quantity)->toBe(0.0);
});

it('blocks QC acceptance when the batch expires after receipt', function (): void {
    $this->actingAs($this->admin);

    $item = expItem();
    $po = expPo($this->warehouse, expSupplier(), $item);
    $grn = expDraftGrn($po, $this->admin, [
        'batch_number' => 'EXP-QC-2',
        'expires_at' => now()->addDays(10)->toDateString(),
    ]);
    app(ReceivingService::class)->confirm($grn, $this->admin);

    $ri = $grn->items()->firstOrFail();

    // Partial inspection while fresh: 5 accepted, 5 still pending.
    expQcInspect($ri->fresh(), $this->admin, 5, 5);

    $this->travel(40)->days();

    // Remaining 5 can no longer be accepted once the batch has lapsed.
    expect(fn () => expQcInspect($ri->fresh(), $this->admin, 5, 5))
        ->toThrow(ValidationException::class);

    expQcInspect($ri->fresh(), $this->admin, 5, 0, 0, 5);
});

// ---------------------------------------------------------------------------
// PutAway expiry enforcement
// ---------------------------------------------------------------------------

it('blocks putaway of a batch that expired after QC acceptance', function (): void {
    $this->actingAs($this->admin);

    $item = expItem();
    $po = expPo($this->warehouse, expSupplier(), $item);
    $grn = expDraftGrn($po, $this->admin, [
        'batch_number' => 'EXP-PA-1',
        'expires_at' => now()->addDays(10)->toDateString(),
    ]);
    app(ReceivingService::class)->confirm($grn, $this->admin);

    $ri = $grn->items()->firstOrFail();
    expQcInspect($ri->fresh(), $this->admin, 10, 10);

    $bin = expBin($this->warehouse);

    // Still fresh: putaway works.
    app(PutawayService::class)->putaway($ri->fresh(), $bin, 4, $this->admin);

    $this->travel(40)->days();

    // The batch has now expired: remaining accepted qty is not eligible.
    expect(app(QcService::class)->putawayEligibleQuantity($ri->fresh()))->toBe(0.0);

    expect(fn () => app(PutawayService::class)->putaway($ri->fresh(), $bin, 6, $this->admin))
        ->toThrow(ValidationException::class);

    // Physical on-hand from the earlier putaway is preserved but excluded
    // from availability by default.
    $balance = StockBalance::where('item_id', $item->id)->where('warehouse_bin_id', $bin->id)->firstOrFail();
    expect((float) $balance->on_hand_quantity)->toBe(4.0);
    expect(app(StockLedgerService::class)->availableAtLocation($item->id, $this->warehouse->id, $bin->id))->toBe(0.0);
    expect(app(StockLedgerService::class)->availableAtLocation($item->id, $this->warehouse->id, $bin->id, null, false))->toBe(4.0);
});

it('keeps putaway eligible and working for unexpired batches', function (): void {
    $this->actingAs($this->admin);

    $item = expItem();
    $po = expPo($this->warehouse, expSupplier(), $item);
    $grn = expDraftGrn($po, $this->admin, [
        'batch_number' => 'EXP-PA-2',
        'expires_at' => now()->addDays(90)->toDateString(),
    ]);
    app(ReceivingService::class)->confirm($grn, $this->admin);

    $ri = $grn->items()->firstOrFail();
    expQcInspect($ri->fresh(), $this->admin, 10, 7, 1, 2);

    $binA = expBin($this->warehouse, 'BA');
    $binB = expBin($this->warehouse, 'BB');

    // Split-bin putaway still works.
    app(PutawayService::class)->putaway($ri->fresh(), $binA, 4, $this->admin);
    app(PutawayService::class)->putaway($ri->fresh(), $binB, 3, $this->admin);

    expect(app(QcService::class)->putawayEligibleQuantity($ri->fresh()))->toBe(0.0);
    expect((float) StockBalance::where('item_id', $item->id)->sum('on_hand_quantity'))->toBe(7.0);
});

// ---------------------------------------------------------------------------
// Availability safeguards
// ---------------------------------------------------------------------------

it('excludes expired batches from availability by default but keeps physical totals', function (): void {
    $item = expItem();
    $ledger = app(StockLedgerService::class);
    $bin = expBin($this->warehouse);
    $expired = InventoryBatch::create([
        'batch_number' => 'EXP-AVL-1',
        'item_id' => $item->id,
        'warehouse_id' => $this->warehouse->id,
        'expires_at' => now()->subDay()->toDateString(),
        'received_quantity' => 5,
        'status' => 'active',
    ]);

    $ledger->record(StockMovementType::ManualReceipt, $this->warehouse->id, [[
        'item_id' => $item->id,
        'quantity' => 5,
        'bucket' => StockLedgerService::BUCKET_ON_HAND,
        'direction' => 'in',
        'warehouse_bin_id' => $bin->id,
        'inventory_batch_id' => $expired->id,
    ]], null, 'test', $this->admin->id);

    // Safe default: expired batch contributes nothing.
    expect($ledger->availableInWarehouse($item->id, $this->warehouse->id))->toBe(0.0);
    expect($ledger->availableAtLocation($item->id, $this->warehouse->id, $bin->id))->toBe(0.0);
    expect($ledger->allocatableBalances($item->id, $this->warehouse->id))->toBeEmpty();

    // Physical reporting still sees the stock.
    expect($ledger->availableInWarehouse($item->id, $this->warehouse->id, null, false))->toBe(5.0);
    expect($ledger->onHandTotal($item->id, $this->warehouse->id))->toBe(5.0);
});
