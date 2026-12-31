<?php

use App\Enums\BinType;
use App\Enums\GrnStatus;
use App\Enums\PickStrategy;
use App\Enums\PurchaseOrderStatus;
use App\Enums\QcResult;
use App\Enums\StockAdjustmentStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierReturnStatus;
use App\Enums\TransferStatus;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QcInspection;
use App\Models\StockAdjustment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseZone;
use App\Services\PickSuggestionService;
use App\Services\PutawayService;
use App\Services\QcService;
use App\Services\ReceivingService;
use App\Services\StockLedgerService;
use App\Services\SupplierReturnService;
use App\Services\TransferService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

afterEach(function (): void {
    $this->travelBack();
});

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->warehouse = Warehouse::create([
        'code' => 'WH-P3',
        'name' => 'Phase3 Warehouse',
        'type' => 'central',
        'is_active' => true,
    ]);
});

function wh3Item(array $overrides = []): Item
{
    static $sku = 0;
    $sku++;

    return Item::create(array_merge([
        'sku' => 'P3-'.$sku.'-'.uniqid(),
        'name' => 'Phase3 Item '.$sku,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function wh3Supplier(): Supplier
{
    static $i = 0;
    $i++;

    return Supplier::create([
        'code' => 'SUP-P3-'.$i,
        'name' => 'Phase3 Supplier '.$i,
        'type' => 'manufacturer',
        'is_active' => true,
    ]);
}

function wh3Po(Warehouse $warehouse, Supplier $supplier, Item $item, float $qty = 10): PurchaseOrder
{
    $po = PurchaseOrder::create([
        'po_number' => 'PO-P3-'.uniqid(),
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

/**
 * Receive $qty of a submitted PO's first line via HTTP, confirm the GRN,
 * and run a QC inspection splitting accepted/rejected/quarantined.
 *
 * @return array{grn: GoodsReceipt, item: GoodsReceiptItem}
 */
function wh3ReceiveAndInspect(PurchaseOrder $po, User $user, float $received, float $accepted, float $rejected = 0, float $quarantined = 0, ?string $batchNumber = null): array
{
    $poItem = $po->items->first();

    $grn = app(ReceivingService::class)->createDraft($po, [
        'warehouse_id' => $po->warehouse_id,
        'received_date' => now()->toDateString(),
    ], [
        $poItem->id => [
            'received_quantity' => $received,
            'batch_number' => $batchNumber,
        ],
    ], $user);

    app(ReceivingService::class)->confirm($grn, $user);

    $receiptItem = $grn->items()->firstOrFail();

    app(QcService::class)->inspect($receiptItem, [
        'inspected_quantity' => $received,
        'accepted_quantity' => $accepted,
        'rejected_quantity' => $rejected,
        'quarantined_quantity' => $quarantined,
        'inspection_date' => now()->toDateString(),
    ], [], $user);

    return ['grn' => $grn->fresh(), 'item' => $receiptItem->fresh()];
}

// ---------------------------------------------------------------------------
// Authorization
// ---------------------------------------------------------------------------

it('blocks guests and unauthorized users from warehouse pages', function (): void {
    $this->get('/warehouse/grn')->assertRedirect('/login');

    $user = User::factory()->create(['is_active' => true]);

    $this->actingAs($user)->get('/warehouse/grn')->assertForbidden();
    $this->actingAs($user)->get('/warehouse/qc')->assertForbidden();
    $this->actingAs($user)->get('/warehouse/stock')->assertForbidden();
    $this->actingAs($user)->get('/warehouse/transfers')->assertForbidden();
    $this->actingAs($user)->get('/warehouse/returns')->assertForbidden();
});

it('lets authorized users view warehouse pages', function (): void {
    $this->actingAs($this->admin)->get('/warehouse/grn')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/qc')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/stock')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/batches')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/transfers')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/returns')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/counts')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/adjustments')->assertOk();
    $this->actingAs($this->admin)->get('/warehouse/picking')->assertOk();
});

// ---------------------------------------------------------------------------
// Locations
// ---------------------------------------------------------------------------

it('creates zones racks and bins with hierarchy', function (): void {
    $this->actingAs($this->admin);

    $this->post('/warehouse/locations/zones', [
        'warehouse_id' => $this->warehouse->id,
        'code' => 'Z1', 'name' => 'Zone One',
    ])->assertRedirect();

    $zone = WarehouseZone::firstOrFail();

    $this->post("/warehouse/locations/zones/{$zone->id}/racks", [
        'warehouse_id' => $this->warehouse->id,
        'code' => 'R1', 'name' => 'Rack One',
    ])->assertRedirect();

    $rack = WarehouseRack::firstOrFail();
    expect($rack->warehouse_zone_id)->toBe($zone->id);

    $this->post("/warehouse/locations/racks/{$rack->id}/bins", [
        'warehouse_id' => $this->warehouse->id,
        'code' => 'B1', 'name' => 'Bin One', 'bin_type' => 'standard', 'capacity' => 100,
    ])->assertRedirect();

    $bin = WarehouseBin::firstOrFail();
    expect($bin->warehouse_rack_id)->toBe($rack->id);
    expect($bin->fullCode())->toContain('B1');
});

// ---------------------------------------------------------------------------
// GRN / Receiving
// ---------------------------------------------------------------------------

it('creates and confirms a GRN posting stock to QC hold', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);

    ['grn' => $grn, 'item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 6, 6, 0, 0, 'LOT-42');

    expect($grn->status)->toBe(GrnStatus::Received);
    expect($grn->grn_number)->toStartWith('GRN-');
    expect($ri->batch)->not->toBeNull();
    expect($ri->batch->batch_number)->toBe('LOT-42');

    // QC hold has 6, on-hand still 0
    $balance = StockBalance::where('item_id', $item->id)->where('warehouse_id', $this->warehouse->id)->firstOrFail();
    expect((float) $balance->qc_hold_quantity)->toBe(6.0);
    expect((float) $balance->on_hand_quantity)->toBe(0.0);

    expect(StockMovement::where('type', StockMovementType::GoodsReceipt)->exists())->toBeTrue();
});

it('supports partial receiving across multiple GRNs', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);
    $poItem = $po->items->first();

    wh3ReceiveAndInspect($po, $this->admin, 4, 4);

    // Second GRN for remaining 6
    $this->post('/warehouse/grn', [
        'purchase_order_id' => $po->id,
        'warehouse_id' => $po->warehouse_id,
        'received_date' => now()->toDateString(),
        'items' => [$poItem->id => ['received_quantity' => 6, 'damaged_quantity' => 0, 'rejected_quantity' => 0]],
    ])->assertRedirect();

    $grn2 = GoodsReceipt::latest('id')->firstOrFail();
    $this->post("/warehouse/grn/{$grn2->id}/confirm")->assertRedirect();

    expect($grn2->fresh()->status)->toBe(GrnStatus::FullyReceived);
});

it('rejects over-receiving beyond outstanding PO quantity', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 5);
    $poItem = $po->items->first();

    $this->post('/warehouse/grn', [
        'purchase_order_id' => $po->id,
        'warehouse_id' => $po->warehouse_id,
        'received_date' => now()->toDateString(),
        'items' => [$poItem->id => ['received_quantity' => 8, 'damaged_quantity' => 0, 'rejected_quantity' => 0]],
    ])->assertSessionHasErrors();
});

