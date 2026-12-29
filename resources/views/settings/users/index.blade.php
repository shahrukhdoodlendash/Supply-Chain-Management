@extends('layouts.app')

@section('title', 'User Access Management')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item active" aria-current="page">User Access</li>
@endsection

@section('content')
<x-page-header title="User Access Management" description="Manage system users, roles, access scopes, and warehouse assignments.">
    <x-slot:actions>
        @can('users.create')
            <a href="{{ route('users.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add User
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('users.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4 col-lg-3">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search name, username, email...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="role" class="form-select form-select-sm">
                    <option value="">All Roles</option>
                    @foreach ($roles as $rName)
                        <option value="{{ $rName }}" @selected($role === $rName)>{{ $rName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="access_scope" class="form-select form-select-sm">
                    <option value="">All Scopes</option>
                    @foreach ($scopes as $val => $label)
                        <option value="{{ $val }}" @selected($scope === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-lg-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if ($search !== '' || $role || $scope || $status)
                    <a href="{{ route('users.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Access Scope</th>
                    <th>Last Login</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                @if ($user->profile_image_url)
                                    <img src="{{ $user->profile_image_url }}" alt="{{ $user->name }}" class="scm-avatar">
                                @else
                                    <span class="scm-avatar">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                                @endif
                                <div>
                                    <a href="{{ route('users.show', $user) }}" class="fw-semibold text-dark text-decoration-none">{{ $user->name }}</a>
                                    <div class="text-muted small">{{ $user->email }}</div>
                                </div>
                            </div>
                        </td>
                        <td><span class="scm-badge scm-badge-primary">{{ $user->roles->first()?->name ?? 'None' }}</span></td>
                        <td class="small">
                            {{ $user->access_scope?->label() }}
                            @if (in_array($user->access_scope?->value, ['warehouse', 'branch'], true) && $user->warehouses->isNotEmpty())
                                <div class="text-muted" style="font-size:0.74rem;">{{ $user->warehouses->pluck('code')->join(', ') }}</div>
                            @endif
                        </td>
                        <td class="small text-muted">{{ $user->last_login_at ? $user->last_login_at->diffForHumans() : 'Never' }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$user->is_active" :target="'user-'.$user->id" />
                                @can('users.edit')
                                    @if (auth()->id() !== $user->id)
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" role="switch" @checked($user->is_active) data-toggle-status-url="{{ route('users.toggle-status', $user) }}" data-status-target="user-{{ $user->id }}">
                                        </div>
                                    @endif
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('users.show', $user) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('users.impersonate')
                                @if (! session()->has('impersonator_id') && auth()->id() !== $user->id && $user->is_active && (! $user->isSuperAdmin() || auth()->user()->isSuperAdmin()))
                                    <button type="button" class="btn btn-sm btn-light border text-primary" title="Impersonate"
                                        data-confirm-action="{{ route('users.impersonate', $user) }}"
                                        data-confirm-method="POST"
                                        data-confirm-title="Impersonate User"
                                        data-confirm-message="Switch your active session to {{ $user->name }} ({{ $user->email }})?"
                                        data-confirm-button="Impersonate"
                                        data-confirm-class="btn-primary"><i class="bi bi-person-check"></i></button>
                                @endif
                            @endcan
                            @can('users.edit')
                                <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('users.delete')
                                @if (auth()->id() !== $user->id)
                                    <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                        data-confirm-action="{{ route('users.destroy', $user) }}"
                                        data-confirm-title="Delete User"
                                        data-confirm-message="Are you sure you want to delete {{ $user->name }}?"
                                        data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-people" title="No users found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($users->hasPages())
        <div class="px-3 py-2 border-top">{{ $users->links() }}</div>
    @endif
</div>
@endsection
