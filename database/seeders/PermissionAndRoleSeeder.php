<?php

namespace Database\Seeders;

use App\Enums\AccessScope;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionAndRoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $modules = [
            'currencies' => [
                'currencies.view' => 'View currencies list and details',
                'currencies.create' => 'Create new currencies',
                'currencies.edit' => 'Edit currencies and default selection',
                'currencies.delete' => 'Delete unused currencies',
            ],
            'units' => [
                'units.view' => 'View units of measurement',
                'units.create' => 'Create new units of measurement',
                'units.edit' => 'Edit units of measurement',
                'units.delete' => 'Delete unused units of measurement',
            ],
            'item_categories' => [
                'item_categories.view' => 'View item categories',
                'item_categories.create' => 'Create new item categories',
                'item_categories.edit' => 'Edit item categories',
                'item_categories.delete' => 'Delete unused item categories',
            ],
            'items' => [
                'items.view' => 'View item catalog and details',
                'items.create' => 'Create new catalog items',
                'items.edit' => 'Edit catalog items',
                'items.delete' => 'Delete unused catalog items',
            ],
            'par_targets' => [
                'par_targets.view' => 'View PAR target configurations',
                'par_targets.create' => 'Create PAR target configurations',
                'par_targets.edit' => 'Edit PAR target configurations',
                'par_targets.delete' => 'Delete PAR target configurations',
            ],
            'warehouses' => [
                'warehouses.view' => 'View warehouse locations',
                'warehouses.create' => 'Create new warehouses',
                'warehouses.edit' => 'Edit warehouse details',
                'warehouses.delete' => 'Delete unused warehouses',
            ],
            'cities' => [
                'cities.view' => 'View cities list and details',
                'cities.create' => 'Create new cities',
                'cities.edit' => 'Edit cities and status',
                'cities.delete' => 'Delete unused cities',
            ],
            'users' => [
                'users.view' => 'View user accounts and profiles',
                'users.create' => 'Create new user accounts',
                'users.edit' => 'Edit user accounts and access scope',
                'users.delete' => 'Delete user accounts',
                'users.impersonate' => 'Impersonate other user accounts',
            ],
            'roles' => [
                'roles.view' => 'View roles and assigned users',
                'roles.create' => 'Create new roles',
                'roles.edit' => 'Edit roles and status',
                'roles.delete' => 'Delete custom roles',
            ],
            'permissions' => [
                'permissions.view' => 'View system permissions',
                'permissions.assign' => 'Assign permissions to roles',
            ],
            'settings' => [
                'settings.view' => 'View site settings',
                'settings.edit' => 'Update site settings',
            ],
        ];

        $allPermissionNames = [];

        foreach ($modules as $module => $permissions) {
            foreach ($permissions as $name => $description) {
                Permission::query()->updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    ['module' => $module, 'description' => $description]
                );
                $allPermissionNames[] = $name;
            }
        }

        $roles = [
            'Super Admin' => [
                'description' => 'Unrestricted administrative access to the entire system.',
                'is_system' => true,
                'permissions' => $allPermissionNames,
            ],
            'Administrator' => [
                'description' => 'Full operational and configuration access except protected system overrides.',
                'is_system' => false,
                'permissions' => array_values(array_diff($allPermissionNames, ['roles.delete'])),
            ],
            'Supply Chain Manager' => [
                'description' => 'Manages master setup, catalog, PAR targets, and warehouses.',
                'is_system' => false,
                'permissions' => [
                    'currencies.view', 'currencies.create', 'currencies.edit',
                    'units.view', 'units.create', 'units.edit',
                    'item_categories.view', 'item_categories.create', 'item_categories.edit',
                    'items.view', 'items.create', 'items.edit',
                    'par_targets.view', 'par_targets.create', 'par_targets.edit',
                    'warehouses.view', 'warehouses.create', 'warehouses.edit',
                    'cities.view', 'cities.create', 'cities.edit',
                    'users.view', 'settings.view',
                ],
            ],
            'Procurement Manager' => [
                'description' => 'Oversees currencies, items, units, and PAR configurations.',
                'is_system' => false,
                'permissions' => [
                    'currencies.view', 'units.view', 'item_categories.view',
                    'items.view', 'items.create', 'items.edit',
                    'par_targets.view', 'warehouses.view',
                ],
            ],
            'Warehouse Manager' => [
                'description' => 'Manages warehouse information and warehouse PAR targets.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'item_categories.view', 'items.view',
                    'par_targets.view', 'par_targets.create', 'par_targets.edit',
                    'warehouses.view', 'warehouses.edit',
                ],
            ],
            'Warehouse Officer' => [
                'description' => 'Views warehouse catalog and PAR configurations.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'items.view', 'par_targets.view', 'warehouses.view',
                ],
            ],
            'Branch Manager' => [
                'description' => 'Views items, warehouses, and PAR targets for branch oversight.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'items.view', 'par_targets.view', 'warehouses.view',
                ],
            ],
            'Inventory Officer' => [
                'description' => 'Maintains items, units, and PAR target configurations.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'item_categories.view', 'items.view', 'items.edit',
                    'par_targets.view', 'par_targets.create', 'par_targets.edit',
                    'warehouses.view',
                ],
            ],
            'Viewer' => [
                'description' => 'Read-only access to master setup modules.',
                'is_system' => false,
                'permissions' => [
                    'currencies.view', 'units.view', 'item_categories.view',
                    'items.view', 'par_targets.view', 'warehouses.view', 'cities.view',
                ],
            ],
        ];

        foreach ($roles as $roleName => $meta) {
            $role = Role::query()->updateOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                [
                    'description' => $meta['description'],
                    'is_active' => true,
                    'is_system' => $meta['is_system'],
                ]
            );

            $role->syncPermissions($meta['permissions']);
        }

        $superAdmin = User::query()->updateOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name' => 'Super Admin',
                'username' => 'admin@gmail.com',
                'phone' => null,
                'password' => Hash::make('admin@123'),
                'access_scope' => AccessScope::Organization,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $superAdmin->syncRoles(['Super Admin']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
