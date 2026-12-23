@extends('layouts.app')

@section('title', $role->name.' — Role Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item"><a href="{{ route('roles.index') }}" class="text-decoration-none text-muted">Roles</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $role->name }}</li>
@endsection

@section('content')
<x-page-header :title="$role->name" :description="$role->description ?: 'Role configuration and assigned users.'">
    <x-slot:actions>
        @can('roles.edit')
            <a href="{{ route('roles.edit', $role) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit Role</a>
        @endcan
        <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="scm-card p-3 p-md-4">
            <h6 class="fw-semibold mb-3">Permissions ({{ $role->permissions->count() }})</h6>
            <div class="row g-3">
                @forelse ($permissionsByModule as $module => $perms)
                    <div class="col-md-6">
                        <div class="border rounded p-2 px-3 bg-light-subtle h-100">
                            <div class="small fw-semibold text-uppercase text-muted mb-1">{{ str_replace('_', ' ', $module) }}</div>
                            <div class="d-flex flex-wrap gap-1">
                                @foreach ($perms as $perm)
                                    <span class="scm-badge scm-badge-neutral">{{ $perm->name }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-muted small">No permissions assigned to this role.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="scm-card p-3 p-md-4">
            <h6 class="fw-semibold mb-3">Assigned Users ({{ $role->users->count() }})</h6>
            <ul class="list-unstyled mb-0 small">
                @forelse ($role->users as $assignedUser)
                    <li class="py-2 border-bottom d-flex align-items-center justify-content-between">
                        <div>
                            <div class="fw-medium">{{ $assignedUser->name }}</div>
                            <div class="text-muted" style="font-size:0.74rem;">{{ $assignedUser->email }}</div>
                        </div>
                        <x-status-badge :active="$assignedUser->is_active" />
                    </li>
                @empty
                    <li class="text-muted">No users currently assigned to this role.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
