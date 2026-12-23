<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $siteSettings['system_name'] ?? 'Supply Chain Management' }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/scm.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body>
<div class="scm-wrapper">
    @include('layouts.partials.sidebar')
    <div class="scm-sidebar-backdrop" id="scmSidebarBackdrop"></div>

    <div class="scm-main">
        @include('layouts.partials.topbar')

        @if (session()->has('impersonator_id'))
            <div class="bg-warning-subtle border-bottom border-warning px-3 px-md-4 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                <div class="d-flex align-items-center gap-2 text-dark">
                    <i class="bi bi-person-badge-fill text-warning-emphasis"></i>
                    <span>
                        Impersonating <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }}).
                        Original session: <strong>{{ session('impersonator_name') }}</strong>.
                    </span>
                </div>
                <form action="{{ route('impersonation.leave') }}" method="POST" class="mb-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-warning fw-medium py-1 px-2">
                        <i class="bi bi-arrow-return-left me-1"></i> Return to Admin
                    </button>
                </form>
            </div>
        @endif

        <main class="scm-content">
            <x-alert />
            @yield('content')
        </main>
    </div>
</div>

<x-confirm-modal />
<x-toast-container />

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/scm.js') }}"></script>
@stack('scripts')
</body>
</html>
