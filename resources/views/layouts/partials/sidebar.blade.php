@php
    $masterOpen = request()->routeIs('currencies.*', 'units.*', 'item-categories.*', 'items.*', 'par-targets.*', 'warehouses.*', 'cities.*');
    $settingsOpen = request()->routeIs('users.*', 'roles.*', 'permissions.*', 'settings.*');
    $procurementOpen = request()->routeIs('procurement.*');
    $canMaster = auth()->user()->can('currencies.view')
        || auth()->user()->can('units.view')
        || auth()->user()->can('item_categories.view')
        || auth()->user()->can('items.view')
        || auth()->user()->can('par_targets.view')
        || auth()->user()->can('warehouses.view')
        || auth()->user()->can('cities.view');
    $canSettings = auth()->user()->can('users.view')
        || auth()->user()->can('roles.view')
        || auth()->user()->can('permissions.view')
        || auth()->user()->can('settings.view');
    $canProcurement = auth()->user()->can('replenishment.view')
        || auth()->user()->can('procurement_teams.view')
        || auth()->user()->can('suppliers.view')
        || auth()->user()->can('purchase_orders.view');
    $warehouseOpen = request()->routeIs('warehouse.*');
    $branchOpen = request()->routeIs('branches.*', 'demand-templates.*', 'branch-demands.*', 'transfer-in.*', 'stock-disputes.*', 'attachments.*');
    $canBranch = auth()->user()->can('branches.view')
        || auth()->user()->can('demand_templates.view')
        || auth()->user()->can('branch_demands.view')
        || auth()->user()->can('transfer_in.view')
        || auth()->user()->can('stock_disputes.view')
        || auth()->user()->can('disputes.view');
    $canWarehouse = auth()->user()->can('grn.view')
        || auth()->user()->can('qc.view')
        || auth()->user()->can('qc_templates.manage')
        || auth()->user()->can('putaway.view')
        || auth()->user()->can('locations.view')
        || auth()->user()->can('stock.view')
        || auth()->user()->can('batches.view')
        || auth()->user()->can('barcode.manage')
        || auth()->user()->can('labels.print')
        || auth()->user()->can('picking.view')
        || auth()->user()->can('cycle_counts.view')
        || auth()->user()->can('adjustments.view')
        || auth()->user()->can('transfers.view')
        || auth()->user()->can('supplier_returns.view');
    $logoPath = $siteSettings['organization_logo'] ?? null;
@endphp

