@extends('layouts.app')

@section('title', 'Suppliers')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.suppliers.index') }}" class="text-decoration-none text-muted">Suppliers</a></li>
    <li class="breadcrumb-item active" aria-current="page">Supplier Master</li>
@endsection

@section('content')
<x-page-header title="Supplier Master" description="Centralized supplier directory, sourcing coverage, and procurement history.">
    <x-slot:actions>
        @can('suppliers.create')
            <a href="{{ route('procurement.suppliers.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Supplier
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('procurement.suppliers.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control form-control-sm" placeholder="Search code, name, contact, email...">
            </div>
            <div class="col-md-3">
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    @foreach ($types as $val => $label)
                        <option value="{{ $val }}" @selected($filters['type'] === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if (collect($filters)->filter()->isNotEmpty())
                    <a href="{{ route('procurement.suppliers.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Supplier</th>
                    <th>Type</th>
                    <th>Contact</th>
                    <th>Location</th>
                    <th class="text-center">Assignments</th>
                    <th class="text-center">Sourced Items</th>
                    <th class="text-center">POs</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($suppliers as $supplier)
                    <tr>
                        <td>
                            <a href="{{ route('procurement.suppliers.show', $supplier) }}" class="fw-semibold text-dark text-decoration-none">{{ $supplier->name }}</a>
                            <div class="text-muted" style="font-size:0.74rem;">{{ $supplier->code }}@if ($supplier->legal_name) · {{ $supplier->legal_name }}@endif</div>
                        </td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $supplier->type->label() }}</span></td>
                        <td class="small">
                            {{ $supplier->contact_person ?? '—' }}
                            @if ($supplier->email)<div class="text-muted" style="font-size:0.72rem;">{{ $supplier->email }}</div>@endif
                        </td>
                        <td class="small">{{ $supplier->city?->name ?? $supplier->country ?? '—' }}</td>
                        <td class="text-center small">{{ $supplier->assignments_count }}</td>
                        <td class="text-center small">{{ $supplier->supplier_items_count }}</td>
                        <td class="text-center small">{{ $supplier->purchase_orders_count }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$supplier->is_active" :target="'supplier-'.$supplier->id" />
                                @can('suppliers.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($supplier->is_active) data-toggle-status-url="{{ route('procurement.suppliers.toggle-status', $supplier) }}" data-status-target="supplier-{{ $supplier->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('procurement.suppliers.show', $supplier) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('suppliers.edit')
                                <a href="{{ route('procurement.suppliers.edit', $supplier) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('suppliers.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('procurement.suppliers.destroy', $supplier) }}"
                                    data-confirm-title="Delete Supplier"
                                    data-confirm-message="Are you sure you want to delete {{ $supplier->code }} — {{ $supplier->name }}?"
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-truck" title="No suppliers found" message="Add suppliers to enable sourcing and purchase orders." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($suppliers->hasPages())
        <div class="px-3 py-2 border-top">{{ $suppliers->links() }}</div>
    @endif
</div>
@endsection