it('rejects receiving against a draft purchase order', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 5);
    $po->update(['status' => PurchaseOrderStatus::Draft]);

    $this->post('/warehouse/grn', [
        'purchase_order_id' => $po->id,
        'warehouse_id' => $po->warehouse_id,
        'received_date' => now()->toDateString(),
        'items' => [$po->items->first()->id => ['received_quantity' => 1]],
    ])->assertSessionHasErrors('purchase_order_id');
});

// ---------------------------------------------------------------------------
// QC
// ---------------------------------------------------------------------------

it('validates QC quantity split equals inspected quantity', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);

    $this->post('/warehouse/grn', [
        'purchase_order_id' => $po->id,
        'warehouse_id' => $po->warehouse_id,
        'received_date' => now()->toDateString(),
        'items' => [$po->items->first()->id => ['received_quantity' => 5, 'damaged_quantity' => 0, 'rejected_quantity' => 0]],
    ])->assertRedirect();

    $grn = GoodsReceipt::latest('id')->firstOrFail();
    $this->post("/warehouse/grn/{$grn->id}/confirm")->assertRedirect();
    $ri = $grn->items()->firstOrFail();

    expect(fn () => app(QcService::class)->inspect($ri, [
        'inspected_quantity' => 5,
        'accepted_quantity' => 3,
        'rejected_quantity' => 1,
        'quarantined_quantity' => 0,
    ], [], $this->admin))->toThrow(ValidationException::class);
});

