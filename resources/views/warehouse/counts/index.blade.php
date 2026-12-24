@extends('layouts.app')

@section('title', 'Cycle Counts')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Cycle Counts &amp; Adjustments</li>
@endsection

@section('content')
<x-page-header title="Cycle Counts &amp; Adjustments" description="Physical stock counts and controlled corrections.">
    <x-slot:actions>
        <a href="{{ route('warehouse.adjustments.index') }}" class="btn btn-outline-secondary btn-sm">Adjustments</a>
        @can('cycle_counts.create')
            <a href="{{ route('warehouse.counts.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Count</a>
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
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="open" @selected(($filters['status'] ?? '') === 'open')>Open</option>
                    <option value="completed" @selected(($filters['status'] ?? '') === 'completed')>Completed</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.counts.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Count #</th><th>Warehouse</th><th>Type</th><th>Scope</th><th>Scheduled</th><th class="text-end">Lines</th><th>Status</th><th>Created By</th><th class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($counts as $c)
                    <tr>
                        <td class="fw-semibold">{{ $c->count_number }}</td>
                        <td>{{ $c->warehouse->name ?? '—' }}</td>
                        <td>{{ $c->count_type->label() }}</td>
                        <td class="small">{{ $c->bin?->fullCode() ?? ($c->zone?->code ?? 'Whole warehouse') }}{{ $c->item ? ' / '.$c->item->sku : '' }}</td>
                        <td>{{ $c->scheduled_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ $c->items_count }}</td>
                        <td><span class="scm-badge scm-badge-{{ $c->status === 'open' ? 'warning' : 'success' }}">{{ ucfirst($c->status) }}</span></td>
                        <td>{{ $c->creator->name ?? '—' }}</td>
                        <td class="text-end"><a href="{{ route('warehouse.counts.show', $c) }}" class="btn btn-outline-secondary btn-sm">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-clipboard-check" title="No counts" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($counts->hasPages())<div class="p-3">{{ $counts->links() }}</div>@endif
</div>
@endsection
