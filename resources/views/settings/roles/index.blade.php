@extends('layouts.app')

@section('title', 'Role Management')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item active" aria-current="page">Roles</li>
@endsection

@section('content')
<x-page-header title="Role Management" description="Configure organizational roles and assign granular module permissions.">
    <x-slot:actions>
        @can('roles.create')
            <a href="{{ route('roles.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Create Role
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Role Name</th>
                    <th>Description</th>
                    <th>Permissions</th>
                    <th>Users</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($roles as $role)
                    <tr>
                        <td class="fw-semibold">
                            <a href="{{ route('roles.show', $role) }}" class="text-dark text-decoration-none">{{ $role->name }}</a>
                            @if ($role->is_system)
                                <span class="scm-badge scm-badge-primary ms-1">System</span>
                            @endif
                        </td>
                        <td class="small text-muted">{{ $role->description ?: '—' }}</td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $role->permissions_count }}</span></td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $role->users_count }}</span></td>
                        <td><x-status-badge :active="(bool) $role->is_active" /></td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('roles.show', $role) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('roles.edit')
                                <a href="{{ route('roles.edit', $role) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('roles.delete')
                                @unless ($role->is_system)
                                    <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                        data-confirm-action="{{ route('roles.destroy', $role) }}"
                                        data-confirm-title="Delete Role"
                                        data-confirm-message="Are you sure you want to delete role {{ $role->name }}?"
                                        data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                                @endunless
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-shield-lock" title="No roles configured" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($roles->hasPages())
        <div class="px-3 py-2 border-top">{{ $roles->links() }}</div>
    @endif
</div>
@endsection
