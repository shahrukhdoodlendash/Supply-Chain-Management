<?php

use App\Enums\AccessScope;
use App\Enums\ItemClassification;
use App\Enums\WarehouseType;
use App\Models\City;
use App\Models\Currency;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemParTarget;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('redirects guests from dashboard to login', function (): void {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('authenticates the seeded super admin with email and password', function (): void {
    $response = $this->post('/login', [
        'login' => 'admin@gmail.com',
        'password' => 'admin@123',
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticated();
    expect(auth()->user()->isSuperAdmin())->toBeTrue();
    expect(auth()->user()->last_login_at)->not->toBeNull();
});

it('blocks deactivated users from logging in', function (): void {
    User::factory()->create([
        'email' => 'inactive@example.com',
        'username' => 'inactive_user',
        'password' => 'password123',
        'is_active' => false,
    ]);

    $response = $this->from('/login')->post('/login', [
        'login' => 'inactive@example.com',
        'password' => 'password123',
    ]);

    $response->assertRedirect('/login');
    $response->assertSessionHasErrors('login');
    $this->assertGuest();
});

it('renders dashboard KPIs for authenticated admin', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Total Items')
        ->assertSee('Active Warehouses')
        ->assertSee('Total Currencies')
        ->assertSee('Total Units')
        ->assertSee('Total Users')
        ->assertSee('Active PAR Configs');
});

it('enforces single default currency and prevents deleting default currency', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $pkr = Currency::where('code', 'PKR')->firstOrFail();
    $usd = Currency::where('code', 'USD')->firstOrFail();

    expect($pkr->is_default)->toBeTrue();

    // Prevent deleting default currency
    $this->actingAs($admin)
        ->delete(route('currencies.destroy', $pkr))
        ->assertSessionHas('error');

    expect(Currency::find($pkr->id))->not->toBeNull();

    // Switch default to USD
    $this->actingAs($admin)
        ->patch(route('currencies.set-default', $usd))
        ->assertSessionHas('success');

    expect($pkr->fresh()->is_default)->toBeFalse();
    expect($usd->fresh()->is_default)->toBeTrue();
});

it('prevents duplicate currency codes', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('currencies.store'), [
            'code' => 'PKR',
            'name' => 'Duplicate Rupee',
            'symbol' => 'Rs',
            'decimal_precision' => 2,
            'exchange_rate' => 1,
        ])
        ->assertSessionHasErrors('code');
});

