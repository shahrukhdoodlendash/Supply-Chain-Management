@extends('layouts.app')

@section('title', 'GRN / Receiving')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">GRN / Receiving</li>
@endsection

@section('content')
<x-page-header title="Goods Received Notes" description="Receive goods against submitted purchase orders.">
    <x-slot:actions>
        @can('grn.create')
            <a href="{{ route('warehouse.grn.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> New GRN
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('warehouse.grn.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="GRN / PO / challan / supplier...">
            </div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? null) == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="supplier_id" class="form-select form-select-sm">
                    <option value="">All Suppliers</option>
                    @foreach ($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['supplier_id'] ?? null) == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $val => $label)
                        <option value="{{ $val }}" @selected(($filters['status'] ?? null) === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm" title="From">
            </div>
            <div class="col-md-1">
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm" title="To">
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.grn.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>GRN #</th>
                    <th>PO #</th>
                    <th>Supplier</th>
                    <th>Warehouse</th>
                    <th>Received Date</th>
                    <th>Items</th>
                    <th>Received Qty</th>
                    <th>Status</th>
                    <th>Received By</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($grns as $grn)
                    <tr>
                        <td class="fw-semibold">{{ $grn->grn_number }}</td>
                        <td>{{ $grn->purchaseOrder->po_number ?? '—' }}</td>
                        <td>{{ $grn->supplier->name ?? '—' }}</td>
                        <td>{{ $grn->warehouse->name ?? '—' }}</td>
                        <td>{{ $grn->received_date->format('d M Y') }}</td>
                        <td>{{ $grn->items_count }}</td>
                        <td>{{ number_format((float) $grn->received_total, 3) }}</td>
                        <td>
                            <span class="scm-badge scm-badge-{{ match($grn->status->value) { 'draft' => 'neutral', 'fully_received' => 'success', 'cancelled' => 'danger', default => 'warning' } }}">
                                {{ $grn->status->label() }}
                            </span>
                        </td>
                        <td>{{ $grn->receiver->name ?? '—' }}</td>
                        <td class="text-end">
                            <a href="{{ route('warehouse.grn.show', $grn) }}" class="btn btn-outline-primary btn-sm">View</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10"><x-empty-state icon="bi-box-seam" title="No GRNs found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($grns->hasPages())
        <div class="p-3">{{ $grns->links() }}</div>
    @endif
</div>
@endsection
