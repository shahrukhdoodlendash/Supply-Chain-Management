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
            'replenishment' => [
                'replenishment.view' => 'View replenishment suggestions',
                'replenishment.generate' => 'Generate and refresh replenishment suggestions',
                'replenishment.edit' => 'Adjust suggested quantities and sourcing',
                'replenishment.dismiss' => 'Dismiss replenishment suggestions',
            ],
            'procurement_teams' => [
                'procurement_teams.view' => 'View procurement teams',
                'procurement_teams.create' => 'Create procurement teams',
                'procurement_teams.edit' => 'Edit procurement teams and memberships',
                'procurement_teams.delete' => 'Delete unused procurement teams',
            ],
            'suppliers' => [
                'suppliers.view' => 'View supplier master and profiles',
                'suppliers.create' => 'Create new suppliers',
                'suppliers.edit' => 'Edit supplier details and status',
                'suppliers.delete' => 'Delete unused suppliers',
            ],
            'supplier_assignments' => [
                'supplier_assignments.manage' => 'Manage supplier warehouse and category assignments',
            ],
            'supplier_sourcing' => [
                'supplier_sourcing.manage' => 'Manage supplier item sourcing and pricing',
            ],
            'purchase_orders' => [
                'purchase_orders.view' => 'View purchase orders',
                'purchase_orders.create' => 'Create draft purchase orders',
                'purchase_orders.edit' => 'Edit draft purchase orders',
                'purchase_orders.delete' => 'Delete draft purchase orders',
                'purchase_orders.submit' => 'Submit purchase orders for review',
                'purchase_orders.duplicate' => 'Duplicate draft purchase orders',
            ],
            'warehouse_locations' => [
                'locations.view' => 'View zones, racks and bins',
                'locations.manage' => 'Create and manage zones, racks and bins',
            ],
            'grn' => [
                'grn.view' => 'View goods received notes',
                'grn.create' => 'Create goods received notes',
                'grn.edit' => 'Edit draft goods received notes',
                'grn.cancel' => 'Cancel goods received notes',
                'grn.receive_expired' => 'Record expired-batch receipts with a mandatory reason',
            ],
            'qc' => [
                'qc.view' => 'View QC queue and inspections',
                'qc.inspect' => 'Perform quality inspections',
            ],
            'qc_templates' => [
                'qc_templates.manage' => 'Manage QC checklist templates',
            ],
            'putaway' => [
                'putaway.view' => 'View putaway queue',
                'putaway.execute' => 'Execute putaway operations',
            ],
            'stock' => [
                'stock.view' => 'View stock overview and movement history',
            ],
            'batches' => [
                'batches.view' => 'View inventory batches and expiry',
                'batches.manage' => 'Manage batch records',
            ],
            'barcodes' => [
                'barcode.manage' => 'Manage barcode links',
            ],
            'labels' => [
                'labels.print' => 'Print warehouse labels',
            ],
            'picking' => [
                'picking.view' => 'View pick suggestions',
            ],
            'cycle_counts' => [
                'cycle_counts.view' => 'View cycle counts',
                'cycle_counts.create' => 'Create cycle counts and enter counts',
                'cycle_counts.verify' => 'Verify cycle count results',
            ],
            'adjustments' => [
                'adjustments.view' => 'View stock adjustments',
                'adjustments.create' => 'Request stock adjustments',
                'adjustments.approve' => 'Approve stock adjustments',
            ],
            'transfers' => [
                'transfers.view' => 'View warehouse transfers',
                'transfers.create' => 'Create warehouse transfers',
                'transfers.approve' => 'Approve warehouse transfers',
                'transfers.dispatch' => 'Dispatch warehouse transfers',
                'transfers.receive' => 'Receive warehouse transfers',
                'transfers.receive_expired' => 'Receive expired stock through warehouse transfers',
            ],
            'supplier_returns' => [
                'supplier_returns.view' => 'View supplier returns',
                'supplier_returns.create' => 'Create supplier returns',
                'supplier_returns.approve' => 'Approve supplier returns',
                'supplier_returns.dispatch' => 'Dispatch supplier returns',
                'supplier_returns.complete' => 'Complete supplier returns and replacements',
            ],
            'branches' => [
                'branches.view' => 'View branch details and assigned employees',
                'branches.create' => 'Create new branches',
                'branches.edit' => 'Edit branch details, status, and employee assignments',
                'branches.delete' => 'Delete unused branches',
            ],
            'demand_templates' => [
                'demand_templates.view' => 'View demand templates',
                'demand_templates.create' => 'Create demand templates',
                'demand_templates.edit' => 'Edit demand templates and lines',
                'demand_templates.delete' => 'Delete demand templates',
            ],
            'branch_demands' => [
                'branch_demands.view' => 'View branch demands',
                'branch_demands.create' => 'Create branch demands',
                'branch_demands.edit' => 'Edit draft branch demands',
                'branch_demands.submit' => 'Submit branch demands for allocation',
            ],
            'allocations' => [
                'allocations.view' => 'View stock allocations',
                'allocations.create' => 'Create draft allocations',
                'allocations.edit' => 'Edit draft allocations',
                'allocations.submit' => 'Submit allocations for approval',
                'allocations.delete' => 'Delete draft allocations',
                'allocations.approve' => 'Approve allocations and reserve stock',
                'allocations.reject' => 'Reject pending allocations',
            ],
            'demand_changes' => [
                'demand_changes.view' => 'View demand change requests',
                'demand_changes.request' => 'Request demand amendments and cancellations',
                'demand_changes.approve' => 'Approve demand change requests',
                'demand_changes.reject' => 'Reject demand change requests',
            ],
            'transfer_in' => [
                'transfer_in.view' => 'View Transfer In documents',
                'transfer_in.create' => 'Create Transfer In documents',
                'transfer_in.receive' => 'Capture received quantities and submit TIs',
                'transfer_in.verify' => 'Verify TIs and post stock into branches',
                'transfer_in.verify_override' => 'Override TI verification discrepancies',
                'transfer_in.receive_expired' => 'Authorize receipt of expired stock into the non-sellable QC hold bucket through branch Transfer Ins',
                'transfer_in.over_receive' => 'Allow over-receipt on TIs',
                'transfer_in.cancel' => 'Cancel Transfer In documents',
            ],
            'stock_disputes' => [
                'stock_disputes.view' => 'View stock disputes',
                'stock_disputes.create' => 'Raise stock disputes from TI discrepancies',
                'stock_disputes.edit' => 'Add notes and move disputes through investigation',
                'stock_disputes.assign' => 'Assign stock disputes to users',
                'stock_disputes.resolve' => 'Resolve stock disputes',
                'stock_disputes.close' => 'Close resolved stock disputes',
            ],
            'attachments' => [
                'attachments.view' => 'Download private attachments and evidence',
                'attachments.upload' => 'Upload attachments and evidence',
                'attachments.delete' => 'Delete own attachments where permitted',
                'attachments.manage' => 'Delete any attachment on mutable records',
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
                    'replenishment.view', 'replenishment.generate', 'replenishment.edit', 'replenishment.dismiss',
                    'procurement_teams.view', 'procurement_teams.create', 'procurement_teams.edit',
                    'suppliers.view', 'suppliers.create', 'suppliers.edit',
                    'supplier_assignments.manage', 'supplier_sourcing.manage',
                    'purchase_orders.view', 'purchase_orders.create', 'purchase_orders.edit',
                    'purchase_orders.delete', 'purchase_orders.submit', 'purchase_orders.duplicate',
                    'locations.view', 'grn.view', 'qc.view', 'putaway.view', 'stock.view',
                    'batches.view', 'picking.view', 'cycle_counts.view', 'transfers.view',
                    'supplier_returns.view', 'users.view', 'settings.view',
                    'branches.view', 'branches.create', 'branches.edit',
                    'demand_templates.view', 'demand_templates.create', 'demand_templates.edit', 'demand_templates.delete',
                    'branch_demands.view', 'branch_demands.create', 'branch_demands.edit', 'branch_demands.submit',
                    'allocations.view', 'allocations.create', 'allocations.edit', 'allocations.submit', 'allocations.delete',
                    'allocations.approve', 'allocations.reject',
                    'demand_changes.view', 'demand_changes.request', 'demand_changes.approve', 'demand_changes.reject',
                    'transfer_in.view',
                    'stock_disputes.view', 'stock_disputes.create', 'stock_disputes.edit',
                    'stock_disputes.assign', 'stock_disputes.resolve', 'stock_disputes.close',
                    'attachments.view', 'attachments.upload', 'attachments.delete', 'attachments.manage',
                ],
            ],
            'Procurement Manager' => [
                'description' => 'Manages procurement teams, suppliers, sourcing, and purchase orders.',
                'is_system' => false,
                'permissions' => [
                    'currencies.view', 'units.view', 'item_categories.view',
                    'items.view', 'par_targets.view', 'warehouses.view',
                    'replenishment.view', 'replenishment.generate', 'replenishment.edit', 'replenishment.dismiss',
                    'procurement_teams.view', 'procurement_teams.create', 'procurement_teams.edit',
                    'suppliers.view', 'suppliers.create', 'suppliers.edit',
                    'supplier_assignments.manage', 'supplier_sourcing.manage',
                    'purchase_orders.view', 'purchase_orders.create', 'purchase_orders.edit',
                    'purchase_orders.delete', 'purchase_orders.submit', 'purchase_orders.duplicate',
                    'locations.view', 'grn.view', 'qc.view', 'putaway.view', 'stock.view',
                    'batches.view', 'picking.view', 'cycle_counts.view', 'transfers.view',
                    'supplier_returns.view',
                    'branches.view',
                    'demand_templates.view', 'branch_demands.view', 'allocations.view',
                    'demand_changes.view',
                    'transfer_in.view',
                    'stock_disputes.view',
                    'attachments.view',
                ],
            ],
            'Warehouse Manager' => [
                'description' => 'Manages warehouse operations, locations, receiving, QC, stock and transfers.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'item_categories.view', 'items.view',
                    'par_targets.view', 'par_targets.create', 'par_targets.edit',
                    'warehouses.view', 'warehouses.edit',
                    'locations.view', 'locations.manage',
                    'grn.view', 'grn.create', 'grn.edit', 'grn.cancel', 'grn.receive_expired',
                    'qc.view', 'qc.inspect', 'qc_templates.manage',
                    'putaway.view', 'putaway.execute',
                    'stock.view', 'batches.view', 'batches.manage',
                    'barcode.manage', 'labels.print', 'picking.view',
                    'cycle_counts.view', 'cycle_counts.create', 'cycle_counts.verify',
                    'adjustments.view', 'adjustments.create', 'adjustments.approve',
                    'transfers.view', 'transfers.create', 'transfers.approve',
                    'transfers.dispatch', 'transfers.receive', 'transfers.receive_expired',
                    'supplier_returns.view', 'supplier_returns.create',
                    'supplier_returns.approve', 'supplier_returns.dispatch',
                    'supplier_returns.complete',
                    'branches.view',
                    'demand_templates.view', 'branch_demands.view',
                    'allocations.view', 'allocations.create', 'allocations.edit', 'allocations.submit', 'allocations.delete',
                    'allocations.approve', 'allocations.reject',
                    'demand_changes.view', 'demand_changes.request', 'demand_changes.approve', 'demand_changes.reject',
                    'transfer_in.view', 'transfer_in.create', 'transfer_in.receive',
                    'transfer_in.verify', 'transfer_in.cancel',
                    'stock_disputes.view', 'stock_disputes.create', 'stock_disputes.edit',
                    'stock_disputes.assign', 'stock_disputes.resolve',
                    'attachments.view', 'attachments.upload', 'attachments.delete', 'attachments.manage',
                ],
            ],
            'Warehouse Officer' => [
                'description' => 'Performs receiving, QC inspections, putaway and counting tasks.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'items.view', 'par_targets.view', 'warehouses.view',
                    'locations.view', 'grn.view', 'grn.create', 'grn.edit',
                    'qc.view', 'qc.inspect',
                    'putaway.view', 'putaway.execute',
                    'stock.view', 'batches.view', 'picking.view',
                    'cycle_counts.view', 'cycle_counts.create',
                    'adjustments.view', 'adjustments.create',
                    'transfers.view', 'transfers.create', 'transfers.receive',
                    'supplier_returns.view', 'supplier_returns.create',
                    'branches.view',
                    'branch_demands.view',
                    'allocations.view', 'allocations.create', 'allocations.edit', 'allocations.submit',
                    'demand_changes.view',
                    'transfer_in.view', 'transfer_in.create', 'transfer_in.receive',
                    'transfer_in.cancel',
                    'stock_disputes.view', 'stock_disputes.create',
                    'attachments.view', 'attachments.upload',
                ],
            ],
            'Branch Manager' => [
                'description' => 'Oversees a branch: views branch details, items, warehouses, and PAR targets.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'items.view', 'par_targets.view', 'warehouses.view',
                    'branches.view',
                    'demand_templates.view',
                    'branch_demands.view', 'branch_demands.create', 'branch_demands.edit', 'branch_demands.submit',
                    'allocations.view',
                    'demand_changes.view', 'demand_changes.request',
                    'transfer_in.view', 'transfer_in.create', 'transfer_in.receive',
                    'transfer_in.verify', 'transfer_in.verify_override',
                    'transfer_in.receive_expired', 'transfer_in.over_receive', 'transfer_in.cancel',
                    'stock_disputes.view', 'stock_disputes.create', 'stock_disputes.edit',
                    'stock_disputes.assign', 'stock_disputes.resolve',
                    'attachments.view', 'attachments.upload', 'attachments.delete',
                ],
            ],
            'Inventory Officer' => [
                'description' => 'Maintains items, units, and PAR target configurations.',
                'is_system' => false,
                'permissions' => [
                    'units.view', 'item_categories.view', 'items.view', 'items.edit',
                    'par_targets.view', 'par_targets.create', 'par_targets.edit',
                    'warehouses.view', 'branches.view',
                    'demand_templates.view', 'branch_demands.view', 'allocations.view',
                    'demand_changes.view',
                    'stock.view', 'batches.view', 'cycle_counts.view',
                    'cycle_counts.create', 'adjustments.view', 'adjustments.create',
                    'transfer_in.view',
                    'stock_disputes.view',
                    'attachments.view',
                ],
            ],
            'Viewer' => [
                'description' => 'Read-only access to master setup modules.',
                'is_system' => false,
                'permissions' => [
                    'currencies.view', 'units.view', 'item_categories.view',
                    'items.view', 'par_targets.view', 'warehouses.view', 'cities.view',
                    'branches.view',
                    'demand_templates.view', 'branch_demands.view', 'allocations.view',
                    'demand_changes.view',
                    'transfer_in.view',
                    'stock_disputes.view',
                    'attachments.view',
                    'locations.view', 'grn.view', 'qc.view', 'putaway.view',
                    'stock.view', 'batches.view', 'picking.view', 'cycle_counts.view',
                    'adjustments.view', 'transfers.view', 'supplier_returns.view',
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