it('prevents deleting a unit referenced by an item', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $unit = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $category = ItemCategory::where('code', 'GEN')->firstOrFail();

    Item::create([
        'sku' => 'ITM-90001',
        'name' => 'A4 Paper Ream',
        'category_id' => $category->id,
        'unit_id' => $unit->id,
        'classification' => ItemClassification::Consumable,
        'min_stock_level' => 5,
        'reorder_level' => 10,
        'max_stock_level' => 50,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->delete(route('units.destroy', $unit))
        ->assertSessionHas('error');

    expect(Unit::find($unit->id))->not->toBeNull();
});

it('creates items, exports csv, and enforces PAR target business rules', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $unit = Unit::where('abbreviation', 'PCS')->firstOrFail();
    $category = ItemCategory::where('code', 'GEN')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('items.store'), [
            'sku' => '',
            'name' => 'Safety Helmet',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'classification' => ItemClassification::NonConsumable->value,
            'min_stock_level' => 10,
            'reorder_level' => 20,
            'max_stock_level' => 100,
            'is_active' => 1,
        ])
        ->assertRedirect(route('items.index'));

    $item = Item::where('name', 'Safety Helmet')->firstOrFail();
    expect($item->sku)->toStartWith('ITM-');

    $this->actingAs($admin)
        ->get(route('items.export'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $wh1 = Warehouse::create([
        'code' => 'WH-CEN-01',
        'name' => 'Central Depot',
        'type' => WarehouseType::Central,
        'is_active' => true,
    ]);

    $wh2 = Warehouse::create([
        'code' => 'WH-REG-01',
        'name' => 'Regional North',
        'type' => WarehouseType::Regional,
        'is_active' => true,
    ]);

    // Reject max < min
    $this->actingAs($admin)
        ->post(route('par-targets.store'), [
            'item_id' => $item->id,
            'warehouse_id' => $wh1->id,
            'par_target' => 20,
            'min_quantity' => 30,
            'max_quantity' => 10,
            'reorder_threshold' => 15,
            'is_active' => 1,
        ])
        ->assertSessionHasErrors('max_quantity');

    // Valid active PAR for WH1
    $this->actingAs($admin)
        ->post(route('par-targets.store'), [
            'item_id' => $item->id,
            'warehouse_id' => $wh1->id,
            'par_target' => 50,
            'min_quantity' => 20,
            'max_quantity' => 100,
            'reorder_threshold' => 30,
            'is_active' => 1,
        ])
        ->assertRedirect(route('par-targets.index'));

    // Duplicate active PAR for same item + WH1 must fail
    $this->actingAs($admin)
        ->post(route('par-targets.store'), [
            'item_id' => $item->id,
            'warehouse_id' => $wh1->id,
            'par_target' => 40,
            'min_quantity' => 10,
            'max_quantity' => 80,
            'reorder_threshold' => 20,
            'is_active' => 1,
        ])
        ->assertSessionHasErrors('warehouse_id');

    // Same item in WH2 must succeed
    $this->actingAs($admin)
        ->post(route('par-targets.store'), [
            'item_id' => $item->id,
            'warehouse_id' => $wh2->id,
            'par_target' => 25,
            'min_quantity' => 10,
            'max_quantity' => 60,
            'reorder_threshold' => 15,
            'is_active' => 1,
        ])
        ->assertRedirect(route('par-targets.index'));

    expect(ItemParTarget::where('item_id', $item->id)->count())->toBe(2);

    // Prevent deleting referenced warehouse
    $this->actingAs($admin)
        ->delete(route('warehouses.destroy', $wh1))
        ->assertSessionHas('error');
});

it('enforces backend authorization for Viewer role', function (): void {
    $viewer = User::factory()->create([
        'username' => 'viewer_user',
        'access_scope' => AccessScope::Organization,
        'is_active' => true,
    ]);
    $viewer->assignRole('Viewer');

    $this->actingAs($viewer)->get(route('items.index'))->assertOk();
    $this->actingAs($viewer)->get(route('items.create'))->assertForbidden();
    $this->actingAs($viewer)->get(route('users.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('roles.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('settings.index'))->assertForbidden();
});

it('allows managing users, roles, permissions, and site settings', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $wh = Warehouse::create([
        'code' => 'WH-MAIN',
        'name' => 'Main Warehouse',
        'type' => WarehouseType::Central,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'Tariq Warehouse',
            'username' => 'tariq.wh',
            'email' => 'tariq@example.com',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'role' => 'Warehouse Manager',
            'access_scope' => AccessScope::Warehouse->value,
            'warehouse_ids' => [$wh->id],
            'is_active' => 1,
        ])
        ->assertRedirect(route('users.index'));

    $createdUser = User::where('username', 'tariq.wh')->firstOrFail();
    expect($createdUser->warehouses()->pluck('warehouses.id')->all())->toBe([$wh->id]);

    $this->actingAs($admin)
        ->post(route('roles.store'), [
            'name' => 'Auditor',
            'description' => 'Read-only auditor role',
            'is_active' => 1,
            'permissions' => ['items.view', 'warehouses.view'],
        ])
        ->assertRedirect(route('roles.index'));

    $auditor = Role::where('name', 'Auditor')->firstOrFail();
    expect($auditor->hasPermissionTo('items.view'))->toBeTrue();

    $this->actingAs($admin)
        ->put(route('permissions.sync', $auditor), [
            'permissions' => ['currencies.view'],
        ])
        ->assertRedirect(route('permissions.index', ['role_id' => $auditor->id]));

    expect($auditor->fresh()->hasPermissionTo('currencies.view'))->toBeTrue();

    $this->actingAs($admin)
        ->put(route('settings.update'), [
            'organization_name' => 'Apex Logistics Ltd',
            'timezone' => 'Asia/Karachi',
            'date_format' => 'd M Y',
            'time_format' => 'h:i A',
            'system_name' => 'Apex SCM',
            'system_description' => 'Enterprise SCM Platform',
        ])
        ->assertRedirect(route('settings.index'));

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Apex Logistics Ltd');
});

it('allows authorized admin to impersonate an active user and return cleanly', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $viewer = User::factory()->create([
        'name' => 'Sam Viewer',
        'username' => 'sam.viewer',
        'email' => 'sam@example.com',
        'access_scope' => AccessScope::Organization,
        'is_active' => true,
    ]);
    $viewer->assignRole('Viewer');

    $this->actingAs($admin)
        ->post(route('users.impersonate', $viewer))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('impersonator_id', $admin->id);

    $this->assertAuthenticatedAs($viewer);

    // Impersonated session shows banner and enforces Viewer permissions
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Impersonating')
        ->assertSee('Sam Viewer')
        ->assertSee('Return to Admin');

    $this->get(route('items.create'))->assertForbidden();

    // Returning restores original Super Admin session even though Viewer lacks users.impersonate
    $this->post(route('impersonation.leave'))
        ->assertRedirect(route('users.index'))
        ->assertSessionMissing('impersonator_id');

    $this->assertAuthenticatedAs($admin);
    $this->get(route('items.create'))->assertOk();
});

