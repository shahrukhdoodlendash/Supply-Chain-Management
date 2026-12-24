@extends('layouts.app')

@section('title', 'QC Queue')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">QC Queue</li>
@endsection

@section('content')
<x-page-header title="QC Queue" description="Received items awaiting or undergoing quality inspection.">
    <x-slot:actions>
        <a href="{{ route('warehouse.qc.templates.index') }}" class="btn btn-outline-secondary btn-sm">Checklist Templates</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('warehouse.qc.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? null) == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Supplier</label>
                <select name="supplier_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['supplier_id'] ?? null) == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Item</label>
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($items as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['item_id'] ?? null) == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Show</label>
                <select name="show" class="form-select form-select-sm">
                    <option value="pending" @selected(($filters['show'] ?? 'pending') !== 'all')>Pending only</option>
                    <option value="all" @selected(($filters['show'] ?? '') === 'all')>All lines</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.qc.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>GRN</th>
                    <th>Supplier</th>
                    <th>Item</th>
                    <th>Warehouse</th>
                    <th class="text-end">Received</th>
                    <th class="text-end">Pending QC</th>
                    <th>Batch</th>
                    <th>Latest Result</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php $ri = $row['receipt_item']; @endphp
                    <tr>
                        <td class="fw-semibold">{{ $row['grn']->grn_number }}</td>
                        <td>{{ $row['grn']->supplier->name ?? '—' }}</td>
                        <td>
                            <div class="fw-semibold">{{ $ri->item->sku }}</div>
                            <div class="text-muted small">{{ $ri->item->name }}</div>
                        </td>
                        <td>{{ $row['grn']->warehouse->name ?? '—' }}</td>
                        <td class="text-end">{{ number_format((float) $ri->received_quantity, 3) }}</td>
                        <td class="text-end fw-semibold {{ $row['pending'] > 0 ? 'text-warning' : 'text-success' }}">{{ number_format($row['pending'], 3) }}</td>
                        <td>{{ $ri->batch_number ?? $ri->batch?->batch_number ?? '—' }}</td>
                        <td>
                            @if ($row['latest_result'])
                                <span class="scm-badge scm-badge-{{ match($row['latest_result']->value) { 'passed' => 'success', 'failed' => 'danger', 'quarantined' => 'warning', 'partially_passed' => 'primary', default => 'neutral' } }}">
                                    {{ $row['latest_result']->label() }}
                                </span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-end">
                            @can('qc.inspect')
                                @if ($row['pending'] > 0)
                                    <a href="{{ route('warehouse.qc.create', $ri) }}" class="btn btn-primary btn-sm">Inspect</a>
                                @endif
                            @endcan
                            <a href="{{ route('warehouse.qc.history', $ri) }}" class="btn btn-outline-secondary btn-sm">History</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-clipboard2-check" title="QC queue is clear" message="No received items are waiting for inspection." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
