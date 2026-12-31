<?php

use App\Enums\GrnStatus;
use App\Enums\PickStrategy;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Models\ActivityLog;
use App\Models\GoodsReceipt;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PickSuggestionService;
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
        'code' => 'WH-BDI',
        'name' => 'Batch Integrity Warehouse',
        'type' => 'central',
        'is_active' => true,
    ]);
});

afterEach(function (): void {
    $this->travelBack();
});

function bdiItem(): Item
{
    static $sku = 0;
    $sku++;

    return Item::create([
        'sku' => 'BDI-'.$sku.'-'.uniqid(),
        'name' => 'BDI Item '.$sku,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ]);
}

function bdiPo(Warehouse $warehouse, Supplier $supplier, Item $item, float $qty = 10): PurchaseOrder
{
    $po = PurchaseOrder::create([
        'po_number' => 'PO-BDI-'.uniqid(),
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

function bdiSupplier(): Supplier
{
    static $i = 0;
    $i++;

    return Supplier::create([
        'code' => 'SUP-BDI-'.$i,
        'name' => 'BDI Supplier '.$i,
        'type' => 'manufacturer',
        'is_active' => true,
    ]);
}

/**
 * Create and confirm a draft GRN for a fresh PO's first line.
 *
 * @param  array<string, mixed>  $line
 */
function bdiReceive(Warehouse $warehouse, Item $item, User $user, array $line, float $qty = 10): GoodsReceipt
{
    $po = bdiPo($warehouse, bdiSupplier(), $item, $qty);
    $poItem = $po->items->first();

    $grn = app(ReceivingService::class)->createDraft($po, [
        'warehouse_id' => $warehouse->id,
        'received_date' => now()->toDateString(),
    ], [
        $poItem->id => array_merge(['received_quantity' => $qty], $line),
    ], $user);

    return app(ReceivingService::class)->confirm($grn, $user);
}

function bdiBatch(Warehouse $warehouse, Item $item, string $number, ?string $mfg = null, ?string $expiry = null): InventoryBatch
{
    return InventoryBatch::create([
        'batch_number' => $number,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'manufactured_at' => $mfg,
        'expires_at' => $expiry,
        'received_quantity' => 0,
        'status' => 'active',
    ]);
}

function bdiOnHand(Warehouse $warehouse, Item $item, InventoryBatch $batch, float $qty): void
{
    app(StockLedgerService::class)->record(StockMovementType::ManualReceipt, $warehouse->id, [[
        'item_id' => $item->id,
        'quantity' => $qty,
        'bucket' => StockLedgerService::BUCKET_ON_HAND,
        'direction' => 'in',
        'inventory_batch_id' => $batch->id,
    ]], null, 'test', User::where('email', 'admin@gmail.com')->value('id'));
}

// ---------------------------------------------------------------------------
// Canonical expiry boundary
// ---------------------------------------------------------------------------

it('treats the expiry date as the last valid day', function (): void {
    $item = bdiItem();

    $today = bdiBatch($this->warehouse, $item, 'B-TODAY', null, now()->toDateString());
    $yesterday = bdiBatch($this->warehouse, $item, 'B-YEST', null, now()->subDay()->toDateString());
    $tomorrow = bdiBatch($this->warehouse, $item, 'B-TMR', null, now()->addDay()->toDateString());
    $noExpiry = bdiBatch($this->warehouse, $item, 'B-NONE');

    expect($today->expiryDatePassed())->toBeFalse();
    expect($yesterday->expiryDatePassed())->toBeTrue();
    expect($tomorrow->expiryDatePassed())->toBeFalse();
    expect($noExpiry->expiryDatePassed())->toBeFalse();
});

it('includes batches expiring today and excludes batches expired yesterday in pick suggestions', function (): void {
    $item = bdiItem();
    $today = bdiBatch($this->warehouse, $item, 'PICK-TODAY', null, now()->toDateString());
    $yesterday = bdiBatch($this->warehouse, $item, 'PICK-YEST', null, now()->subDay()->toDateString());

    bdiOnHand($this->warehouse, $item, $today, 5);
    bdiOnHand($this->warehouse, $item, $yesterday, 5);

    $suggestions = app(PickSuggestionService::class)->suggest($item, $this->warehouse->id, 10, PickStrategy::Fefo);

    $batchIds = $suggestions->pluck('batch.id');
    expect($batchIds)->toContain($today->id);
    expect($batchIds)->not->toContain($yesterday->id);
    expect(app(PickSuggestionService::class)->hasExpiredStock($item, $this->warehouse->id))->toBeTrue();
});

// ---------------------------------------------------------------------------
// GRN batch resolution
// ---------------------------------------------------------------------------

it('creates a new batch with the receipt line dates', function (): void {
    $item = bdiItem();
    $mfg = now()->subDays(30)->toDateString();
    $expiry = now()->addDays(300)->toDateString();

    $grn = bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'NEW-1',
        'manufactured_at' => $mfg,
        'expires_at' => $expiry,
    ]);

    $batch = InventoryBatch::where('batch_number', 'NEW-1')
        ->where('item_id', $item->id)
        ->where('warehouse_id', $this->warehouse->id)
        ->sole();

    expect($batch->manufactured_at->toDateString())->toBe($mfg);
    expect($batch->expires_at->toDateString())->toBe($expiry);
    expect((float) $batch->received_quantity)->toBe(10.0);
    expect($batch->goods_receipt_item_id)->toBe($grn->items->first()->id);
});

it('reuses an existing batch for the same identity triple and accumulates quantity', function (): void {
    $item = bdiItem();
    $mfg = now()->subDays(60)->toDateString();
    $expiry = now()->addDays(240)->toDateString();
    $line = ['batch_number' => 'SHARED-1', 'manufactured_at' => $mfg, 'expires_at' => $expiry];

    bdiReceive($this->warehouse, $item, $this->admin, $line, 10);
    bdiReceive($this->warehouse, $item, $this->admin, $line, 5);

    $batches = InventoryBatch::where('batch_number', 'SHARED-1')
        ->where('item_id', $item->id)
        ->where('warehouse_id', $this->warehouse->id)
        ->get();

    expect($batches)->toHaveCount(1);
    expect((float) $batches->first()->received_quantity)->toBe(15.0);
});

it('fills a missing manufacture date on an existing batch and audit-logs it', function (): void {
    $item = bdiItem();
    $expiry = now()->addDays(200)->toDateString();
    $mfg = now()->subDays(45)->toDateString();

    bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'FILL-MFG',
        'expires_at' => $expiry,
    ]);

    $batch = InventoryBatch::where('batch_number', 'FILL-MFG')->sole();
    expect($batch->manufactured_at)->toBeNull();

    bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'FILL-MFG',
        'manufactured_at' => $mfg,
    ]);

    $batch->refresh();
    expect($batch->manufactured_at->toDateString())->toBe($mfg);
    expect($batch->expires_at->toDateString())->toBe($expiry);

    $log = ActivityLog::where('module', 'inventory_batch')
        ->where('action', 'dates_filled')
        ->where('subject_id', $batch->id)
        ->sole();

    expect($log->properties['fields'])->toHaveKey('manufacture date');
    expect($log->properties['fields']['manufacture date']['to'])->toBe($mfg);
});

