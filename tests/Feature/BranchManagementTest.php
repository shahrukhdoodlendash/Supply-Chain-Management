<?php

use App\Enums\AccessScope;
use App\Enums\WarehouseType;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
});

function brUser(AccessScope $scope, array $warehouseIds = [], array $roleNames = ['Viewer']): User
{
    $user = User::create([
        'name' => 'BR '.uniqid(),
        'username' => 'br-'.uniqid(),
        'email' => 'br-'.uniqid().'@test.dev',
        'password' => bcrypt('password'),
        'access_scope' => $scope->value,
        'is_active' => true,
    ]);
    $user->syncRoles($roleNames);
    $user->warehouses()->sync($warehouseIds);

    return $user;
}

function brBranch(array $overrides = []): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(array_merge([
        'code' => 'BR-T-'.$n.'-'.uniqid(),
        'name' => 'Test Branch '.$n,
        'type' => WarehouseType::Branch,
        'is_active' => true,
    ], $overrides));
}

// ---------------------------------------------------------------------
// CRUD & type enforcement
// ---------------------------------------------------------------------

it('lets authorized users create a branch with type forced to branch', function (): void {
    $this->actingAs($this->admin);

    $this->post(route('branches.store'), [
        'code' => 'br-001',
        'name' => 'Downtown Branch',
        'contact_person' => 'Jane Manager',
        'contact_number' => '555-0100',
        'is_active' => '1',
    ])->assertRedirect();

    $branch = Warehouse::where('code', 'BR-001')->sole();
    expect($branch->type)->toBe(WarehouseType::Branch);
    expect($branch->is_active)->toBeTrue();
});

it('hides non-branch warehouses behind the branches module', function (): void {
    $central = Warehouse::create(['code' => 'WH-CENT', 'name' => 'Central', 'type' => WarehouseType::Central, 'is_active' => true]);

    $this->actingAs($this->admin)
        ->get(route('branches.show', $central))
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->get(route('branches.edit', $central))
        ->assertNotFound();

    // And the index never lists it.
    $this->actingAs($this->admin)
        ->get(route('branches.index'))
        ->assertOk()
        ->assertDontSee('WH-CENT');
});

it('updates branch details without changing type', function (): void {
    $branch = brBranch();

    $this->actingAs($this->admin)
        ->put(route('branches.update', $branch), [
            'code' => $branch->code,
            'name' => 'Renamed Branch',
            'manager_id' => $this->admin->id,
            'is_active' => '1',
        ])
        ->assertRedirect(route('branches.show', $branch));

    $branch->refresh();
    expect($branch->name)->toBe('Renamed Branch');
    expect($branch->type)->toBe(WarehouseType::Branch);
    expect($branch->manager_id)->toBe($this->admin->id);
});

it('toggles branch activation', function (): void {
    $branch = brBranch(['is_active' => true]);

    $this->actingAs($this->admin)
        ->patchJson(route('branches.toggle-status', $branch), ['is_active' => '0'])
        ->assertOk();

    expect($branch->fresh()->is_active)->toBeFalse();
});

// ---------------------------------------------------------------------
// Employee assignment
// ---------------------------------------------------------------------

it('assigns and removes branch employees via warehouse access', function (): void {
    $branch = brBranch();
    $employee = brUser(AccessScope::Branch, [], ['Viewer']);

    $this->actingAs($this->admin)
        ->post(route('branches.employees.store', $branch), ['user_id' => $employee->id])
        ->assertRedirect();

    expect($branch->users()->where('users.id', $employee->id)->exists())->toBeTrue();
    expect($employee->fresh()->accessibleWarehouseIds())->toBe([$branch->id]);

    $this->actingAs($this->admin)
        ->delete(route('branches.employees.destroy', [$branch, $employee]))
        ->assertRedirect();

    expect($branch->users()->where('users.id', $employee->id)->exists())->toBeFalse();
    expect($employee->fresh()->accessibleWarehouseIds())->toBe([]);
});

it('prevents removing the branch manager as an employee', function (): void {
    $manager = brUser(AccessScope::Branch);
    $branch = brBranch(['manager_id' => $manager->id]);
    $branch->users()->attach($manager->id);

    $this->actingAs($this->admin)
        ->delete(route('branches.employees.destroy', [$branch, $manager]))
        ->assertSessionHas('error');

    expect($branch->users()->where('users.id', $manager->id)->exists())->toBeTrue();
});

// ---------------------------------------------------------------------
// Access enforcement
// ---------------------------------------------------------------------

it('limits branch-scoped users to their assigned branches', function (): void {
    $mine = brBranch(['name' => 'My Branch']);
    $other = brBranch(['name' => 'Other Branch']);
    $user = brUser(AccessScope::Branch, [$mine->id], ['Branch Manager']);

    $this->actingAs($user)
        ->get(route('branches.index'))
        ->assertOk()
        ->assertSee('My Branch')
        ->assertDontSee('Other Branch');

    $this->actingAs($user)->get(route('branches.show', $mine))->assertOk();
    $this->actingAs($user)->get(route('branches.show', $other))->assertForbidden();
    $this->actingAs($user)->get(route('branches.edit', $other))->assertForbidden();
});

it('denies branch management to users without permission or scope', function (): void {
    $branch = brBranch();
    $noPerms = User::factory()->create(['is_active' => true]); // org scope, zero permissions

    $this->actingAs($noPerms)->get(route('branches.index'))->assertForbidden();
    $this->actingAs($noPerms)->get(route('branches.show', $branch))->assertForbidden();
    $this->actingAs($noPerms)->post(route('branches.store'), [
        'code' => 'X-1', 'name' => 'Nope',
    ])->assertForbidden();
});

it('blocks warehouse-scoped users assigned only non-branch warehouses', function (): void {
    $central = Warehouse::create(['code' => 'WH-NB', 'name' => 'Central NB', 'type' => WarehouseType::Central, 'is_active' => true]);
    $user = brUser(AccessScope::Warehouse, [$central->id], ['Viewer']);

    $this->actingAs($user)
        ->get(route('branches.index'))
        ->assertOk()
        ->assertDontSee($central->code);
});

// ---------------------------------------------------------------------
// Deletion guard
// ---------------------------------------------------------------------

it('blocks deleting a branch that has stock balances', function (): void {
    $branch = brBranch();
    $item = Item::create([
        'sku' => 'BR-DEL-1', 'name' => 'Del Item',
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies', 'is_active' => true,
    ]);
    StockBalance::create([
        'item_id' => $item->id,
        'warehouse_id' => $branch->id,
        'on_hand_quantity' => 5,
        'reserved_quantity' => 0,
        'qc_hold_quantity' => 0,
    ]);

    $this->actingAs($this->admin)
        ->delete(route('branches.destroy', $branch))
        ->assertSessionHas('error');

    expect(Warehouse::withTrashed()->find($branch->id))->not->toBeNull();
});

it('deletes an unused branch', function (): void {
    $branch = brBranch();

    $this->actingAs($this->admin)
        ->delete(route('branches.destroy', $branch))
        ->assertRedirect(route('branches.index'));

    expect(Warehouse::withTrashed()->find($branch->id)->trashed())->toBeTrue();
});
