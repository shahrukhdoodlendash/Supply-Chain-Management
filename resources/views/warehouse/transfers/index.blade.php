@extends('layouts.app')

@section('title', 'Warehouse Transfers')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Transfers &amp; Markup</li>
@endsection

@section('content')
<x-page-header title="Warehouse Transfers &amp; Markup" description="Move inventory between warehouses with full traceability.">
    <x-slot:actions>
        @can('transfers.create')
            <a href="{{ route('warehouse.transfers.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Transfer</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Transfer #..."></div>
            <div class="col-md-2">
                <select name="source_warehouse_id" class="form-select form-select-sm">
                    <option value="">Source: all</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['source_warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="destination_warehouse_id" class="form-select form-select-sm">
                    <option value="">Destination: all</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['destination_warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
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
                <a href="{{ route('warehouse.transfers.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Transfer #</th><th>From</th><th>To</th><th>Date</th><th>Expected</th><th class="text-end">Items</th><th>Status</th><th>Requested By</th><th class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($transfers as $t)
                    <tr>
                        <td class="fw-semibold">{{ $t->transfer_number }}</td>
                        <td>{{ $t->sourceWarehouse->name ?? '—' }}</td>
                        <td>{{ $t->destinationWarehouse->name ?? '—' }}</td>
                        <td>{{ $t->transfer_date->format('d M Y') }}</td>
                        <td>{{ $t->expected_arrival_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ $t->items_count }}</td>
                        <td><span class="scm-badge scm-badge-{{ match($t->status->value) { 'received' => 'success', 'cancelled' => 'danger', 'draft','submitted','approved' => 'neutral', 'dispatched','in_transit','partially_received' => 'primary', default => 'warning' } }}">{{ $t->status->label() }}</span></td>
                        <td>{{ $t->requester->name ?? '—' }}</td>
                        <td class="text-end"><a href="{{ route('warehouse.transfers.show', $t) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-arrow-left-right" title="No transfers" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($transfers->hasPages())<div class="p-3">{{ $transfers->links() }}</div>@endif
</div>
@endsection