it('fills a missing expiry date on an existing batch', function (): void {
    $item = bdiItem();
    $mfg = now()->subDays(20)->toDateString();
    $expiry = now()->addDays(100)->toDateString();

    bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'FILL-EXP',
        'manufactured_at' => $mfg,
    ]);

    bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'FILL-EXP',
        'expires_at' => $expiry,
    ]);

    $batch = InventoryBatch::where('batch_number', 'FILL-EXP')->sole();
    expect($batch->manufactured_at->toDateString())->toBe($mfg);
    expect($batch->expires_at->toDateString())->toBe($expiry);
});

it('fills both missing dates when the first receipt had none', function (): void {
    $item = bdiItem();
    $mfg = now()->subDays(15)->toDateString();
    $expiry = now()->addDays(350)->toDateString();

    bdiReceive($this->warehouse, $item, $this->admin, ['batch_number' => 'FILL-BOTH']);

    $batch = InventoryBatch::where('batch_number', 'FILL-BOTH')->sole();
    expect($batch->manufactured_at)->toBeNull();
    expect($batch->expires_at)->toBeNull();

    bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'FILL-BOTH',
        'manufactured_at' => $mfg,
        'expires_at' => $expiry,
    ]);

    $batch->refresh();
    expect($batch->manufactured_at->toDateString())->toBe($mfg);
    expect($batch->expires_at->toDateString())->toBe($expiry);

    $log = ActivityLog::where('module', 'inventory_batch')
        ->where('action', 'dates_filled')
        ->where('subject_id', $batch->id)
        ->sole();
    expect($log->properties['fields'])->toHaveKeys(['manufacture date', 'expiry date']);
});

