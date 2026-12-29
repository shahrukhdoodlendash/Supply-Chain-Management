<?php

use App\Enums\DemandStatus;
use App\Enums\WarehouseType;
use App\Models\ActivityLog;
use App\Models\BranchDemand;
use App\Models\DemandTemplate;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->branch = Warehouse::create(['code' => 'DEM-BR', 'name' => 'Demand Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $this->otherBranch = Warehouse::create(['code' => 'DEM-BR2', 'name' => 'Other Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $this->central = Warehouse::create(['code' => 'DEM-CEN', 'name' => 'Central', 'type' => WarehouseType::Central, 'is_active' => true]);
});

function demItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'DEM-'.$n.'-'.uniqid(),
        'name' => 'Demand Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function demUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = []): User
{
    $user = User::create([
        'name' => 'DEM '.uniqid(),
        'username' => 'dem-'.uniqid(),
        'email' => 'dem-'.uniqid().'@test.dev',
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

function demPcs(): int
{
    return Unit::where('abbreviation', 'PCS')->first()->id;
}

function demKg(): int
{
    return Unit::where('abbreviation', 'KG')->first()->id;
}

function demPayload(Warehouse $branch, Item $item, array $overrides = []): array
{
    return array_merge([
        'warehouse_id' => $branch->id,
        'period' => '2026-W02',
        'notes' => 'Weekly demand',
        'lines' => [[
            'item_id' => $item->id,
            'unit_id' => demPcs(),
            'requested_quantity' => 10,
            'required_date' => '2026-02-01',
            'notes' => null,
        ]],
    ], $overrides);
}

function demTemplateWithLines(Item $item, float $qty = 5): DemandTemplate
{
    $template = DemandTemplate::create(['name' => 'TPL-'.uniqid(), 'is_active' => true]);
    $template->items()->create([
        'item_id' => $item->id,
        'unit_id' => demPcs(),
        'quantity' => $qty,
        'required_date' => '2026-02-05',
        'sort_order' => 1,
    ]);

    return $template->fresh('items');
}

// ---------------------------------------------------------------------
// Demand Templates
// ---------------------------------------------------------------------

test('template index requires permission and renders', function (): void {
    $viewer = demUser(['demand_templates.view']);
    DemandTemplate::create(['name' => 'Weekly Essentials', 'is_active' => true]);

    $this->actingAs($viewer)->get(route('demand-templates.index'))
        ->assertOk()->assertSee('Weekly Essentials');

    $this->actingAs(demUser())->get(route('demand-templates.index'))->assertForbidden();
});

test('template can be created with validated lines', function (): void {
    $item = demItem();
    $manager = demUser(['demand_templates.create', 'demand_templates.edit']);

    $this->actingAs($manager)->post(route('demand-templates.store'), [
        'name' => 'Monthly Restock',
        'description' => 'Standard monthly items',
        'is_active' => '1',
        'items' => [
            ['item_id' => $item->id, 'unit_id' => demPcs(), 'quantity' => 12.5, 'required_date' => '2026-03-01', 'sort_order' => 1],
        ],
    ])->assertRedirect();

    $template = DemandTemplate::where('name', 'Monthly Restock')->firstOrFail();
    expect($template->items)->toHaveCount(1)
        ->and((float) $template->items->first()->quantity)->toBe(12.5);
});

test('template rejects inactive item and incompatible unit', function (): void {
    $item = demItem();
    $inactive = demItem(['is_active' => false]);
    $manager = demUser(['demand_templates.create']);

    $this->actingAs($manager)->post(route('demand-templates.store'), [
        'name' => 'Bad Template',
        'items' => [['item_id' => $inactive->id, 'unit_id' => demPcs(), 'quantity' => 1]],
    ])->assertSessionHasErrors('items.0.item_id');

    $this->actingAs($manager)->post(route('demand-templates.store'), [
        'name' => 'Bad Template 2',
        'items' => [['item_id' => $item->id, 'unit_id' => demKg(), 'quantity' => 1]],
    ])->assertSessionHasErrors('items.0.unit_id');
});

test('template update replaces lines and toggle status works', function (): void {
    $itemA = demItem();
    $itemB = demItem();
    $editor = demUser(['demand_templates.edit']);
    $template = demTemplateWithLines($itemA, 5);

    $this->actingAs($editor)->put(route('demand-templates.update', $template), [
        'name' => $template->name,
        'is_active' => '1',
        'items' => [
            ['item_id' => $itemB->id, 'unit_id' => demPcs(), 'quantity' => 3, 'required_date' => null, 'sort_order' => 0],
        ],
    ])->assertRedirect();

    $template->refresh();
    expect($template->items)->toHaveCount(1)
        ->and($template->items->first()->item_id)->toBe($itemB->id);

    $this->actingAs($editor)->patch(route('demand-templates.toggle-status', $template))
        ->assertRedirect();
    expect($template->refresh()->is_active)->toBeFalse();
});

test('template can be soft deleted and demands keep history', function (): void {
    $item = demItem();
    $deleter = demUser(['demand_templates.delete', 'branch_demands.view', 'branch_demands.create']);
    $template = demTemplateWithLines($item);

    $this->actingAs($deleter)->delete(route('demand-templates.destroy', $template))
        ->assertRedirect(route('demand-templates.index'));

    expect(DemandTemplate::withTrashed()->find($template->id)->trashed())->toBeTrue();
});

// ---------------------------------------------------------------------
// Branch Demands — creation & lifecycle
// ---------------------------------------------------------------------

test('manual draft demand is created with lines and DEM number', function (): void {
    $item = demItem();
    $creator = demUser(['branch_demands.create', 'branch_demands.view']);

    $this->actingAs($creator)->post(route('branch-demands.store'), demPayload($this->branch, $item))
        ->assertRedirect();

    $demand = BranchDemand::firstOrFail();
    expect($demand->demand_number)->toBe('DEM-00001')
        ->and($demand->status)->toBe(DemandStatus::Draft)
        ->and($demand->items)->toHaveCount(1)
        ->and((float) $demand->items->first()->requested_quantity)->toBe(10.0);
});

test('demand numbers are sequential and unique', function (): void {
    $item = demItem();
    $creator = demUser(['branch_demands.create']);

    foreach ([1, 2, 3] as $i) {
        $this->actingAs($creator)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    }

    // Numbers derive from max(id)+1 inside a locked transaction (same
    // convention as PO/TI numbers). Rolled-back test transactions consume
    // auto-increment ids, so gaps can appear under RefreshDatabase —
    // assert format, uniqueness and ordering instead of exact sequence.
    $numbers = BranchDemand::orderBy('id')->pluck('demand_number')->all();
    expect($numbers)->toHaveCount(3)
        ->and(count(array_unique($numbers)))->toBe(3);

    foreach ($numbers as $number) {
        expect($number)->toMatch('/^DEM-\d{5}$/');
    }

    $suffixes = array_map(fn ($n) => (int) substr($n, 4), $numbers);
    expect($suffixes)->toBe(collect($suffixes)->sort()->values()->all());
});

test('draft demand can be edited and submitted', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create', 'branch_demands.edit', 'branch_demands.submit', 'branch_demands.view']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $demand = BranchDemand::firstOrFail();

    $this->actingAs($user)->put(route('branch-demands.update', $demand), demPayload($this->branch, $item, [
        'period' => '2026-W03',
        'lines' => [
            ['item_id' => $item->id, 'unit_id' => demPcs(), 'requested_quantity' => 25, 'required_date' => '2026-03-01', 'notes' => 'bumped'],
        ],
    ]))->assertRedirect();

    expect($demand->refresh()->period)->toBe('2026-W03')
        ->and((float) $demand->items()->first()->requested_quantity)->toBe(25.0);

    $this->actingAs($user)->post(route('branch-demands.submit', $demand))->assertRedirect();

    $demand->refresh();
    expect($demand->status)->toBe(DemandStatus::Submitted)
        ->and($demand->submitted_by)->toBe($user->id)
        ->and($demand->submitted_at)->not->toBeNull();
});

test('submitted demand is immutable', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create', 'branch_demands.edit', 'branch_demands.submit']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $demand = BranchDemand::firstOrFail();
    $this->actingAs($user)->post(route('branch-demands.submit', $demand));

    // Edit page and update are blocked server-side.
    $this->actingAs($user)->get(route('branch-demands.edit', $demand))->assertForbidden();
    $this->actingAs($user)->put(route('branch-demands.update', $demand), demPayload($this->branch, $item))->assertForbidden();

    // Deletion of submitted demand is rejected by the service.
    $this->actingAs($user)->delete(route('branch-demands.destroy', $demand))->assertSessionHasErrors('status');
    expect(BranchDemand::find($demand->id))->not->toBeNull();

    // Re-submit is rejected.
    $this->actingAs($user)->post(route('branch-demands.submit', $demand))->assertSessionHasErrors('status');
});

test('draft demand can be deleted but submitted cannot', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create', 'branch_demands.edit', 'branch_demands.submit']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $draft = BranchDemand::firstOrFail();
    $this->actingAs($user)->delete(route('branch-demands.destroy', $draft))->assertRedirect(route('branch-demands.index'));
    expect(BranchDemand::find($draft->id))->toBeNull()
        ->and(BranchDemand::withTrashed()->find($draft->id)->trashed())->toBeTrue();

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $submitted = BranchDemand::latest('id')->firstOrFail();
    $this->actingAs($user)->post(route('branch-demands.submit', $submitted));
    $this->actingAs($user)->delete(route('branch-demands.destroy', $submitted))->assertSessionHasErrors('status');
});