it('posts QC rejections out of hold and keeps quarantined stock held', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);

    ['item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 10, 6, 2, 2);

    $inspection = QcInspection::firstOrFail();
    expect($inspection->result)->toBe(QcResult::PartiallyPassed);

    $balance = StockBalance::where('item_id', $item->id)->firstOrFail();
    // 10 in hold − 2 rejected = 8 remaining in qc_hold
    expect((float) $balance->qc_hold_quantity)->toBe(8.0);
    expect((float) $balance->on_hand_quantity)->toBe(0.0);

    $svc = app(QcService::class);
    expect($svc->pendingQuantity($ri))->toBe(0.0);
    expect($svc->putawayEligibleQuantity($ri))->toBe(6.0);
    expect($svc->quarantinedQuantity($ri))->toBe(2.0);

    expect(StockMovement::where('type', StockMovementType::QcRejection)->exists())->toBeTrue();
});

// ---------------------------------------------------------------------------
// Putaway
// ---------------------------------------------------------------------------

it('puts away accepted stock to a bin moving qc_hold to on_hand', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);

    ['item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 8, 8);

    // Create location hierarchy
    $zone = WarehouseZone::create(['warehouse_id' => $this->warehouse->id, 'code' => 'Z1', 'name' => 'Z1', 'is_active' => true]);
    $rack = WarehouseRack::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'code' => 'R1', 'name' => 'R1', 'is_active' => true]);
    $bin = WarehouseBin::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'warehouse_rack_id' => $rack->id, 'code' => 'B1', 'name' => 'B1', 'bin_type' => BinType::Standard, 'is_active' => true]);

    app(PutawayService::class)->putaway($ri->fresh(), $bin, 5, $this->admin);

    $balance = StockBalance::where('item_id', $item->id)->where('warehouse_bin_id', $bin->id)->firstOrFail();
    expect((float) $balance->on_hand_quantity)->toBe(5.0);

    $hold = StockBalance::where('item_id', $item->id)->whereNull('warehouse_bin_id')->firstOrFail();
    expect((float) $hold->qc_hold_quantity)->toBe(3.0); // 8 accepted − 5 put away

    expect(app(QcService::class)->putawayEligibleQuantity($ri->fresh()))->toBe(3.0);
});

it('rejects putaway exceeding accepted quantity or wrong warehouse bin', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);

    ['item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 4, 4);

    $zone = WarehouseZone::create(['warehouse_id' => $this->warehouse->id, 'code' => 'Z1', 'name' => 'Z1', 'is_active' => true]);
    $rack = WarehouseRack::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'code' => 'R1', 'name' => 'R1', 'is_active' => true]);
    $bin = WarehouseBin::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'warehouse_rack_id' => $rack->id, 'code' => 'B1', 'name' => 'B1', 'bin_type' => BinType::Standard, 'is_active' => true]);

    expect(fn () => app(PutawayService::class)->putaway($ri->fresh(), $bin, 10, $this->admin))
        ->toThrow(ValidationException::class);

    // Bin in another warehouse
    $wh2 = Warehouse::create(['code' => 'WH-P3B', 'name' => 'Other', 'type' => 'regional', 'is_active' => true]);
    $zone2 = WarehouseZone::create(['warehouse_id' => $wh2->id, 'code' => 'Z9', 'name' => 'Z9', 'is_active' => true]);
    $rack2 = WarehouseRack::create(['warehouse_id' => $wh2->id, 'warehouse_zone_id' => $zone2->id, 'code' => 'R9', 'name' => 'R9', 'is_active' => true]);
    $bin2 = WarehouseBin::create(['warehouse_id' => $wh2->id, 'warehouse_zone_id' => $zone2->id, 'warehouse_rack_id' => $rack2->id, 'code' => 'B9', 'name' => 'B9', 'bin_type' => BinType::Standard, 'is_active' => true]);

    expect(fn () => app(PutawayService::class)->putaway($ri->fresh(), $bin2, 1, $this->admin))
        ->toThrow(ValidationException::class);
});

// ---------------------------------------------------------------------------
// Batches & picking
// ---------------------------------------------------------------------------

