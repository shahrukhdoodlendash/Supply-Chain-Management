@extends('layouts.app')

@section('title', 'Warehouses')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item active" aria-current="page">Warehouses</li>
@endsection

@section('content')
<x-page-header title="Warehouses" description="Manage physical warehouse locations, types, managers, and contact details.">
    <x-slot:actions>
        @can('warehouses.create')
            <a href="{{ route('warehouses.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Warehouse
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('warehouses.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4 col-lg-3">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search code, name, contact...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    @foreach ($types as $val => $label)
                        <option value="{{ $val }}" @selected($type === $val)>{{ $label }}</option>
                    @endforeach
                </select>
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
                @if ($search !== '' || $type || $status)
                    <a href="{{ route('warehouses.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Warehouse Name</th>
                    <th>Type</th>
                    <th>Manager</th>
                    <th>Contact</th>
                    <th>PAR Configs</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($warehouses as $warehouse)
                    <tr>
                        <td class="fw-semibold">{{ $warehouse->code }}</td>
                        <td><a href="{{ route('warehouses.show', $warehouse) }}" class="text-dark fw-medium text-decoration-none">{{ $warehouse->name }}</a></td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $warehouse->type?->label() }}</span></td>
                        <td class="small">{{ $warehouse->manager?->name ?? 'Unassigned' }}</td>
                        <td class="small text-muted">{{ $warehouse->contact_person ?: ($warehouse->contact_number ?: '—') }}</td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $warehouse->par_targets_count }}</span></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$warehouse->is_active" :target="'wh-'.$warehouse->id" />
                                @can('warehouses.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($warehouse->is_active) data-toggle-status-url="{{ route('warehouses.toggle-status', $warehouse) }}" data-status-target="wh-{{ $warehouse->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('warehouses.show', $warehouse) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('warehouses.edit')
                                <a href="{{ route('warehouses.edit', $warehouse) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('warehouses.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('warehouses.destroy', $warehouse) }}"
                                    data-confirm-title="Delete Warehouse"
                                    data-confirm-message="Are you sure you want to delete {{ $warehouse->code }} — {{ $warehouse->name }}?"
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty-state icon="bi-buildings" title="No warehouses found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($warehouses->hasPages())
        <div class="px-3 py-2 border-top">{{ $warehouses->links() }}</div>
    @endif
</div>
@endsection
