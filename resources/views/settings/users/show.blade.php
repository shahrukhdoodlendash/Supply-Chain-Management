@extends('layouts.app')

@section('title', $user->name.' — User Profile')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item"><a href="{{ route('users.index') }}" class="text-decoration-none text-muted">User Access</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $user->name }}</li>
@endsection

@section('content')
<x-page-header :title="$user->name" :description="$user->email.' &middot; '.$user->username">
    <x-slot:actions>
        @can('users.impersonate')
            @if (! session()->has('impersonator_id') && auth()->id() !== $user->id && $user->is_active && (! $user->isSuperAdmin() || auth()->user()->isSuperAdmin()))
                <button type="button" class="btn btn-outline-primary btn-sm"
                    data-confirm-action="{{ route('users.impersonate', $user) }}"
                    data-confirm-method="POST"
                    data-confirm-title="Impersonate User"
                    data-confirm-message="Switch your active session to {{ $user->name }} ({{ $user->email }})?"
                    data-confirm-button="Impersonate"
                    data-confirm-class="btn-primary">
                    <i class="bi bi-person-check me-1"></i> Impersonate
                </button>
            @endif
        @endcan
        @can('users.edit')
            <a href="{{ route('users.edit', $user) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit User</a>
        @endcan
        <a href="{{ route('users.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="scm-card p-3 p-md-4 mb-3">
            <h6 class="fw-semibold mb-3">Account Details</h6>
            <dl class="row mb-0 small">
                <dt class="col-sm-4 text-muted">Full Name</dt>
                <dd class="col-sm-8 fw-semibold">{{ $user->name }}</dd>
                <dt class="col-sm-4 text-muted">Username</dt>
                <dd class="col-sm-8">{{ $user->username }}</dd>
                <dt class="col-sm-4 text-muted">Email</dt>
                <dd class="col-sm-8">{{ $user->email }}</dd>
                <dt class="col-sm-4 text-muted">Phone</dt>
                <dd class="col-sm-8">{{ $user->phone ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Role</dt>
                <dd class="col-sm-8"><span class="scm-badge scm-badge-primary">{{ $user->roles->first()?->name ?? 'None' }}</span></dd>
                <dt class="col-sm-4 text-muted">Access Scope</dt>
                <dd class="col-sm-8">{{ $user->access_scope?->label() }}</dd>
                @if (in_array($user->access_scope?->value, ['warehouse', 'branch'], true))
                    <dt class="col-sm-4 text-muted">Assigned Warehouses</dt>
                    <dd class="col-sm-8">
                        @forelse ($user->warehouses as $wh)
                            <span class="scm-badge scm-badge-neutral me-1 mb-1">{{ $wh->code }} — {{ $wh->name }}</span>
                        @empty
                            <span class="text-muted">None assigned</span>
                        @endforelse
                    </dd>
                @endif
                <dt class="col-sm-4 text-muted">Last Login</dt>
                <dd class="col-sm-8">{{ $user->last_login_at ? $user->last_login_at->format('d M Y, H:i') : 'Never' }}</dd>
                <dt class="col-sm-4 text-muted">Status</dt>
                <dd class="col-sm-8 mb-0"><x-status-badge :active="$user->is_active" /></dd>
            </dl>
        </div>
    </div>

    @can('users.edit')
        <div class="col-lg-5">
            <div class="scm-card p-3 p-md-4">
                <h6 class="fw-semibold mb-3">Reset Password</h6>
                <form method="POST" action="{{ route('users.reset-password', $user) }}">
                    @csrf
                    @method('PUT')
                    <x-form-input name="password" label="New Password" type="password" required help="Minimum 8 characters." />
                    <x-form-input name="password_confirmation" label="Confirm Password" type="password" required />
                    <button type="submit" class="btn btn-outline-primary btn-sm px-3">Reset Password</button>
                </form>
            </div>
        </div>
    @endcan
</div>
@endsection
