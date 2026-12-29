@extends('layouts.app')

@section('title', 'Branches')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Branches</li>
@endsection

@section('content')
<x-page-header title="Branches" description="Manage branch locations, managers, contacts, and assigned employees.">
    <x-slot:actions>
        @can('branches.create')
            <a href="{{ route('branches.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Branch
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('branches.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4 col-lg-3">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search code, name, contact...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if ($search !== '' || $status)
                    <a href="{{ route('branches.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Branch Name</th>
                    <th>Manager</th>
                    <th>Contact</th>
                    <th>Employees</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($branches as $branch)
                    <tr>
                        <td class="fw-semibold">{{ $branch->code }}</td>
                        <td><a href="{{ route('branches.show', $branch) }}" class="text-dark fw-medium text-decoration-none">{{ $branch->name }}</a></td>
                        <td class="small">{{ $branch->manager?->name ?? 'Unassigned' }}</td>
                        <td class="small text-muted">{{ $branch->contact_person ?: ($branch->contact_number ?: '—') }}</td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $branch->users_count }}</span></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$branch->is_active" :target="'br-'.$branch->id" />
                                @can('branches.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($branch->is_active) data-toggle-status-url="{{ route('branches.toggle-status', $branch) }}" data-status-target="br-{{ $branch->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('branches.show', $branch) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('branches.edit')
                                <a href="{{ route('branches.edit', $branch) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('branches.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('branches.destroy', $branch) }}"
                                    data-confirm-title="Delete Branch"
                                    data-confirm-message="Are you sure you want to delete {{ $branch->code }} — {{ $branch->name }}? This cannot be undone if the branch has stock or transaction history."
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="bi-shop" title="No branches found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($branches->hasPages())
        <div class="px-3 py-2 border-top">{{ $branches->links() }}</div>
    @endif
</div>
@endsection
