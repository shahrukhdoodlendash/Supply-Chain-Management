<header class="scm-topbar">
    <div class="d-flex align-items-center gap-2 min-w-0">
        <button class="btn btn-sm btn-outline-secondary d-lg-none" type="button" data-sidebar-toggle aria-label="Toggle navigation">
            <i class="bi bi-list"></i>
        </button>

        <nav aria-label="breadcrumb" class="d-none d-sm-block">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none text-muted">SCM</a></li>
                @yield('breadcrumb')
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center gap-2">
        <form action="{{ route('items.index') }}" method="GET" class="d-none d-md-flex align-items-center">
            <div class="input-group input-group-sm" style="width: 240px;">
                <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control bg-light border-start-0" placeholder="Search items (SKU, name)..." aria-label="Global search">
            </div>
        </form>

        <button class="btn btn-sm btn-light border text-muted position-relative" type="button" title="Notifications (coming soon)" aria-label="Notifications">
            <i class="bi bi-bell"></i>
        </button>

        <div class="dropdown">
            <button class="btn btn-sm btn-light border d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                @if (auth()->user()->profile_image_url)
                    <img src="{{ auth()->user()->profile_image_url }}" alt="{{ auth()->user()->name }}" class="scm-avatar" style="width:26px;height:26px;">
                @else
                    <span class="scm-avatar" style="width:26px;height:26px;">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                @endif
                <span class="d-none d-sm-inline fw-medium">{{ auth()->user()->name }}</span>
                <i class="bi bi-chevron-down small text-muted"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                <li class="px-3 py-2 border-bottom">
                    <div class="fw-semibold small">{{ auth()->user()->name }}</div>
                    <div class="text-muted" style="font-size:0.75rem;">{{ auth()->user()->email }}</div>
                    <div class="mt-1">
                        <span class="scm-badge scm-badge-primary">{{ auth()->user()->roles->first()?->name ?? 'No Role' }}</span>
                    </div>
                </li>
                <li>
                    <a class="dropdown-item small py-2" href="{{ route('profile.edit') }}">
                        <i class="bi bi-person me-2 text-muted"></i>My Profile
                    </a>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="dropdown-item small py-2 text-danger">
                            <i class="bi bi-box-arrow-right me-2"></i>Sign Out
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
