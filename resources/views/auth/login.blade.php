@extends('layouts.guest')

@section('title', 'Sign In')

@section('content')
<div class="text-center mb-4">
    <div class="scm-brand-mark mx-auto mb-2" style="width:44px;height:44px;font-size:1.25rem;">
        <i class="bi bi-boxes"></i>
    </div>
    <h1 class="h4 fw-semibold mb-1">{{ $siteSettings['organization_name'] ?? 'Enterprise SCM' }}</h1>
    <p class="text-muted small mb-0">{{ $siteSettings['system_name'] ?? 'Supply Chain Management System' }}</p>
</div>

<div class="scm-card p-4">
    <h2 class="h6 fw-semibold mb-3">Sign in to your account</h2>

    @if ($errors->any())
        <div class="alert alert-danger py-2 px-3 small mb-3">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <div class="mb-3">
            <label for="login" class="form-label">Email or Username</label>
            <input
                type="text"
                id="login"
                name="login"
                value="{{ old('login') }}"
                class="form-control @error('login') is-invalid @enderror"
                placeholder="admin@gmail.com"
                required
                autofocus
            >
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                class="form-control @error('password') is-invalid @enderror"
                placeholder="Enter your password"
                required
            >
        </div>

        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="remember" id="remember" @checked(old('remember'))>
                <label class="form-check-label small text-muted" for="remember">Remember me</label>
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
        </button>
    </form>
</div>

<p class="text-center text-muted small mt-3 mb-0">
    &copy; {{ date('Y') }} {{ $siteSettings['organization_name'] ?? 'Enterprise SCM' }}. All rights reserved.
</p>
@endsection