test('demand rejects invalid quantities, items, units and dates', function (): void {
    $item = demItem();
    $inactive = demItem(['is_active' => false]);
    $user = demUser(['branch_demands.create']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item, [
        'lines' => [['item_id' => $item->id, 'unit_id' => demPcs(), 'requested_quantity' => 0]],
    ]))->assertSessionHasErrors();

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item, [
        'lines' => [['item_id' => $inactive->id, 'unit_id' => demPcs(), 'requested_quantity' => 5]],
    ]))->assertSessionHasErrors();

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item, [
        'lines' => [['item_id' => $item->id, 'unit_id' => demKg(), 'requested_quantity' => 5]],
    ]))->assertSessionHasErrors();

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item, [
        'lines' => [['item_id' => $item->id, 'unit_id' => demPcs(), 'requested_quantity' => 5, 'required_date' => 'not-a-date']],
    ]))->assertSessionHasErrors();

    expect(BranchDemand::count())->toBe(0);
});

test('demand requires at least one line', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item, ['lines' => []]))
        ->assertSessionHasErrors('lines');
});

test('same item on multiple lines with different dates is allowed', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item, [
        'lines' => [
            ['item_id' => $item->id, 'unit_id' => demPcs(), 'requested_quantity' => 5, 'required_date' => '2026-02-01'],
            ['item_id' => $item->id, 'unit_id' => demPcs(), 'requested_quantity' => 7, 'required_date' => '2026-02-15'],
        ],
    ]))->assertRedirect();

    expect(BranchDemand::firstOrFail()->items)->toHaveCount(2);
});

