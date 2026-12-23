@extends('layouts.app')

@section('title', 'Permission Management')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item active" aria-current="page">Permissions</li>
@endsection

@section('content')
<x-page-header title="Permission Management" description="Manage granular module-based permissions and assign them directly to roles." />

<div class="row g-3">
    <div class="col-lg-3">
        <div class="scm-card">
            <div class="scm-card-header">
                <h6 class="fw-semibold mb-0">Select Role</h6>
            </div>
            <div class="list-group list-group-flush">
                @foreach ($roles as $role)
                    <a
                        href="{{ route('permissions.index', ['role_id' => $role->id]) }}"
                        class="list-group-item list-group-item-action d-flex align-items-center justify-content-between small py-2 {{ $selectedRole?->id === $role->id ? 'active' : '' }}"
                    >
                        <span>{{ $role->name }}</span>
                        <span class="badge {{ $selectedRole?->id === $role->id ? 'bg-light text-dark' : 'bg-secondary-subtle text-dark' }}">{{ $role->permissions->count() }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    <div class="col-lg-9">
        @if ($selectedRole)
            <div class="scm-card p-3 p-md-4">
                <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                    <div>
                        <h6 class="fw-semibold mb-0">{{ $selectedRole->name }}</h6>
                        <div class="text-muted small">{{ $selectedRole->description }}</div>
                    </div>
                    @if ($selectedRole->is_system)
                        <span class="scm-badge scm-badge-primary">Protected System Role</span>
                    @endif
                </div>

                <form method="POST" action="{{ route('permissions.sync', $selectedRole) }}">
                    @csrf
                    @method('PUT')

                    <div class="row g-3 mb-3">
                        @foreach ($permissionsByModule as $module => $perms)
                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="fw-semibold small text-uppercase text-muted mb-2">{{ str_replace('_', ' ', $module) }}</div>
                                    @foreach ($perms as $perm)
                                        <div class="form-check mb-1">
                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                name="permissions[]"
                                                value="{{ $perm->name }}"
                                                id="mperm_{{ $perm->id }}"
                                                @checked($selectedRole->is_system || in_array($perm->name, $assignedPermissions, true))
                                                @disabled($selectedRole->is_system || ! auth()->user()->can('permissions.assign'))
                                            >
                                            <label class="form-check-label small" for="mperm_{{ $perm->id }}">
                                                <span class="fw-medium">{{ $perm->name }}</span>
                                                @if ($perm->description)
                                                    <span class="d-block text-muted" style="font-size:0.74rem;">{{ $perm->description }}</span>
                                                @endif
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @can('permissions.assign')
                        @unless ($selectedRole->is_system)
                            <div class="pt-2 border-top d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary btn-sm px-4">Save Permissions for {{ $selectedRole->name }}</button>
                            </div>
                        @endunless
                    @endcan
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
