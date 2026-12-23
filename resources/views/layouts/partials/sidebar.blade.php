@php
    $masterOpen = request()->routeIs('currencies.*', 'units.*', 'item-categories.*', 'items.*', 'par-targets.*', 'warehouses.*', 'cities.*');
    $settingsOpen = request()->routeIs('users.*', 'roles.*', 'permissions.*', 'settings.*');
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
        <div>Phase 1 &middot; Master Setup</div>
    </div>
</aside>