it('excludes expired batches from pick suggestions', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);

    // Receive a batch that is fresh now but will expire; it is accepted
    // and put away while valid, then time passes so it becomes expired
    // on-hand stock (expired stock can no longer enter via GRN/QC).
    $poItem = $po->items->first();
    $this->post('/warehouse/grn', [
        'purchase_order_id' => $po->id,
        'warehouse_id' => $po->warehouse_id,
        'received_date' => now()->toDateString(),
        'items' => [$poItem->id => [
            'received_quantity' => 5, 'damaged_quantity' => 0, 'rejected_quantity' => 0,
            'batch_number' => 'EXP-1', 'expires_at' => now()->addDays(5)->toDateString(),
        ]],
    ])->assertRedirect();

    $grn = GoodsReceipt::latest('id')->firstOrFail();
    $this->post("/warehouse/grn/{$grn->id}/confirm")->assertRedirect();
    $ri = $grn->items()->firstOrFail();

    app(QcService::class)->inspect($ri, [
        'inspected_quantity' => 5, 'accepted_quantity' => 5,
        'rejected_quantity' => 0, 'quarantined_quantity' => 0,
    ], [], $this->admin);

    // Put away so it becomes on-hand
    $zone = WarehouseZone::create(['warehouse_id' => $this->warehouse->id, 'code' => 'Z1', 'name' => 'Z1', 'is_active' => true]);
    $rack = WarehouseRack::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'code' => 'R1', 'name' => 'R1', 'is_active' => true]);
    $bin = WarehouseBin::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'warehouse_rack_id' => $rack->id, 'code' => 'B1', 'name' => 'B1', 'bin_type' => BinType::Standard, 'is_active' => true]);
    app(PutawayService::class)->putaway($ri->fresh(), $bin, 5, $this->admin);

    $this->travel(40)->days();

    $batch = InventoryBatch::firstOrFail();
    expect($batch->expiryDatePassed())->toBeTrue();

    $suggestions = app(PickSuggestionService::class)->suggest($item, $this->warehouse->id, 5, PickStrategy::Fefo);
    expect($suggestions)->toHaveCount(0);
    expect(app(PickSuggestionService::class)->hasExpiredStock($item, $this->warehouse->id))->toBeTrue();
});

// ---------------------------------------------------------------------------
// Barcodes
// ---------------------------------------------------------------------------

it('enforces barcode uniqueness per type', function (): void {
    $this->actingAs($this->admin);

    $item = wh3Item();
    $supplier = wh3Supplier();

    ItemBarcode::create(['barcode' => 'BC-1', 'type' => 'item', 'item_id' => $item->id, 'is_active' => true]);

    $this->post('/warehouse/barcodes', [
        'barcode' => 'BC-1', 'type' => 'item', 'item_id' => $item->id,
    ])->assertSessionHasErrors('barcode');

    // Same value allowed for supplier barcodes under different suppliers
    $supplier2 = Supplier::create(['code' => 'SUP-P3-X', 'name' => 'Other', 'type' => 'distributor', 'is_active' => true]);

    $this->post('/warehouse/barcodes', [
        'barcode' => 'SUP-BC-1', 'type' => 'supplier', 'item_id' => $item->id, 'supplier_id' => $supplier->id,
    ])->assertRedirect();
    $this->post('/warehouse/barcodes', [
        'barcode' => 'SUP-BC-1', 'type' => 'supplier', 'item_id' => $item->id, 'supplier_id' => $supplier2->id,
    ])->assertRedirect();

    // But not twice for the same supplier
    $this->post('/warehouse/barcodes', [
        'barcode' => 'SUP-BC-1', 'type' => 'supplier', 'item_id' => $item->id, 'supplier_id' => $supplier->id,
    ])->assertSessionHasErrors('barcode');
});

// ---------------------------------------------------------------------------
// Cycle counts & adjustments
// ---------------------------------------------------------------------------

