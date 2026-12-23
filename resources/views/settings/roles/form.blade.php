@extends('layouts.app')

@section('title', $role->exists ? 'Edit Role' : 'Create Role')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item"><a href="{{ route('roles.index') }}" class="text-decoration-none text-muted">Roles</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $role->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$role->exists ? 'Edit Role: '.$role->name : 'Create Role'" description="Configure role metadata and assigned permissions." />

<div class="scm-card p-3 p-md-4">
    <form method="POST" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}">
        @csrf
        @if ($role->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-5">
                <x-form-input name="name" label="Role Name" :value="$role->name" required :readonly="$role->is_system" />
            </div>
            <div class="col-md-7">
                <x-form-input name="description" label="Description" :value="$role->description" />
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $role->is_active)) @disabled($role->is_system)>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
            @if ($role->is_system)
                <input type="hidden" name="is_active" value="1">
            @endif
        </div>

        @can('permissions.assign')
            <hr class="my-3">
            <h6 class="fw-semibold mb-3">Assigned Permissions</h6>
            @if ($role->is_system)
                <div class="alert alert-info py-2 px-3 small">The Super Admin system role retains full administrative access across all modules.</div>
            @else
                <div class="row g-3 mb-3">
                    @foreach ($permissionsByModule as $module => $perms)
                        <div class="col-md-6 col-xl-4">
                            <div class="border rounded p-3 h-100 bg-light-subtle">
                                <div class="fw-semibold small text-uppercase text-muted mb-2">{{ str_replace('_', ' ', $module) }}</div>
                                @foreach ($perms as $perm)
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->name }}" id="perm_{{ $perm->id }}" @checked(in_array($perm->name, old('permissions', $assignedPermissions), true))>
                                        <label class="form-check-label small" for="perm_{{ $perm->id }}">
                                            <span class="fw-medium">{{ $perm->name }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        @endcan

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $role->exists ? 'Update Role' : 'Create Role' }}</button>
            <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