it('enforces impersonation security boundaries', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $viewer = User::factory()->create([
        'username' => 'viewer.noimp',
        'access_scope' => AccessScope::Organization,
        'is_active' => true,
    ]);
    $viewer->assignRole('Viewer');

    $inactive = User::factory()->create([
        'username' => 'inactive.target',
        'access_scope' => AccessScope::Organization,
        'is_active' => false,
    ]);

    // Unauthorized user cannot impersonate
    $this->actingAs($viewer)
        ->post(route('users.impersonate', $admin))
        ->assertForbidden();

    // Admin cannot impersonate self or inactive user
    $this->actingAs($admin)
        ->post(route('users.impersonate', $admin))
        ->assertSessionHas('error');

    $this->actingAs($admin)
        ->post(route('users.impersonate', $inactive))
        ->assertSessionHas('error');

    $this->assertAuthenticatedAs($admin);
});

it('manages cities master setup with validation and authorization', function (): void {
    $admin = User::where('email', 'admin@gmail.com')->firstOrFail();

    $this->actingAs($admin)
        ->get(route('cities.index'))
        ->assertOk()
        ->assertSee('Karachi');

    // Duplicate city in same country rejected
    $this->actingAs($admin)
        ->post(route('cities.store'), [
            'code' => 'KHI2',
            'name' => 'Karachi',
            'state_province' => 'Sindh',
            'country' => 'Pakistan',
        ])
        ->assertSessionHasErrors('name');

    // Create new city
    $this->actingAs($admin)
        ->post(route('cities.store'), [
            'code' => 'dxb',
            'name' => 'Dubai',
            'state_province' => 'Dubai',
            'country' => 'UAE',
            'is_active' => 1,
        ])
        ->assertRedirect(route('cities.index'));

    $city = City::where('code', 'DXB')->firstOrFail();
    expect($city->name)->toBe('Dubai');

    // Toggle status via AJAX
    $this->actingAs($admin)
        ->patchJson(route('cities.toggle-status', $city), ['is_active' => false])
        ->assertOk()
        ->assertJson(['is_active' => false]);

    expect($city->fresh()->is_active)->toBeFalse();

    // Viewer can view cities but cannot create
    $viewer = User::factory()->create([
        'username' => 'viewer.cities',
        'access_scope' => AccessScope::Organization,
        'is_active' => true,
    ]);
    $viewer->assignRole('Viewer');

    $this->actingAs($viewer)->get(route('cities.index'))->assertOk();
    $this->actingAs($viewer)->get(route('cities.create'))->assertForbidden();
});