<aside class="scm-sidebar" id="scmSidebar">
    <a href="{{ route('dashboard') }}" class="scm-brand">
        @if ($logoPath)
            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($logoPath) }}" alt="Logo">
        @else
            <span class="scm-brand-mark"><i class="bi bi-boxes"></i></span>
        @endif
        <span class="text-truncate">{{ $siteSettings['organization_name'] ?? 'Enterprise SCM' }}</span>
    </a>

    <nav class="scm-nav">
        <a href="{{ route('dashboard') }}" class="scm-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="bi bi-grid"></i>
            <span>Dashboard</span>
        </a>

        @if ($canMaster)
            <div class="scm-nav-label">Operations Setup</div>
            <button
                class="scm-nav-link"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navMasterSetup"
                aria-expanded="{{ $masterOpen ? 'true' : 'false' }}"
                aria-controls="navMasterSetup"
            >
                <i class="bi bi-database"></i>
                <span>Master Setup</span>
                <i class="bi bi-chevron-down scm-nav-chevron"></i>
            </button>
            <div class="collapse {{ $masterOpen ? 'show' : '' }}" id="navMasterSetup">
                <div class="scm-submenu">
                    @can('currencies.view')
                        <a href="{{ route('currencies.index') }}" class="scm-nav-link {{ request()->routeIs('currencies.*') ? 'active' : '' }}">Currencies</a>
                    @endcan
                    @can('units.view')
                        <a href="{{ route('units.index') }}" class="scm-nav-link {{ request()->routeIs('units.*') ? 'active' : '' }}">Units</a>
                    @endcan
                    @can('item_categories.view')
                        <a href="{{ route('item-categories.index') }}" class="scm-nav-link {{ request()->routeIs('item-categories.*') ? 'active' : '' }}">Item Categories</a>
                    @endcan
                    @can('items.view')
                        <a href="{{ route('items.index') }}" class="scm-nav-link {{ request()->routeIs('items.*') ? 'active' : '' }}">Items</a>
                    @endcan
                    @can('par_targets.view')
                        <a href="{{ route('par-targets.index') }}" class="scm-nav-link {{ request()->routeIs('par-targets.*') ? 'active' : '' }}">Items &amp; PAR Targets</a>
                    @endcan
                    @can('warehouses.view')
                        <a href="{{ route('warehouses.index') }}" class="scm-nav-link {{ request()->routeIs('warehouses.*') ? 'active' : '' }}">Warehouses</a>
                    @endcan
                    @can('cities.view')
                        <a href="{{ route('cities.index') }}" class="scm-nav-link {{ request()->routeIs('cities.*') ? 'active' : '' }}">Cities</a>
                    @endcan
                </div>
            </div>
        @endif

        @if ($canProcurement)
            <div class="scm-nav-label">Procurement</div>
            <button
                class="scm-nav-link"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navProcurement"
                aria-expanded="{{ $procurementOpen ? 'true' : 'false' }}"
                aria-controls="navProcurement"
            >
                <i class="bi bi-cart3"></i>
                <span>Procurement</span>
                <i class="bi bi-chevron-down scm-nav-chevron"></i>
            </button>
            <div class="collapse {{ $procurementOpen ? 'show' : '' }}" id="navProcurement">
                <div class="scm-submenu">
                    @can('replenishment.view')
                        <a href="{{ route('procurement.replenishment.index') }}" class="scm-nav-link {{ request()->routeIs('procurement.replenishment.*') ? 'active' : '' }}">Replenishment Suggestions</a>
                    @endcan
                    @can('procurement_teams.view')
                        <a href="{{ route('procurement.procurement-teams.index') }}" class="scm-nav-link {{ request()->routeIs('procurement.procurement-teams.*') ? 'active' : '' }}">Procurement Teams</a>
                    @endcan
                    @can('suppliers.view')
                        <a href="{{ route('procurement.suppliers.index') }}" class="scm-nav-link {{ request()->routeIs('procurement.suppliers.*') ? 'active' : '' }}">Suppliers</a>
                    @endcan
                    @can('purchase_orders.view')
                        <a href="{{ route('procurement.purchase-orders.index') }}" class="scm-nav-link {{ request()->routeIs('procurement.purchase-orders.*') ? 'active' : '' }}">Purchase Orders</a>
                        <a href="{{ route('procurement.purchase-orders.drafts') }}" class="scm-nav-link {{ request()->routeIs('procurement.purchase-orders.drafts') ? 'active' : '' }}">Draft Purchase Orders</a>
                    @endcan
                </div>
            </div>
        @endif

        @if ($canWarehouse)
            <div class="scm-nav-label">Warehouse Operations</div>
            <button
                class="scm-nav-link"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navWarehouse"
                aria-expanded="{{ $warehouseOpen ? 'true' : 'false' }}"
                aria-controls="navWarehouse"
            >
                <i class="bi bi-box-seam"></i>
                <span>Warehouse Operations</span>
                <i class="bi bi-chevron-down scm-nav-chevron"></i>
            </button>
            <div class="collapse {{ $warehouseOpen ? 'show' : '' }}" id="navWarehouse">
                <div class="scm-submenu">
                    @can('grn.view')
                        <a href="{{ route('warehouse.grn.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.grn.*') ? 'active' : '' }}">GRN / Receiving</a>
                    @endcan
                    @can('qc.view')
                        <a href="{{ route('warehouse.qc.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.qc.*') && ! request()->routeIs('warehouse.qc.templates.*') ? 'active' : '' }}">QC Queue</a>
                    @endcan
                    @can('qc_templates.manage')
                        <a href="{{ route('warehouse.qc.templates.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.qc.templates.*') ? 'active' : '' }}">QC Checklist Templates</a>
                    @endcan
                    @can('putaway.view')
                        <a href="{{ route('warehouse.putaway.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.putaway.*') ? 'active' : '' }}">Putaway</a>
                    @endcan
                    @can('locations.view')
                        <a href="{{ route('warehouse.locations.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.locations.*') ? 'active' : '' }}">Zones, Racks &amp; Bins</a>
                    @endcan
                    @can('stock.view')
                        <a href="{{ route('warehouse.stock.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.stock.*') ? 'active' : '' }}">Stock Overview</a>
                    @endcan
                    @can('batches.view')
                        <a href="{{ route('warehouse.batches.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.batches.*') ? 'active' : '' }}">Batches &amp; Expiry</a>
                    @endcan
                    @can('stock.view')
                        <a href="{{ route('warehouse.expired-stock.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.expired-stock.*') ? 'active' : '' }}">Expired Stock Report</a>
                    @endcan
                    @can('barcode.manage')
                        <a href="{{ route('warehouse.barcodes.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.barcodes.*') ? 'active' : '' }}">Barcode Links</a>
                    @endcan
                    @can('labels.print')
                        <a href="{{ route('warehouse.labels.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.labels.*') ? 'active' : '' }}">Print Labels</a>
                    @endcan
                    @can('picking.view')
                        <a href="{{ route('warehouse.picking.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.picking.*') ? 'active' : '' }}">Pick Suggestions</a>
                    @endcan
                    @canany(['cycle_counts.view', 'adjustments.view'])
                        <a href="{{ route('warehouse.counts.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.counts.*', 'warehouse.adjustments.*') ? 'active' : '' }}">Cycle Counts &amp; Adjustments</a>
                    @endcanany
                    @can('transfers.view')
                        <a href="{{ route('warehouse.transfers.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.transfers.*') ? 'active' : '' }}">Warehouse Transfers &amp; Markup</a>
                    @endcan
                    @can('supplier_returns.view')
                        <a href="{{ route('warehouse.returns.index') }}" class="scm-nav-link {{ request()->routeIs('warehouse.returns.*') ? 'active' : '' }}">Supplier Returns &amp; Replacements</a>
                    @endcan
                </div>
            </div>
        @endif

        @if ($canBranch)
            <div class="scm-nav-label">Branch Operations</div>
            <button
                class="scm-nav-link"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navBranchOps"
                aria-expanded="{{ $branchOpen ? 'true' : 'false' }}"
                aria-controls="navBranchOps"
            >
                <i class="bi bi-shop"></i>
                <span>Branch Operations</span>
                <i class="bi bi-chevron-down scm-nav-chevron"></i>
            </button>
            <div class="collapse {{ $branchOpen ? 'show' : '' }}" id="navBranchOps">
                <div class="scm-submenu">
                    @can('branches.view')
                        <a href="{{ route('branches.index') }}" class="scm-nav-link {{ request()->routeIs('branches.*') ? 'active' : '' }}">Branches</a>
                    @endcan
                    @can('demand_templates.view')
                        <a href="{{ route('demand-templates.index') }}" class="scm-nav-link {{ request()->routeIs('demand-templates.*') ? 'active' : '' }}">Demand Templates</a>
                    @endcan
                    @can('branch_demands.view')
                        <a href="{{ route('branch-demands.index') }}" class="scm-nav-link {{ request()->routeIs('branch-demands.*') ? 'active' : '' }}">Branch Demands</a>
                    @endcan
                    @can('allocations.view')
                        <a href="{{ route('allocations.index') }}" class="scm-nav-link {{ request()->routeIs('allocations.*') ? 'active' : '' }}">Allocation Approvals</a>
                    @endcan
                    @can('demand_changes.view')
                        <a href="{{ route('demand-changes.index') }}" class="scm-nav-link {{ request()->routeIs('demand-changes.*') ? 'active' : '' }}">Amendment / Cancellation</a>
                    @endcan
                    @can('transfer_in.view')
                        <a href="{{ route('transfer-in.index') }}" class="scm-nav-link {{ request()->routeIs('transfer-in.*') ? 'active' : '' }}">Transfer In</a>
                    @endcan
                    @can('stock_disputes.view')
                        <a href="{{ route('stock-disputes.index') }}" class="scm-nav-link {{ request()->routeIs('stock-disputes.*') ? 'active' : '' }}">Stock Disputes</a>
                    @endcan
                </div>
            </div>
        @endif

        @if ($canSettings)
            <div class="scm-nav-label">Administration</div>
            <button
                class="scm-nav-link"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navSystemSettings"
                aria-expanded="{{ $settingsOpen ? 'true' : 'false' }}"
                aria-controls="navSystemSettings"
            >
                <i class="bi bi-gear"></i>
                <span>System Settings</span>
                <i class="bi bi-chevron-down scm-nav-chevron"></i>
            </button>
            <div class="collapse {{ $settingsOpen ? 'show' : '' }}" id="navSystemSettings">
                <div class="scm-submenu">
                    @can('users.view')
                        <a href="{{ route('users.index') }}" class="scm-nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}">User Access</a>
                    @endcan
                    @can('roles.view')
                        <a href="{{ route('roles.index') }}" class="scm-nav-link {{ request()->routeIs('roles.*') ? 'active' : '' }}">Roles</a>
                    @endcan
                    @can('permissions.view')
                        <a href="{{ route('permissions.index') }}" class="scm-nav-link {{ request()->routeIs('permissions.*') ? 'active' : '' }}">Permissions</a>
                    @endcan
                    @can('settings.view')
                        <a href="{{ route('settings.index') }}" class="scm-nav-link {{ request()->routeIs('settings.*') ? 'active' : '' }}">Site Settings</a>
                    @endcan
                </div>
            </div>
        @endif
    </nav>

    <div class="px-3 py-2 border-top text-muted small">
        <div class="fw-medium text-dark text-truncate">{{ $siteSettings['system_name'] ?? 'Supply Chain Management' }}</div>
        <div>Phase 4 &middot; Branch Operations</div>
    </div>
</aside>
