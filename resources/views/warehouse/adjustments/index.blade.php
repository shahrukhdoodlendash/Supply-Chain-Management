@extends('layouts.app')

@section('title', 'Stock Adjustments')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Adjustments</li>
@endsection

@section('content')
<x-page-header title="Stock Adjustments" description="Controlled inventory corrections requiring approval.">
    <x-slot:actions>
        <a href="{{ route('warehouse.counts.index') }}" class="btn btn-outline-secondary btn-sm">Cycle Counts</a>
        @can('adjustments.create')
            <a href="{{ route('warehouse.adjustments.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Adjustment</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.adjustments.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Adjustment #</th><th>Warehouse</th><th>Reason</th><th class="text-end">Lines</th><th>Status</th><th>Requested By</th><th>Approved By</th><th class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($adjustments as $a)
                    <tr>
                        <td class="fw-semibold">{{ $a->adjustment_number }}</td>
                        <td>{{ $a->warehouse->name ?? '—' }}</td>
                        <td>{{ $a->reason->label() }}</td>
                        <td class="text-end">{{ $a->items_count }}</td>
                        <td><span class="scm-badge scm-badge-{{ match($a->status->value) { 'pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', default => 'neutral' } }}">{{ $a->status->label() }}</span></td>
                        <td>{{ $a->requester->name ?? '—' }}</td>
                        <td>{{ $a->approver->name ?? '—' }}</td>
                        <td class="text-end"><a href="{{ route('warehouse.adjustments.show', $a) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty-state icon="bi-sliders" title="No adjustments" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($adjustments->hasPages())<div class="p-3">{{ $adjustments->links() }}</div>@endif
</div>
@endsection
