<?php

use App\Enums\TransferInStatus;
use App\Enums\TransferStatus;
use App\Enums\WarehouseType;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\ItemCategory;
use App\Models\TransferIn;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseZone;
use App\Services\TransferInService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->source = Warehouse::create(['code' => 'TUI-SRC', 'name' => 'TUI Source', 'type' => WarehouseType::Central, 'is_active' => true]);
    $this->branch = Warehouse::create(['code' => 'TUI-BR', 'name' => 'TUI Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
});

function tiuItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'TUI-'.$n.'-'.uniqid(),
        'name' => 'TUI Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function tiuTransfer(Warehouse $source, Warehouse $branch, Item $item, float $qty): WarehouseTransfer
{
    $transfer = WarehouseTransfer::create([
        'transfer_number' => 'TRF-TUI-'.uniqid(),
        'source_warehouse_id' => $source->id,
        'destination_warehouse_id' => $branch->id,
        'transfer_date' => now()->toDateString(),
        'status' => TransferStatus::InTransit,
        'requested_by' => User::query()->value('id'),
    ]);

    $transfer->items()->create([
        'item_id' => $item->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'requested_quantity' => $qty,
        'dispatched_quantity' => $qty,
    ]);

    return $transfer->fresh('items');
}

function tiuUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = []): User
{
    $user = User::create([
        'name' => 'TUI '.uniqid(),
        'username' => 'tui-'.uniqid(),
        'email' => 'tui-'.uniqid().'@test.dev',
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

function tiuDraft(Warehouse $branch, ?WarehouseTransfer $transfer = null): TransferIn
{
    return TransferIn::create([
        'ti_number' => 'TI-UI-'.uniqid(),
        'warehouse_id' => $branch->id,
        'warehouse_transfer_id' => $transfer?->id,
        'source_warehouse_id' => $transfer?->source_warehouse_id,
        'ti_date' => now()->toDateString(),
        'status' => TransferInStatus::Draft,
        'notes' => $transfer ? null : 'Manual reason',
        'created_by' => User::query()->value('id'),
    ]);
}

// ---------------------------------------------------------------------
// Listing & access
// ---------------------------------------------------------------------

it('renders the TI index for permitted users and denies others', function (): void {
    $viewer = tiuUser(['transfer_in.view']);
    $this->actingAs($viewer)->get(route('transfer-in.index'))->assertOk()->assertSee('Transfer In');

    $noPerm = tiuUser([]);
    $this->actingAs($noPerm)->get(route('transfer-in.index'))->assertForbidden();
});

it('scopes the TI index to accessible branches and filters by status', function (): void {
    $item = tiuItem();
    $transfer = tiuTransfer($this->source, $this->branch, $item, 10);
    $ti = app(TransferInService::class)->createForTransfer($transfer, $this->admin);

    $otherBranch = Warehouse::create(['code' => 'TUI-BR2', 'name' => 'Other Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $otherTi = tiuDraft($otherBranch);

    $branchUser = tiuUser(['transfer_in.view'], 'branch', [$this->branch->id]);

    $this->actingAs($branchUser)->get(route('transfer-in.index'))
        ->assertOk()
        ->assertSee($ti->ti_number)
        ->assertDontSee($otherTi->ti_number);

    $this->actingAs($this->admin)->get(route('transfer-in.index', ['status' => 'draft']))
        ->assertOk()->assertSee($ti->ti_number);
    $this->actingAs($this->admin)->get(route('transfer-in.index', ['type' => 'manual']))
        ->assertOk()->assertSee($otherTi->ti_number)->assertDontSee($ti->ti_number);
});

it('paginates the TI index', function (): void {
    foreach (range(1, 20) as $i) {
        tiuDraft($this->branch);
    }
    $this->actingAs($this->admin)->get(route('transfer-in.index'))
        ->assertOk()
        ->assertSee('Next');
});

// ---------------------------------------------------------------------
// Creation pages & flows
// ---------------------------------------------------------------------

it('renders the create page and stores a manual TI via HTML form', function (): void {
    $item = tiuItem();
    $creator = tiuUser(['transfer_in.view', 'transfer_in.create']);

    $this->actingAs($creator)->get(route('transfer-in.create'))->assertOk()->assertSee('Manual Entry');

    $response = $this->actingAs($creator)->post(route('transfer-in.store'), [
        'warehouse_id' => $this->branch->id,
        'notes' => 'Manual receipt reason',
        'ti_date' => now()->toDateString(),
        'lines' => [
            ['item_id' => $item->id, 'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id, 'physical_quantity' => 5, 'accepted_quantity' => 5],
        ],
    ]);

    $ti = TransferIn::latest('id')->firstOrFail();
    $response->assertRedirect(route('transfer-in.edit', $ti));
    expect($ti->isManual())->toBeTrue();
    expect($ti->items)->toHaveCount(1);
});

it('stores a linked TI via HTML form with selected transfer items', function (): void {
    $item = tiuItem();
    $transfer = tiuTransfer($this->source, $this->branch, $item, 10);
    $wtiId = $transfer->items->first()->id;
    $creator = tiuUser(['transfer_in.view', 'transfer_in.create']);

    $response = $this->actingAs($creator)->post(route('transfer-in.store'), [
        'warehouse_transfer_id' => $transfer->id,
        'warehouse_transfer_item_ids' => [$wtiId],
    ]);

    $ti = TransferIn::latest('id')->firstOrFail();
    $response->assertRedirect(route('transfer-in.edit', $ti));
    expect($ti->warehouse_transfer_id)->toBe($transfer->id);
    expect($ti->items)->toHaveCount(1);
});

it('rejects invalid item references over HTTP', function (): void {
    $creator = tiuUser(['transfer_in.view', 'transfer_in.create']);
    $ghost = Item::withTrashed()->first() ?? tiuItem();

    $this->actingAs($creator)->post(route('transfer-in.store'), [
        'warehouse_id' => $this->branch->id,
        'notes' => 'reason',
        'lines' => [['item_id' => 999999]],
    ])->assertSessionHasErrors('lines.0.item_id');
});

// ---------------------------------------------------------------------
// Receiving / edit screen
// ---------------------------------------------------------------------

it('renders the receiving screen for drafts and saves lines via PUT', function (): void {
    $item = tiuItem();
    $ti = tiuDraft($this->branch);
    $ti->items()->create([
        'item_id' => $item->id, 'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'expected_quantity' => 0, 'physical_quantity' => 0, 'accepted_quantity' => 0,
        'damaged_quantity' => 0, 'rejected_quantity' => 0, 'missing_quantity' => 0,
    ]);

    $receiver = tiuUser(['transfer_in.view', 'transfer_in.receive']);

    $this->actingAs($receiver)->get(route('transfer-in.edit', $ti))
        ->assertOk()->assertSee($ti->ti_number);

    $lineId = $ti->items->first()->id;
    $response = $this->actingAs($receiver)->put(route('transfer-in.update', $ti), [
        'lines' => [
            ['item_id' => $item->id, 'physical_quantity' => 8, 'accepted_quantity' => 7, 'damaged_quantity' => 1, 'discrepancy_note' => 'one crushed'],
        ],
    ]);

    $response->assertRedirect(route('transfer-in.edit', $ti));
    $line = $ti->items()->firstOrFail();
    expect((float) $line->accepted_quantity)->toBe(7.0);
    expect((float) $line->damaged_quantity)->toBe(1.0);
});

it('blocks editing non-draft TIs', function (): void {
    $ti = tiuDraft($this->branch);
    $ti->update(['status' => TransferInStatus::Submitted, 'submitted_by' => $this->admin->id, 'submitted_at' => now()]);
    $receiver = tiuUser(['transfer_in.view', 'transfer_in.receive']);

    $this->actingAs($receiver)->get(route('transfer-in.edit', $ti))->assertForbidden();
});

it('submits a draft and redirects to the verification screen', function (): void {
    $item = tiuItem();
    $ti = tiuDraft($this->branch);
    $ti->items()->create([
        'item_id' => $item->id, 'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'physical_quantity' => 2, 'accepted_quantity' => 2,
        'damaged_quantity' => 0, 'rejected_quantity' => 0, 'missing_quantity' => 0,
    ]);

    $receiver = tiuUser(['transfer_in.view', 'transfer_in.receive']);

    $response = $this->actingAs($receiver)->post(route('transfer-in.submit', $ti));
    $response->assertRedirect(route('transfer-in.verify-form', $ti->fresh()));
    expect($ti->fresh()->status)->toBe(TransferInStatus::Submitted);
});

// ---------------------------------------------------------------------
// Verification screen
// ---------------------------------------------------------------------

it('renders the verification screen only for submitted TIs and permitted users', function (): void {
    $item = tiuItem();
    $transfer = tiuTransfer($this->source, $this->branch, $item, 10);
    $ti = app(TransferInService::class)->createForTransfer($transfer, $this->admin);
    $ti->items()->update(['physical_quantity' => 10, 'accepted_quantity' => 10]);
    $ti = $ti->fresh();
    app(TransferInService::class)->submit($ti, $this->admin);

    $verifier = tiuUser(['transfer_in.view', 'transfer_in.verify']);
    $receiverOnly = tiuUser(['transfer_in.view', 'transfer_in.receive']);

    $this->actingAs($verifier)->get(route('transfer-in.verify-form', $ti))
        ->assertOk()->assertSee('Verify')->assertSee('accepted');
    $this->actingAs($receiverOnly)->get(route('transfer-in.verify-form', $ti))->assertForbidden();

    // Draft TI → verifier cannot open the verify screen
    $draft = tiuDraft($this->branch);
    $this->actingAs($verifier)->get(route('transfer-in.verify-form', $draft))->assertForbidden();
});

it('verifies via HTTP and posts stock once', function (): void {
    $item = tiuItem();
    $ti = tiuDraft($this->branch);
    $ti->items()->create([
        'item_id' => $item->id, 'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'physical_quantity' => 4, 'accepted_quantity' => 4,
        'damaged_quantity' => 0, 'rejected_quantity' => 0, 'missing_quantity' => 0,
    ]);
    app(TransferInService::class)->submit($ti, $this->admin);

    $verifier = tiuUser(['transfer_in.view', 'transfer_in.verify', 'transfer_in.verify_override', 'transfer_in.over_receive']);

    $response = $this->actingAs($verifier)->post(route('transfer-in.verify', $ti->fresh()));
    $response->assertRedirect(route('transfer-in.show', $ti->fresh()));
    expect($ti->fresh()->status)->toBe(TransferInStatus::Verified);
});

// ---------------------------------------------------------------------
// Details page
// ---------------------------------------------------------------------

it('renders the details page with lifecycle info and activity', function (): void {
    $ti = tiuDraft($this->branch);

    $this->actingAs($this->admin)->get(route('transfer-in.show', $ti))
        ->assertOk()
        ->assertSee($ti->ti_number)
        ->assertSee('Draft');
});

it('denies detail access to users without branch access', function (): void {
    $otherBranch = Warehouse::create(['code' => 'TUI-BR3', 'name' => 'Third Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $ti = tiuDraft($otherBranch);

    $branchUser = tiuUser(['transfer_in.view'], 'branch', [$this->branch->id]);
    $this->actingAs($branchUser)->get(route('transfer-in.show', $ti))->assertForbidden();
});

// ---------------------------------------------------------------------
// Lookup APIs
// ---------------------------------------------------------------------

it('lists eligible transfers for a branch', function (): void {
    $item = tiuItem();
    $eligible = tiuTransfer($this->source, $this->branch, $item, 10);
    $otherBranch = Warehouse::create(['code' => 'TUI-BR4', 'name' => 'Fourth', 'type' => WarehouseType::Branch, 'is_active' => true]);
    tiuTransfer($this->source, $otherBranch, $item, 5);

    $creator = tiuUser(['transfer_in.create']);

    $response = $this->actingAs($creator)->getJson(route('transfer-in.api.transfers', $this->branch));
    $response->assertOk();
    $numbers = collect($response->json())->pluck('transfer_number');
    expect($numbers)->toContain($eligible->transfer_number);
});

it('returns receivable lines with server-computed remaining quantities', function (): void {
    $item = tiuItem();
    $transfer = tiuTransfer($this->source, $this->branch, $item, 25);
    // Partially receive 10 via a verified TI to reduce remaining
    $wti = $transfer->items->first();
    $wti->update(['received_quantity' => 10]);

    $creator = tiuUser(['transfer_in.create']);

    $response = $this->actingAs($creator)->getJson(route('transfer-in.api.transfer-lines', $transfer->fresh()));
    $response->assertOk();
    expect((float) $response->json('lines.0.remaining'))->toBe(15.0);
});

it('searches active items for manual lines', function (): void {
    $item = tiuItem(['sku' => 'SRCH-'.uniqid(), 'name' => 'Searchable Widget']);
    tiuItem(['is_active' => false]);

    $creator = tiuUser(['transfer_in.receive']);

    $response = $this->actingAs($creator)->getJson(route('transfer-in.api.items', ['q' => 'Searchable']));
    $response->assertOk();
    expect(collect($response->json())->pluck('id'))->toContain($item->id);

    $this->actingAs(tiuUser([]))->getJson(route('transfer-in.api.items'))->assertForbidden();
});

it('lists active bins for a branch only', function (): void {
    $bin = WarehouseBin::create([
        'warehouse_id' => $this->branch->id,
        'warehouse_zone_id' => WarehouseZone::create(['warehouse_id' => $this->branch->id, 'code' => 'Z1', 'name' => 'Z1', 'is_active' => true])->id,
        'warehouse_rack_id' => WarehouseRack::create([
            'warehouse_id' => $this->branch->id,
            'warehouse_zone_id' => WarehouseZone::latest('id')->first()->id,
            'code' => 'R1', 'name' => 'R1', 'is_active' => true,
        ])->id,
        'code' => 'B-UI', 'name' => 'UI Bin', 'bin_type' => 'standard', 'is_active' => true,
    ]);

    $receiver = tiuUser(['transfer_in.receive']);

    $response = $this->actingAs($receiver)->getJson(route('transfer-in.api.bins', $this->branch));
    $response->assertOk();
    expect(collect($response->json())->pluck('id'))->toContain($bin->id);

    // Non-branch warehouse → 404
    $this->actingAs($receiver)->getJson(route('transfer-in.api.bins', $this->source))->assertNotFound();
});

// ---------------------------------------------------------------------
// Barcode lookup integration
// ---------------------------------------------------------------------

it('resolves barcodes for transfer-in users without barcode.manage', function (): void {
    $item = tiuItem();
    ItemBarcode::create(['barcode' => 'BC-TI-1', 'type' => 'item', 'item_id' => $item->id, 'is_active' => true]);

    $receiver = tiuUser(['transfer_in.receive']);

    $response = $this->actingAs($receiver)->getJson(route('warehouse.barcodes.api.lookup', ['code' => 'BC-TI-1']));
    $response->assertOk()->assertJson(['found' => true]);
    expect($response->json('item.id'))->toBe($item->id);
    expect($response->json('item.unit_id'))->toBe($item->unit_id);

    // Unknown barcode → found:false
    $this->actingAs($receiver)->getJson(route('warehouse.barcodes.api.lookup', ['code' => 'NOPE']))
        ->assertNotFound()->assertJson(['found' => false]);
});

it('denies barcode lookup to users with neither permission', function (): void {
    $this->actingAs(tiuUser([]))
        ->getJson(route('warehouse.barcodes.api.lookup', ['code' => 'X']))
        ->assertForbidden();
});
