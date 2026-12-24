@extends('layouts.app')

@section('title', 'Stock Movements')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.stock.index') }}" class="text-decoration-none">Stock Overview</a></li>
    <li class="breadcrumb-item active" aria-current="page">Movements</li>
@endsection

@section('content')
<x-page-header title="Stock Movements" description="Auditable ledger of every inventory change.">
    <x-slot:actions>
        <a href="{{ route('warehouse.stock.index') }}" class="btn btn-outline-secondary btn-sm">Back to Overview</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('warehouse.stock.movements') }}" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Item</label>
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($items as $id => $name)<option value="{{ $id }}" @selected(($filters['item_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($types as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2"><label class="form-label small text-muted mb-1">From</label><input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label small text-muted mb-1">To</label><input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm"></div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.stock.movements') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Movement #</th><th>Date</th><th>Type</th><th>Warehouse</th><th>Reference</th><th>Items</th><th>By</th></tr></thead>
            <tbody>
                @forelse ($movements as $m)
                    <tr>
                        <td class="fw-semibold">{{ $m->movement_number }}</td>
                        <td>{{ $m->movement_date->format('d M Y') }}</td>
                        <td><span class="scm-badge scm-badge-primary">{{ $m->type->label() }}</span></td>
                        <td>{{ $m->warehouse->name ?? '—' }}</td>
                        <td class="small">{{ $m->reference ? class_basename($m->reference).' #'.$m->reference->id : '—' }}{{ $m->notes ? ' — '.$m->notes : '' }}</td>
                        <td class="small">
                            @foreach ($m->items as $li)
                                <div>{{ $li->item->sku ?? '' }}: {{ number_format((float) $li->quantity, 3) }}{{ $li->bin ? ' @ '.$li->bin->fullCode() : '' }}{{ $li->batch ? ' ('.$li->batch->batch_number.')' : '' }}</div>
                            @endforeach
                        </td>
                        <td>{{ $m->creator->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="bi-arrow-left-right" title="No movements" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($movements->hasPages())<div class="p-3">{{ $movements->links() }}</div>@endif
</div>
@endsection