// ---------------------------------------------------------------------
// Template-based creation & independence
// ---------------------------------------------------------------------

test('demand created from template copies lines independently', function (): void {
    $item = demItem();
    $template = demTemplateWithLines($item, 8);
    $user = demUser(['branch_demands.create', 'branch_demands.view']);

    $payload = demPayload($this->branch, $item, ['demand_template_id' => $template->id]);
    $payload['lines'][0]['requested_quantity'] = 20; // edited before save

    $this->actingAs($user)->post(route('branch-demands.store'), $payload)->assertRedirect();

    $demand = BranchDemand::firstOrFail();
    expect($demand->demand_template_id)->toBe($template->id)
        ->and((float) $demand->items->first()->requested_quantity)->toBe(20.0);

    // Template change must not affect the demand.
    $template->items()->update(['quantity' => 99]);
    $template->update(['name' => 'Renamed Template']);
    $demand->refresh();
    expect((float) $demand->items->first()->requested_quantity)->toBe(20.0);

    // Soft-deleting the template keeps the demand readable.
    $template->delete();
    $this->actingAs($user)->get(route('branch-demands.show', $demand))
        ->assertOk()->assertSee($demand->demand_number);
});

test('template lines api returns active template lines only', function (): void {
    $item = demItem();
    $template = demTemplateWithLines($item, 6);
    $inactive = demTemplateWithLines($item, 1);
    $inactive->update(['is_active' => false]);

    $user = demUser(['branch_demands.create']);

    $res = $this->actingAs($user)->getJson(route('branch-demands.api.template-lines', $template));
    $res->assertOk()->assertJsonPath('lines.0.requested_quantity', 6)
        ->assertJsonPath('lines.0.item_id', $item->id);

    $this->actingAs($user)->getJson(route('branch-demands.api.template-lines', $inactive))->assertNotFound();
    $this->actingAs(demUser())->getJson(route('branch-demands.api.template-lines', $template))->assertForbidden();
});

// ---------------------------------------------------------------------
// Authorization & branch scoping
// ---------------------------------------------------------------------