it('preserves matching dates without logging a fill', function (): void {
    $item = bdiItem();
    $line = [
        'batch_number' => 'MATCH-1',
        'manufactured_at' => now()->subDays(10)->toDateString(),
        'expires_at' => now()->addDays(90)->toDateString(),
    ];

    bdiReceive($this->warehouse, $item, $this->admin, $line, 10);
    bdiReceive($this->warehouse, $item, $this->admin, $line, 4);

    $batch = InventoryBatch::where('batch_number', 'MATCH-1')->sole();

    expect(ActivityLog::where('module', 'inventory_batch')
        ->where('action', 'dates_filled')
        ->where('subject_id', $batch->id)
        ->exists())->toBeFalse();
});

it('rejects a conflicting manufacture date and rolls back the whole confirmation', function (): void {
    $item = bdiItem();

    bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'CONF-MFG',
        'manufactured_at' => '2026-01-01',
        'expires_at' => now()->addDays(300)->toDateString(),
    ]);

    $po = bdiPo($this->warehouse, bdiSupplier(), $item, 10);
    $poItem = $po->items->first();

    $grn = app(ReceivingService::class)->createDraft($po, [
        'warehouse_id' => $this->warehouse->id,
        'received_date' => now()->toDateString(),
    ], [
        $poItem->id => [
            'received_quantity' => 10,
            'batch_number' => 'CONF-MFG',
            'manufactured_at' => '2026-02-01',
            'expires_at' => now()->addDays(300)->toDateString(),
        ],
    ], $this->admin);

    $grnId = $grn->id;
    $movementCount = StockMovement::count();

    expect(fn () => app(ReceivingService::class)->confirm($grn, $this->admin))
        ->toThrow(ValidationException::class);

    // Full rollback: GRN still draft, no movements, batch untouched.
    expect(GoodsReceipt::find($grnId)->status)->toBe(GrnStatus::Draft);
    expect(StockMovement::count())->toBe($movementCount);

    $batch = InventoryBatch::where('batch_number', 'CONF-MFG')->sole();
    expect($batch->manufactured_at->toDateString())->toBe('2026-01-01');
    expect((float) $batch->received_quantity)->toBe(10.0);
});

it('rejects a conflicting expiry date', function (): void {
    $item = bdiItem();

    bdiReceive($this->warehouse, $item, $this->admin, [
        'batch_number' => 'CONF-EXP',
        'expires_at' => now()->addDays(200)->toDateString(),
    ]);

    $po = bdiPo($this->warehouse, bdiSupplier(), $item, 10);
    $poItem = $po->items->first();

    $grn = app(ReceivingService::class)->createDraft($po, [
        'warehouse_id' => $this->warehouse->id,
        'received_date' => now()->toDateString(),
    ], [
        $poItem->id => [
            'received_quantity' => 10,
            'batch_number' => 'CONF-EXP',
            'expires_at' => now()->addDays(201)->toDateString(),
        ],
    ], $this->admin);

    expect(fn () => app(ReceivingService::class)->confirm($grn, $this->admin))
        ->toThrow(ValidationException::class);

    expect($grn->fresh()->status)->toBe(GrnStatus::Draft);
});
