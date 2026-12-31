<?php

use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
use App\Enums\WarehouseType;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Services\StockLedgerService;
use App\Services\TransferService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->source = Warehouse::create([
        'code' => 'WH-SRC',
        'name' => 'Source Warehouse',
        'type' => WarehouseType::Central,
        'is_active' => true,
    ]);
    $this->dest = Warehouse::create([
        'code' => 'WH-DEST',
        'name' => 'Destination Warehouse',
        'type' => WarehouseType::Central,
        'is_active' => true,
    ]);
});

afterEach(function (): void {
    $this->travelBack();
});

function wteItem(): Item
{
    static $sku = 0;
    $sku++;

    return Item::create([
        'sku' => 'WTE-'.$sku.'-'.uniqid(),
        'name' => 'WTE Item '.$sku,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ]);
}

function wteTransfer(Warehouse $source, Warehouse $dest, Item $item, float $qty = 10, ?InventoryBatch $batch = null): WarehouseTransfer
{
    $transfer = WarehouseTransfer::create([
        'transfer_number' => 'TRF-WTE-'.uniqid(),
        'source_warehouse_id' => $source->id,
        'destination_warehouse_id' => $dest->id,
        'status' => TransferStatus::Approved,
        'transfer_date' => now()->toDateString(),
        'created_by' => User::where('email', 'admin@gmail.com')->value('id'),
    ]);

    WarehouseTransferItem::create([
        'warehouse_transfer_id' => $transfer->id,
        'item_id' => $item->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'requested_quantity' => $qty,
        'inventory_batch_id' => $batch?->id,
    ]);

    return $transfer->load('items');
}

function wteOnHand(Warehouse $warehouse, Item $item, InventoryBatch $batch, float $qty): void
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
// Warehouse Transfer Expiry Enforcement
// ---------------------------------------------------------------------------

it('receives non-expired batch normally into on_hand', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-NORMAL',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(300)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    $receipts = [
        $transfer->items->first()->id => ['received' => 10],
    ];

    app(TransferService::class)->receive($transfer->fresh(), $receipts, $this->admin);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Received);

    $balance = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->dest->id)
        ->where('inventory_batch_id', $batch->id)
        ->sole();

    expect((float) $balance->on_hand_quantity)->toBe(10.0);
    expect((float) $balance->qc_hold_quantity)->toBe(0.0);
});

it('receives batch expiring today normally into on_hand', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-TODAY',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    $receipts = [
        $transfer->items->first()->id => ['received' => 10],
    ];

    app(TransferService::class)->receive($transfer->fresh(), $receipts, $this->admin);

    $balance = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->dest->id)
        ->where('inventory_batch_id', $batch->id)
        ->sole();

    expect((float) $balance->on_hand_quantity)->toBe(10.0);
    expect((float) $balance->qc_hold_quantity)->toBe(0.0);
});

it('blocks receipt of expired batch without authorization', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-EXPIRED',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $receipts = [
        $transfer->items->first()->id => ['received' => 10],
    ];

    // Create a user without transfers.receive_expired permission
    $officer = User::create([
        'name' => 'Warehouse Officer',
        'email' => 'officer@test.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);
    $officer->assignRole('Warehouse Officer');

    expect(fn () => app(TransferService::class)->receive($transfer->fresh(), $receipts, $officer))
        ->toThrow(ValidationException::class, 'transfers.receive_expired');
});

it('blocks receipt of expired batch with authorization but no reason', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-EXPIRED-NO-REASON',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $receipts = [
        $transfer->items->first()->id => ['received' => 10, 'expiry_exception_reason' => ''],
    ];

    expect(fn () => app(TransferService::class)->receive($transfer->fresh(), $receipts, $this->admin))
        ->toThrow(ValidationException::class, 'reason is required');
});

it('receives expired batch with authorization and reason into qc_hold', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-EXPIRED-QC',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $receipts = [
        $transfer->items->first()->id => ['received' => 10, 'expiry_exception_reason' => 'Supplier authorized sale despite expiry'],
    ];

    app(TransferService::class)->receive($transfer->fresh(), $receipts, $this->admin);

    $balance = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->dest->id)
        ->where('inventory_batch_id', $batch->id)
        ->sole();

    expect((float) $balance->on_hand_quantity)->toBe(0.0);
    expect((float) $balance->qc_hold_quantity)->toBe(10.0);
});

it('expired quantity never increases destination on_hand', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-NO-ONHAND',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $receipts = [
        $transfer->items->first()->id => ['received' => 10, 'expiry_exception_reason' => 'Authorized'],
    ];

    app(TransferService::class)->receive($transfer->fresh(), $receipts, $this->admin);

    $onHand = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->dest->id)
        ->where('inventory_batch_id', $batch->id)
        ->sum('on_hand_quantity');

    expect((float) $onHand)->toBe(0.0);
});

it('batch expires while in transit - receipt-time check catches it', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-IN-TRANSIT',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $receipts = [
        $transfer->items->first()->id => ['received' => 10, 'expiry_exception_reason' => 'Expired in transit'],
    ];

    app(TransferService::class)->receive($transfer->fresh(), $receipts, $this->admin);

    $balance = StockBalance::where('item_id', $item->id)
        ->where('warehouse_id', $this->dest->id)
        ->where('inventory_batch_id', $batch->id)
        ->sole();

    expect((float) $balance->on_hand_quantity)->toBe(0.0);
    expect((float) $balance->qc_hold_quantity)->toBe(10.0);
});

it('partial accepted and rejected quantities remain correct', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-PARTIAL',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $receipts = [
        $transfer->items->first()->id => [
            'received' => 7,
            'damaged' => 2,
            'shortage' => 1,
            'expiry_exception_reason' => 'Partial receipt authorized',
        ],
    ];

    app(TransferService::class)->receive($transfer->fresh(), $receipts, $this->admin);

    $wti = $transfer->items->first()->fresh();
    expect((float) $wti->received_quantity)->toBe(7.0);
    expect((float) $wti->damaged_quantity)->toBe(2.0);
    expect((float) $wti->shortage_quantity)->toBe(1.0);
});

it('transaction rollback prevents partial receipt on validation failure', function (): void {
    $item = wteItem();
    $batch = InventoryBatch::create([
        'batch_number' => 'WTE-ROLLBACK',
        'item_id' => $item->id,
        'warehouse_id' => $this->source->id,
        'expires_at' => now()->addDays(5)->toDateString(),
        'received_quantity' => 0,
        'status' => 'active',
    ]);

    wteOnHand($this->source, $item, $batch, 20);
    $transfer = wteTransfer($this->source, $this->dest, $item, 10, $batch);

    app(TransferService::class)->dispatch($transfer, $this->admin);

    // Travel past expiry date
    $this->travel(10)->days();

    $movementCount = StockMovement::count();

    $receipts = [
        $transfer->items->first()->id => ['received' => 10],
    ];

    // No authorization - should fail and rollback
    $officer = User::create([
        'name' => 'Warehouse Officer',
        'email' => 'officer-rollback@test.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);
    $officer->assignRole('Warehouse Officer');

    expect(fn () => app(TransferService::class)->receive($transfer->fresh(), $receipts, $officer))
        ->toThrow(ValidationException::class);

    // Verify rollback: no new movements, transfer status unchanged
    expect(StockMovement::count())->toBe($movementCount);
    expect($transfer->fresh()->status)->toBe(TransferStatus::InTransit);
});