test('branch scoped user only sees and creates demands for own branch', function (): void {
    $item = demItem();
    $branchUser = demUser(['branch_demands.view', 'branch_demands.create'], 'branch', [$this->branch->id]);

    // Demand on own branch is visible.
    $this->actingAs($branchUser)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $own = BranchDemand::firstOrFail();

    // Demand on another branch is hidden from the list.
    $this->actingAs(demUser(['branch_demands.create']))->post(route('branch-demands.store'), demPayload($this->otherBranch, $item));
    $foreign = BranchDemand::where('id', '!=', $own->id)->firstOrFail();

    // Row-scoped assertions: flash toasts also contain demand numbers.
    $this->actingAs($branchUser)->get(route('branch-demands.index'))
        ->assertOk()
        ->assertSee('>'.$own->demand_number.'</td>', false)
        ->assertDontSee('>'.$foreign->demand_number.'</td>', false);

    $this->actingAs($branchUser)->get(route('branch-demands.show', $foreign))->assertForbidden();

    // Cannot create a demand for a branch they cannot access.
    $this->actingAs($branchUser)->post(route('branch-demands.store'), demPayload($this->otherBranch, $item))
        ->assertForbidden();
});

test('non-branch warehouse cannot receive a demand', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->central, $item))
        ->assertStatus(422);

    expect(BranchDemand::count())->toBe(0);
});

test('permissions are enforced on every demand action', function (): void {
    $item = demItem();
    $owner = demUser(['branch_demands.create', 'branch_demands.submit', 'branch_demands.edit']);

    $this->actingAs($owner)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $demand = BranchDemand::firstOrFail();

    $noPerms = demUser();
    $this->actingAs($noPerms)->get(route('branch-demands.index'))->assertForbidden();
    $this->actingAs($noPerms)->get(route('branch-demands.show', $demand))->assertForbidden();
    $this->actingAs($noPerms)->post(route('branch-demands.submit', $demand))->assertForbidden();
    $this->actingAs($noPerms)->delete(route('branch-demands.destroy', $demand))->assertForbidden();
});

// ---------------------------------------------------------------------
// Listing, filters, logging
// ---------------------------------------------------------------------

test('index filters by status, branch and search', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create', 'branch_demands.submit', 'branch_demands.view']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item, ['period' => 'Alpha']));
    $draft = BranchDemand::firstOrFail();

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->otherBranch, $item, ['period' => 'Beta']));
    $other = BranchDemand::latest('id')->firstOrFail();
    $this->actingAs($user)->post(route('branch-demands.submit', $other));

    // Row-scoped assertions avoid matching flash-toast text.
    $this->actingAs($user)->get(route('branch-demands.index', ['status' => 'draft']))
        ->assertOk()->assertSee('>'.$draft->demand_number.'</td>', false)->assertDontSee('>'.$other->demand_number.'</td>', false);

    $this->actingAs($user)->get(route('branch-demands.index', ['status' => 'submitted']))
        ->assertOk()->assertSee('>'.$other->demand_number.'</td>', false)->assertDontSee('>'.$draft->demand_number.'</td>', false);

    $this->actingAs($user)->get(route('branch-demands.index', ['warehouse_id' => $this->branch->id]))
        ->assertOk()->assertSee('>'.$draft->demand_number.'</td>', false)->assertDontSee('>'.$other->demand_number.'</td>', false);

    $this->actingAs($user)->get(route('branch-demands.index', ['search' => 'Alpha']))
        ->assertOk()->assertSee('>'.$draft->demand_number.'</td>', false);
});

test('demand lifecycle events are activity logged', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create', 'branch_demands.edit', 'branch_demands.submit']);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $demand = BranchDemand::firstOrFail();
    $this->actingAs($user)->post(route('branch-demands.submit', $demand));

    $actions = ActivityLog::where('module', 'branch_demands')->pluck('action')->all();
    expect($actions)->toContain('create')->toContain('submit');
});

// ---------------------------------------------------------------------
// Inventory isolation
// ---------------------------------------------------------------------

test('stage 5a demand operations never touch inventory', function (): void {
    $item = demItem();
    $user = demUser(['branch_demands.create', 'branch_demands.edit', 'branch_demands.submit']);
    $manager = demUser(['demand_templates.create', 'demand_templates.edit', 'demand_templates.delete']);

    $this->actingAs($manager)->post(route('demand-templates.store'), [
        'name' => 'Iso Template',
        'items' => [['item_id' => $item->id, 'unit_id' => demPcs(), 'quantity' => 4]],
    ]);

    $this->actingAs($user)->post(route('branch-demands.store'), demPayload($this->branch, $item));
    $demand = BranchDemand::firstOrFail();
    $this->actingAs($user)->put(route('branch-demands.update', $demand), demPayload($this->branch, $item));
    $this->actingAs($user)->post(route('branch-demands.submit', $demand));

    expect(StockMovement::count())->toBe(0)
        ->and(StockBalance::count())->toBe(0);
});
