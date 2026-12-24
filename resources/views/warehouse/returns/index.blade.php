@extends('layouts.app')

@section('title', 'Supplier Returns')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Supplier Returns &amp; Replacements</li>
@endsection

@section('content')
<x-page-header title="Supplier Returns &amp; Replacements" description="Return goods to suppliers and track expected replacements.">
    <x-slot:actions>
        @can('supplier_returns.create')
            <a href="{{ route('warehouse.returns.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Return</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Return #..."></div>
            <div class="col-md-2">
                <select name="supplier_id" class="form-select form-select-sm">
                    <option value="">All suppliers</option>
                    @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected(($filters['supplier_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.returns.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Return #</th><th>Supplier</th><th>GRN</th><th>Warehouse</th><th>Date</th><th>Reason</th><th class="text-end">Items</th><th>Status</th><th class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($returns as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r->return_number }}</td>
                        <td>{{ $r->supplier->name ?? '—' }}</td>
                        <td>{{ $r->goodsReceipt->grn_number ?? '—' }}</td>
                        <td>{{ $r->warehouse->name ?? '—' }}</td>
                        <td>{{ $r->return_date->format('d M Y') }}</td>
                        <td>{{ $r->reason->label() }}</td>
                        <td class="text-end">{{ $r->items_count }}</td>
                        <td><span class="scm-badge scm-badge-{{ match($r->status->value) { 'completed' => 'success', 'rejected','cancelled' => 'danger', 'draft','submitted' => 'neutral', 'approved' => 'primary', default => 'warning' } }}">{{ $r->status->label() }}</span></td>
                        <td class="text-end"><a href="{{ route('warehouse.returns.show', $r) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-arrow-return-left" title="No returns" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($returns->hasPages())<div class="p-3">{{ $returns->links() }}</div>@endif
</div>
@endsection
