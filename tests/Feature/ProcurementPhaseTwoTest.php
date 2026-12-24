<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\ReplenishmentPriority;
use App\Enums\ReplenishmentStatus;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemParTarget;
use App\Models\ProcurementTeam;
use App\Models\PurchaseOrder;
use App\Models\ReplenishmentSuggestion;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\SupplierWarehouseCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockBalanceProvider;
use App\Services\ReplenishmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->warehouse = Warehouse::create([
        'code' => 'WH-T1',
        'name' => 'Test Warehouse',
        'type' => 'central',
        'is_active' => true,
    ]);
});

function makeWarehouse(): Warehouse
{
    static $i = 0;
    $i++;

    return Warehouse::create([
        'code' => 'WH-A'.$i,
        'name' => 'Warehouse A'.$i,
        'type' => 'regional',
        'is_active' => true,
    ]);
}

function makeItem(array $overrides = []): Item
{
    static $sku = 0;
    $sku++;

    return Item::create(array_merge([
        'sku' => 'TST-'.$sku.'-'.uniqid(),
        'name' => 'Test Item '.$sku,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

// ---------------------------------------------------------------------------
// Authorization
// ---------------------------------------------------------------------------

it('blocks guests and unauthorized users from procurement pages', function (): void {
    $this->get('/procurement/replenishment')->assertRedirect('/login');

    $user = User::factory()->create(['is_active' => true]);

    $this->actingAs($user)->get('/procurement/replenishment')->assertForbidden();
    $this->actingAs($user)->get('/procurement/suppliers')->assertForbidden();
    $this->actingAs($user)->get('/procurement/purchase-orders')->assertForbidden();
    $this->actingAs($user)->get('/procurement/procurement-teams')->assertForbidden();
});

it('allows super admin to view procurement pages', function (): void {
    $this->actingAs($this->admin)->get('/procurement/replenishment')->assertOk();
    $this->get('/procurement/suppliers')->assertOk();
    $this->get('/procurement/purchase-orders')->assertOk();
    $this->get('/procurement/purchase-orders/drafts')->assertOk();
    $this->get('/procurement/procurement-teams')->assertOk();
});

// ---------------------------------------------------------------------------
// Suppliers
// ---------------------------------------------------------------------------

it('creates, updates and validates suppliers', function (): void {
    $this->actingAs($this->admin);

    $this->post('/procurement/suppliers', [
        'name' => 'Acme Supplies',
        'type' => 'distributor',
        'email' => 'sales@acme.test',
        'is_active' => '1',
    ])->assertRedirect();

    $supplier = Supplier::where('name', 'Acme Supplies')->firstOrFail();
    expect($supplier->code)->toStartWith('SUP-');
    expect($supplier->type->value)->toBe('distributor');

    // Duplicate code rejected
    $this->post('/procurement/suppliers', [
        'code' => $supplier->code,
        'name' => 'Other Supplier',
        'type' => 'other',
    ])->assertSessionHasErrors('code');

    // Invalid type rejected
    $this->post('/procurement/suppliers', [
        'name' => 'Bad Type',
        'type' => 'not-a-type',
    ])->assertSessionHasErrors('type');

    $this->put("/procurement/suppliers/{$supplier->id}", [
        'name' => 'Acme Supplies Ltd',
        'type' => 'manufacturer',
        'is_active' => '1',
    ])->assertRedirect();

    expect($supplier->fresh()->name)->toBe('Acme Supplies Ltd');
});

it('prevents deleting referenced suppliers', function (): void {
    $this->actingAs($this->admin);

    $supplier = Supplier::create([
        'code' => 'SUP-DEL', 'name' => 'Referenced Supplier', 'type' => 'other', 'is_active' => true,
    ]);
    $item = makeItem();
    SupplierItem::create([
        'supplier_id' => $supplier->id, 'item_id' => $item->id, 'status' => 'active',
    ]);

    $this->delete("/procurement/suppliers/{$supplier->id}")
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(Supplier::withTrashed()->find($supplier->id))->not->toBeNull();
});

// ---------------------------------------------------------------------------
// Assignments
// ---------------------------------------------------------------------------

it('manages supplier warehouse/category assignments with duplicate protection', function (): void {
    $this->actingAs($this->admin);

    $supplier = Supplier::create([
        'code' => 'SUP-ASG', 'name' => 'Assignment Supplier', 'type' => 'other', 'is_active' => true,
    ]);
    $warehouse = $this->warehouse;
    $category = ItemCategory::firstOrFail();

    $this->post("/procurement/suppliers/{$supplier->id}/assignments", [
        'warehouse_id' => $warehouse->id,
        'item_category_id' => $category->id,
        'effective_from' => '2026-01-01',
    ])->assertRedirect()->assertSessionHas('success');

    // Duplicate identical assignment rejected
    $this->post("/procurement/suppliers/{$supplier->id}/assignments", [
        'warehouse_id' => $warehouse->id,
        'item_category_id' => $category->id,
    ])->assertRedirect()->assertSessionHas('error');

    // Neither warehouse nor category rejected
    $this->post("/procurement/suppliers/{$supplier->id}/assignments", [])
        ->assertSessionHas('error');

    $assignment = SupplierWarehouseCategory::firstOrFail();
    expect($assignment->status)->toBe('active');

    $this->patch("/procurement/suppliers/{$supplier->id}/assignments/{$assignment->id}", [
        'status' => 'inactive',
    ])->assertRedirect();
    expect($assignment->fresh()->status)->toBe('inactive');
});

it('blocks assignments on inactive suppliers', function (): void {
    $this->actingAs($this->admin);

    $supplier = Supplier::create([
        'code' => 'SUP-INA', 'name' => 'Inactive Supplier', 'type' => 'other', 'is_active' => false,
    ]);

    $this->post("/procurement/suppliers/{$supplier->id}/assignments", [
        'warehouse_id' => $this->warehouse->id,
    ])->assertStatus(422);
});

// ---------------------------------------------------------------------------
// Sourcing
// ---------------------------------------------------------------------------

it('manages supplier item sourcing and preserves price history', function (): void {
    $this->actingAs($this->admin);

    $supplier = Supplier::create([
        'code' => 'SUP-SRC', 'name' => 'Sourcing Supplier', 'type' => 'other', 'is_active' => true,
    ]);
    $item = makeItem();

    $this->post("/procurement/suppliers/{$supplier->id}/items", [
        'item_id' => $item->id,
        'unit_price' => '10.5000',
        'min_order_quantity' => '5',
        'lead_time_days' => '7',
        'is_preferred' => '1',
    ])->assertRedirect()->assertSessionHas('success');

    $sourcing = SupplierItem::firstOrFail();
    expect((float) $sourcing->unit_price)->toBe(10.5);
    expect($sourcing->is_preferred)->toBeTrue();

    // Price change archives previous price
    $this->patch("/procurement/suppliers/{$supplier->id}/items/{$sourcing->id}", [
        'item_id' => $item->id,
        'unit_price' => '12.0000',
        'is_preferred' => '1',
    ])->assertRedirect();

    expect($sourcing->fresh()->priceHistory)->toHaveCount(1);
    expect((float) $sourcing->priceHistory->first()->unit_price)->toBe(10.5);
    expect((float) $sourcing->fresh()->unit_price)->toBe(12.0);
});

// ---------------------------------------------------------------------------
// Procurement Teams
// ---------------------------------------------------------------------------

it('creates teams with members, warehouses and categories', function (): void {
    $this->actingAs($this->admin);

    $member = User::factory()->create(['is_active' => true]);
    $warehouse = $this->warehouse;
    $category = ItemCategory::firstOrFail();

    $this->post('/procurement/procurement-teams', [
        'code' => 'prt-01',
        'name' => 'Central Buying',
        'team_lead_id' => $member->id,
        'member_ids' => [$member->id],
        'warehouse_ids' => [$warehouse->id],
        'category_ids' => [$category->id],
        'is_active' => '1',
    ])->assertRedirect();

    $team = ProcurementTeam::where('name', 'Central Buying')->firstOrFail();
    expect($team->code)->toBe('PRT-01');
    expect($team->members)->toHaveCount(1);
    expect($team->warehouses)->toHaveCount(1);
    expect($team->categories)->toHaveCount(1);

    // Duplicate code rejected
    $this->post('/procurement/procurement-teams', [
        'code' => 'PRT-01',
        'name' => 'Duplicate',
    ])->assertSessionHasErrors('code');
});

// ---------------------------------------------------------------------------
// Replenishment
// ---------------------------------------------------------------------------

it('computes replenishment suggestions from PAR targets', function (): void {
    $item = makeItem();
    $warehouse = $this->warehouse;

    ItemParTarget::create([
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'par_target' => 100,
        'min_quantity' => 10,
        'max_quantity' => 200,
        'reorder_threshold' => 30,
        'is_active' => true,
    ]);

    $this->app->instance(StockBalanceProvider::class, new class implements StockBalanceProvider
    {
        public function onHand(int $itemId, int $warehouseId): ?float
        {
            return 20.0;
        }

        public function reserved(int $itemId, int $warehouseId): ?float
        {
            return 5.0;
        }

        public function incoming(int $itemId, int $warehouseId): ?float
        {
            return 10.0;
        }
    });

    $result = app(ReplenishmentService::class)->refresh();
    expect($result['created'])->toBeGreaterThanOrEqual(1);

    $suggestion = ReplenishmentSuggestion::where('item_id', $item->id)->where('warehouse_id', $warehouse->id)->firstOrFail();

    // Available = 20 - 5 = 15; Projected = 15 + 10 = 25; Suggested = 100 - 25 = 75
    expect((float) $suggestion->projected_quantity)->toBe(25.0);
    expect((float) $suggestion->suggested_quantity)->toBe(75.0);
    // Projected 25 <= min 10? No. <= reorder 30? Yes → High
    expect($suggestion->priority)->toBe(ReplenishmentPriority::High);
    expect($suggestion->status)->toBe(ReplenishmentStatus::Pending);
});

it('suggests full par quantity with critical priority when stock is zero', function (): void {
    $item = makeItem();
    $warehouse = $this->warehouse;

    ItemParTarget::create([
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'par_target' => 50,
        'min_quantity' => 5,
        'reorder_threshold' => 15,
        'is_active' => true,
    ]);

    app(ReplenishmentService::class)->refresh();

    $suggestion = ReplenishmentSuggestion::where('item_id', $item->id)->firstOrFail();
    expect((float) $suggestion->on_hand_quantity)->toBe(0.0);
    expect((float) $suggestion->suggested_quantity)->toBe(50.0);
    expect($suggestion->priority)->toBe(ReplenishmentPriority::Critical);
});

it('does not duplicate suggestions and preserves dismissed records', function (): void {
    $item = makeItem();
    $warehouse = $this->warehouse;

    ItemParTarget::create([
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'par_target' => 50,
        'min_quantity' => 5,
        'reorder_threshold' => 15,
        'is_active' => true,
    ]);

    $service = app(ReplenishmentService::class);
    $service->refresh();
    $service->refresh();

    expect(ReplenishmentSuggestion::where('item_id', $item->id)->count())->toBe(1);

    $suggestion = ReplenishmentSuggestion::firstOrFail();
    $this->actingAs($this->admin)->post("/procurement/replenishment/{$suggestion->id}/dismiss", [
        'dismiss_reason' => 'Covered by contract',
    ])->assertRedirect();

    expect($suggestion->fresh()->status)->toBe(ReplenishmentStatus::Dismissed);
    expect($suggestion->fresh()->dismiss_reason)->toBe('Covered by contract');

    // Refresh keeps dismissed suggestion untouched
    $service->refresh();
    expect($suggestion->fresh()->status)->toBe(ReplenishmentStatus::Dismissed);
});

it('requires a reason to dismiss a suggestion', function (): void {
    $item = makeItem();
    $warehouse = $this->warehouse;

    ItemParTarget::create([
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'par_target' => 50,
        'is_active' => true,
    ]);

    app(ReplenishmentService::class)->refresh();
    $suggestion = ReplenishmentSuggestion::firstOrFail();

    $this->actingAs($this->admin)->post("/procurement/replenishment/{$suggestion->id}/dismiss", [])
        ->assertSessionHasErrors('dismiss_reason');
});

// ---------------------------------------------------------------------------
// Purchase Orders
// ---------------------------------------------------------------------------

function makeSupplier(string $code = 'SUP-PO'): Supplier
{
    return Supplier::firstOrCreate(
        ['code' => $code],
        ['name' => 'PO Supplier '.$code, 'type' => 'distributor', 'is_active' => true]
    );
}

function poPayload(Supplier $supplier, Item $item, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplier->id,
        'warehouse_id' => Warehouse::query()->firstOrFail()->id,
        'order_date' => '2026-12-23',
        'items' => [[
            'item_id' => $item->id,
            'unit_id' => $unit->id,
            'quantity' => '10',
            'unit_price' => '100',
            'discount_percent' => '10',
            'tax_percent' => '5',
        ]],
        'shipping_charges' => '50',
        'other_charges' => '0',
    ], $overrides);
}

it('creates a draft PO with server-calculated totals', function (): void {
    $this->actingAs($this->admin);

    $supplier = makeSupplier();
    $item = makeItem();
    $unit = Unit::where('abbreviation', 'PCS')->firstOrFail();

    // Client-sent bogus total must be ignored — server recalculates.
    $payload = poPayload($supplier, $item, $unit, ['grand_total' => '999999']);

    $this->post('/procurement/purchase-orders', $payload)->assertRedirect();

    $po = PurchaseOrder::firstOrFail();
    expect($po->status)->toBe(PurchaseOrderStatus::Draft);
    expect($po->po_number)->toStartWith('PO-');

    // gross 1000, discount 10% = 100, taxable 900, tax 5% = 45, line 945
    // subtotal (taxable) = 900, discount_total = 100, tax_total = 45
    // grand = 900 + 45 + 50 shipping = 995
    expect((float) $po->subtotal)->toBe(900.0);
    expect((float) $po->discount_total)->toBe(100.0);
    expect((float) $po->tax_total)->toBe(45.0);
    expect((float) $po->grand_total)->toBe(995.0);
    expect($po->items)->toHaveCount(1);
});

it('edits and submits draft purchase orders', function (): void {
    $this->actingAs($this->admin);

    $supplier = makeSupplier('SUP-PO2');
    $item = makeItem();
    $unit = Unit::where('abbreviation', 'PCS')->firstOrFail();

    $this->post('/procurement/purchase-orders', poPayload($supplier, $item, $unit))->assertRedirect();
    $po = PurchaseOrder::firstOrFail();

    // Edit draft
    $this->put("/procurement/purchase-orders/{$po->id}", poPayload($supplier, $item, $unit, [
        'items' => [[
            'item_id' => $item->id,
            'unit_id' => $unit->id,
            'quantity' => '5',
            'unit_price' => '200',
        ]],
        'shipping_charges' => '0',
    ]))->assertRedirect();

    $po->refresh();
    // gross 1000, no discount/tax → line 1000, grand 1000
    expect((float) $po->grand_total)->toBe(1000.0);

    // Submit
    $this->post("/procurement/purchase-orders/{$po->id}/submit")->assertRedirect();
    expect($po->fresh()->status)->toBe(PurchaseOrderStatus::Submitted);
    expect($po->fresh()->submitted_at)->not->toBeNull();

    // Submitted POs can no longer be edited or deleted
    $this->put("/procurement/purchase-orders/{$po->id}", poPayload($supplier, $item, $unit))->assertForbidden();
    $this->delete("/procurement/purchase-orders/{$po->id}")->assertForbidden();
});

it('duplicates a draft purchase order', function (): void {
    $this->actingAs($this->admin);

    $supplier = makeSupplier('SUP-PO3');
    $item = makeItem();
    $unit = Unit::where('abbreviation', 'PCS')->firstOrFail();

    $this->post('/procurement/purchase-orders', poPayload($supplier, $item, $unit))->assertRedirect();
    $po = PurchaseOrder::firstOrFail();

    $this->post("/procurement/purchase-orders/{$po->id}/duplicate")->assertRedirect();

    expect(PurchaseOrder::count())->toBe(2);
    $copy = PurchaseOrder::where('id', '!=', $po->id)->firstOrFail();
    expect($copy->status)->toBe(PurchaseOrderStatus::Draft);
    expect($copy->items)->toHaveCount(1);
    expect($copy->po_number)->not->toBe($po->po_number);
});

it('rejects purchase orders for inactive suppliers', function (): void {
    $this->actingAs($this->admin);

    $supplier = Supplier::create([
        'code' => 'SUP-OFF', 'name' => 'Off Supplier', 'type' => 'other', 'is_active' => false,
    ]);
    $item = makeItem();
    $unit = Unit::where('abbreviation', 'PCS')->firstOrFail();

    $this->post('/procurement/purchase-orders', poPayload($supplier, $item, $unit))
        ->assertSessionHasErrors('supplier_id');
});

it('validates PO requires at least one item', function (): void {
    $this->actingAs($this->admin);

    $supplier = makeSupplier('SUP-PO4');

    $this->post('/procurement/purchase-orders', [
        'supplier_id' => $supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'order_date' => '2026-12-23',
        'items' => [],
    ])->assertSessionHasErrors('items');
});

it('renders procurement detail and form pages', function (): void {
    $this->actingAs($this->admin);

    $supplier = makeSupplier('SUP-PAGE');
    $item = makeItem();
    $unit = Unit::where('abbreviation', 'PCS')->firstOrFail();

    $this->get("/procurement/suppliers/{$supplier->id}")->assertOk();
    $this->get("/procurement/suppliers/{$supplier->id}/edit")->assertOk();
    $this->get('/procurement/suppliers/create')->assertOk();

    $team = ProcurementTeam::create([
        'code' => 'PRT-PG', 'name' => 'Page Team', 'is_active' => true,
    ]);
    $this->get("/procurement/procurement-teams/{$team->id}")->assertOk();
    $this->get("/procurement/procurement-teams/{$team->id}/edit")->assertOk();

    $this->post('/procurement/purchase-orders', poPayload($supplier, $item, $unit))->assertRedirect();
    $po = PurchaseOrder::firstOrFail();

    $this->get("/procurement/purchase-orders/{$po->id}")->assertOk();
    $this->get("/procurement/purchase-orders/{$po->id}/edit")->assertOk();
    $this->get('/procurement/purchase-orders/create')->assertOk();
});

it('converts replenishment suggestions into draft POs', function (): void {
    $this->actingAs($this->admin);

    $supplier = makeSupplier('SUP-CONV');
    $item = makeItem();
    $warehouse = $this->warehouse;

    $suggestion = ReplenishmentSuggestion::create([
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'par_target' => 100,
        'min_quantity' => 10,
        'reorder_threshold' => 30,
        'on_hand_quantity' => 20,
        'reserved_quantity' => 0,
        'incoming_quantity' => 0,
        'projected_quantity' => 20,
        'suggested_quantity' => 80,
        'priority' => 'high',
        'status' => 'pending',
        'preferred_supplier_id' => $supplier->id,
    ]);

    $this->post('/procurement/replenishment/draft-po', [
        'suggestion_ids' => [$suggestion->id],
    ])->assertRedirect(route('procurement.purchase-orders.drafts'));

    $po = PurchaseOrder::firstOrFail();
    expect($po->status)->toBe(PurchaseOrderStatus::Draft);
    expect($po->items)->toHaveCount(1);
    expect((float) $po->items->first()->quantity)->toBe(80.0);

    expect($suggestion->fresh()->status)->toBe(ReplenishmentStatus::Converted);
    expect($suggestion->fresh()->purchase_order_id)->toBe($po->id);
});