it('creates adjustments from count variances and posts on approval', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);

    ['item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 8, 8);

    $zone = WarehouseZone::create(['warehouse_id' => $this->warehouse->id, 'code' => 'Z1', 'name' => 'Z1', 'is_active' => true]);
    $rack = WarehouseRack::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'code' => 'R1', 'name' => 'R1', 'is_active' => true]);
    $bin = WarehouseBin::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'warehouse_rack_id' => $rack->id, 'code' => 'B1', 'name' => 'B1', 'bin_type' => BinType::Standard, 'is_active' => true]);
    app(PutawayService::class)->putaway($ri->fresh(), $bin, 8, $this->admin);

    // Create a manual adjustment: set on-hand to 6 (variance -2)
    $this->post('/warehouse/adjustments', [
        'warehouse_id' => $this->warehouse->id,
        'reason' => 'missing_stock',
        'items' => [[
            'item_id' => $item->id,
            'warehouse_bin_id' => $bin->id,
            'inventory_batch_id' => $ri->batch->id,
            'adjusted_quantity' => 6,
        ]],
    ])->assertRedirect();

    $adjustment = StockAdjustment::firstOrFail();
    expect($adjustment->status)->toBe(StockAdjustmentStatus::Pending);
    expect((float) $adjustment->items->first()->variance)->toBe(-2.0);

    // Approver cannot be requester — create a second admin-capable user
    $approver = User::factory()->create(['is_active' => true]);
    $approver->givePermissionTo('adjustments.approve', 'adjustments.view');

    $this->actingAs($approver)->post("/warehouse/adjustments/{$adjustment->id}/approve")->assertRedirect();

    $adjustment->refresh();
    expect($adjustment->status)->toBe(StockAdjustmentStatus::Approved);

    $balance = StockBalance::where('item_id', $item->id)->where('warehouse_bin_id', $bin->id)->firstOrFail();
    expect((float) $balance->on_hand_quantity)->toBe(6.0);
    expect(StockMovement::where('type', StockMovementType::StockAdjustment)->exists())->toBeTrue();
});

it('prevents self-approval of adjustments', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);
    wh3ReceiveAndInspect($po, $this->admin, 4, 4);

    $this->post('/warehouse/adjustments', [
        'warehouse_id' => $this->warehouse->id,
        'reason' => 'data_correction',
        'items' => [['item_id' => $item->id, 'adjusted_quantity' => 2]],
    ])->assertRedirect();

    $adjustment = StockAdjustment::firstOrFail();

    $this->post("/warehouse/adjustments/{$adjustment->id}/approve")
        ->assertSessionHas('error');
});

// ---------------------------------------------------------------------------
// Transfers
// ---------------------------------------------------------------------------

it('dispatches and receives a warehouse transfer updating both warehouses', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);
    ['item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 8, 8);

    $zone = WarehouseZone::create(['warehouse_id' => $this->warehouse->id, 'code' => 'Z1', 'name' => 'Z1', 'is_active' => true]);
    $rack = WarehouseRack::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'code' => 'R1', 'name' => 'R1', 'is_active' => true]);
    $bin = WarehouseBin::create(['warehouse_id' => $this->warehouse->id, 'warehouse_zone_id' => $zone->id, 'warehouse_rack_id' => $rack->id, 'code' => 'B1', 'name' => 'B1', 'bin_type' => BinType::Standard, 'is_active' => true]);
    app(PutawayService::class)->putaway($ri->fresh(), $bin, 8, $this->admin);

    $dest = Warehouse::create(['code' => 'WH-P3D', 'name' => 'Destination', 'type' => 'regional', 'is_active' => true]);

    $transfer = WarehouseTransfer::create([
        'transfer_number' => app(TransferService::class)->nextTransferNumber(),
        'source_warehouse_id' => $this->warehouse->id,
        'destination_warehouse_id' => $dest->id,
        'transfer_date' => now()->toDateString(),
        'status' => TransferStatus::Approved,
        'requested_by' => $this->admin->id,
    ]);
    $transfer->items()->create([
        'item_id' => $item->id,
        'requested_quantity' => 5,
        'source_bin_id' => $bin->id,
        'inventory_batch_id' => $ri->batch->id,
    ]);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Source on-hand reduced by 5
    $src = StockBalance::where('item_id', $item->id)->where('warehouse_id', $this->warehouse->id)->where('warehouse_bin_id', $bin->id)->firstOrFail();
    expect((float) $src->on_hand_quantity)->toBe(3.0);
    expect((float) StockBalance::where('item_id', $item->id)->where('warehouse_id', $dest->id)->sum('on_hand_quantity'))->toBe(0.0);

    $itemId = $transfer->items->first()->id;
    app(TransferService::class)->receive($transfer->fresh(), [$itemId => ['received' => 5]], $this->admin);

    $dst = StockBalance::where('item_id', $item->id)->where('warehouse_id', $dest->id)->firstOrFail();
    expect((float) $dst->on_hand_quantity)->toBe(5.0);
    expect($transfer->fresh()->status)->toBe(TransferStatus::Received);
});

