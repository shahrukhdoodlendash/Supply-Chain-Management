@extends('layouts.app')

@section('title', $scope === 'draft' ? 'Draft Purchase Orders' : 'Purchase Orders')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.purchase-orders.index') }}" class="text-decoration-none text-muted">Purchase Orders</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $scope === 'draft' ? 'Drafts' : 'All Orders' }}</li>
@endsection

@section('content')
<x-page-header :title="$scope === 'draft' ? 'Draft Purchase Orders' : 'Purchase Orders'" description="{{ $scope === 'draft' ? 'Orders being prepared. Drafts do not affect inventory or supplier commitments.' : 'All purchase orders across statuses.' }}">
    <x-slot:actions>
        <a href="{{ route('procurement.purchase-orders.index') }}" class="btn btn-outline-secondary btn-sm {{ $scope === 'all' ? 'active' : '' }}">All</a>
        <a href="{{ route('procurement.purchase-orders.drafts') }}" class="btn btn-outline-secondary btn-sm {{ $scope === 'draft' ? 'active' : '' }}">Drafts</a>
        @can('purchase_orders.create')
            <a href="{{ route('procurement.purchase-orders.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> New Purchase Order
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ $scope === 'draft' ? route('procurement.purchase-orders.drafts') : route('procurement.purchase-orders.index') }}" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control form-control-sm" placeholder="Search PO / reference...">
            </div>
            <div class="col-md-2">
                <select name="supplier_id" class="form-select form-select-sm">
                    <option value="">All Suppliers</option>
                    @foreach ($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected((string) $filters['supplierId'] === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected((string) $filters['warehouseId'] === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="team_id" class="form-select form-select-sm">
                    <option value="">All Teams</option>
                    @foreach ($teams as $id => $name)
                        <option value="{{ $id }}" @selected((string) $filters['teamId'] === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            @if ($scope === 'all')
                <div class="col-md-1">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Status</option>
                        @foreach ($statuses as $val => $label)
                            <option value="{{ $val }}" @selected($filters['status'] === $val)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-1">
                <input type="date" name="date_from" value="{{ $filters['dateFrom'] }}" class="form-control form-control-sm" title="From date">
            </div>
            <div class="col-md-1">
                <input type="date" name="date_to" value="{{ $filters['dateTo'] }}" class="form-control form-control-sm" title="To date">
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ $scope === 'draft' ? route('procurement.purchase-orders.drafts') : route('procurement.purchase-orders.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>PO Number</th>
                    <th>Supplier</th>
                    <th>Warehouse</th>
                    <th>Team</th>
                    <th>Order Date</th>
                    <th>Expected</th>
                    <th class="text-center">Items</th>
                    <th class="text-end">Total Qty</th>
                    <th class="text-end">Grand Total</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td class="fw-medium text-nowrap">
                            <a href="{{ route('procurement.purchase-orders.show', $order) }}" class="text-dark text-decoration-none">{{ $order->po_number }}</a>
                            @if ($order->reference_number)
                                <div class="text-muted" style="font-size:0.72rem;">Ref: {{ $order->reference_number }}</div>
                            @endif
                        </td>
                        <td class="small">{{ $order->supplier->name ?? '—' }}</td>
                        <td class="small">{{ $order->warehouse->name ?? '—' }}</td>
                        <td class="small">{{ $order->procurementTeam->name ?? '—' }}</td>
                        <td class="small text-nowrap">{{ $order->order_date?->format('d M Y') }}</td>
                        <td class="small text-nowrap">{{ $order->expected_delivery_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-center small">{{ $order->items_count }}</td>
                        <td class="text-end small">{{ rtrim(rtrim((string) $order->total_quantity, '0'), '.') ?: '0' }}</td>
                        <td class="text-end small text-nowrap fw-medium">{{ number_format((float) $order->grand_total, 2) }} {{ $order->currency?->code ?? '' }}</td>
                        <td><span class="scm-badge scm-badge-{{ $order->status->value === 'draft' ? 'neutral' : 'primary' }}">{{ $order->status->label() }}</span></td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('procurement.purchase-orders.show', $order) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @if ($order->isDraft())
                                @can('purchase_orders.edit')
                                    <a href="{{ route('procurement.purchase-orders.edit', $order) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                                @endcan
                                @can('purchase_orders.duplicate')
                                    <form method="POST" action="{{ route('procurement.purchase-orders.duplicate', $order) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-light border" title="Duplicate"><i class="bi bi-files"></i></button>
                                    </form>
                                @endcan
                                @can('purchase_orders.delete')
                                    <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                        data-confirm-action="{{ route('procurement.purchase-orders.destroy', $order) }}"
                                        data-confirm-title="Delete Draft"
                                        data-confirm-message="Delete draft {{ $order->po_number }}? This cannot be undone."
                                        data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11"><x-empty-state icon="bi-receipt" title="No purchase orders" message="Create a draft purchase order to get started." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())
        <div class="px-3 py-2 border-top">{{ $orders->links() }}</div>
    @endif
</div>
@endsection
