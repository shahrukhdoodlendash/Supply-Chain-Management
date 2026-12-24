@extends('layouts.app')

@section('title', 'Pick Suggestions')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Pick Suggestions</li>
@endsection

@section('content')
<x-page-header title="Pick Suggestions" description="Recommended batches and locations for picking — expired, quarantined and rejected stock is excluded." />

<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('warehouse.picking.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Item</label>
                <select name="item_id" class="form-select form-select-sm" required>
                    <option value="">— select item —</option>
                    @foreach ($items as $id => $name)<option value="{{ $id }}" @selected(($input['item_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm" required>
                    <option value="">— select —</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($input['warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Quantity</label>
                <input type="number" name="quantity" step="0.001" min="0.001" class="form-control form-control-sm" value="{{ $input['quantity'] ?? '' }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Strategy</label>
                <select name="strategy" class="form-select form-select-sm">
                    @foreach ($strategies as $v => $l)<option value="{{ $v }}" @selected(($input['strategy'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-sm btn-primary">Suggest</button></div>
        </form>
    </div>
</div>

@if ($expiredWarning)
    <div class="alert alert-warning">Expired stock exists for this item in the selected warehouse and was excluded from suggestions.</div>
@endif

@if ($hasSearched)
<div class="scm-card">
    <div class="card-header bg-light"><strong>Suggestions</strong></div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>#</th><th>Item</th><th>Warehouse</th><th>Suggested Batch</th><th>Location</th><th>Expiry</th><th class="text-end">Available</th><th class="text-end">Pick Qty</th><th>Strategy</th></tr></thead>
            <tbody>
                @forelse ($results as $i => $r)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $r['item']->sku }} — {{ $r['item']->name }}</td>
                        <td>{{ $warehouses[$r['warehouse_id']] ?? '—' }}</td>
                        <td>{{ $r['batch']->batch_number ?? '—' }}</td>
                        <td>{{ $r['bin']->fullCode() ?? 'Unlocated' }}</td>
                        <td>{{ $r['expires_at']?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ number_format((float) $r['available'], 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format((float) $r['suggested_quantity'], 3) }}</td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $r['strategy']->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-hand-index" title="No eligible stock" message="Insufficient available stock for the requested quantity." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