it('supports partial transfer receipt', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);
    ['item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 6, 6);

    // Directly add on-hand stock via ledger (simulating putaway without bin)
    app(StockLedgerService::class)->record(
        StockMovementType::Putaway, $this->warehouse->id,
        [
            ['item_id' => $item->id, 'quantity' => 6, 'bucket' => StockLedgerService::BUCKET_QC_HOLD, 'direction' => 'out', 'inventory_batch_id' => $ri->batch->id],
            ['item_id' => $item->id, 'quantity' => 6, 'bucket' => StockLedgerService::BUCKET_ON_HAND, 'direction' => 'in', 'inventory_batch_id' => $ri->batch->id],
        ],
        $ri, 'seed', $this->admin->id,
    );

    $dest = Warehouse::create(['code' => 'WH-P3E', 'name' => 'Dest2', 'type' => 'regional', 'is_active' => true]);

    $transfer = WarehouseTransfer::create([
        'transfer_number' => app(TransferService::class)->nextTransferNumber(),
        'source_warehouse_id' => $this->warehouse->id,
        'destination_warehouse_id' => $dest->id,
        'transfer_date' => now()->toDateString(),
        'status' => TransferStatus::Approved,
        'requested_by' => $this->admin->id,
    ]);
    $transfer->items()->create(['item_id' => $item->id, 'requested_quantity' => 6, 'inventory_batch_id' => $ri->batch->id]);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    $lineId = $transfer->items->first()->id;
    app(TransferService::class)->receive($transfer->fresh(), [$lineId => ['received' => 4, 'shortage' => 2]], $this->admin);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Received);
    expect((float) StockBalance::where('item_id', $item->id)->where('warehouse_id', $dest->id)->sum('on_hand_quantity'))->toBe(4.0);
});

// ---------------------------------------------------------------------------
// Supplier returns
// ---------------------------------------------------------------------------

it('dispatches a supplier return removing stock', function (): void {
    $this->actingAs($this->admin);

    $supplier = wh3Supplier();
    $item = wh3Item();
    $po = wh3Po($this->warehouse, $supplier, $item, 10);
    ['item' => $ri] = wh3ReceiveAndInspect($po, $this->admin, 8, 8);

    app(StockLedgerService::class)->record(
        StockMovementType::Putaway, $this->warehouse->id,
        [
            ['item_id' => $item->id, 'quantity' => 8, 'bucket' => StockLedgerService::BUCKET_QC_HOLD, 'direction' => 'out', 'inventory_batch_id' => $ri->batch->id],
            ['item_id' => $item->id, 'quantity' => 8, 'bucket' => StockLedgerService::BUCKET_ON_HAND, 'direction' => 'in', 'inventory_batch_id' => $ri->batch->id],
        ],
        $ri, 'seed', $this->admin->id,
    );

    $return = SupplierReturn::create([
        'return_number' => app(SupplierReturnService::class)->nextReturnNumber(),
        'supplier_id' => $supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'return_date' => now()->toDateString(),
        'reason' => 'damaged',
        'status' => SupplierReturnStatus::Approved,
        'created_by' => $this->admin->id,
    ]);
    $return->items()->create([
        'item_id' => $item->id,
        'inventory_batch_id' => $ri->batch->id,
        'return_quantity' => 3,
        'condition' => 'damaged',
    ]);

    app(SupplierReturnService::class)->dispatch($return, $this->admin);

    expect((float) StockBalance::where('item_id', $item->id)->where('warehouse_id', $this->warehouse->id)->sum('on_hand_quantity'))->toBe(5.0);
    expect(StockMovement::where('type', StockMovementType::SupplierReturn)->exists())->toBeTrue();
    expect($return->fresh()->status)->toBe(SupplierReturnStatus::Dispatched);
});

// ---------------------------------------------------------------------------
// Stock ledger integrity
// ---------------------------------------------------------------------------

it('never lets on-hand go negative via the ledger', function (): void {
    $this->actingAs($this->admin);

    $item = wh3Item();

    expect(fn () => app(StockLedgerService::class)->record(
        StockMovementType::StockAdjustment, $this->warehouse->id,
        [['item_id' => $item->id, 'quantity' => 5, 'bucket' => StockLedgerService::BUCKET_ON_HAND, 'direction' => 'out']],
        null, 'test', $this->admin->id,
    ))->toThrow(ValidationException::class);
});
