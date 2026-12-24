@extends('layouts.app')

@section('title', 'Stock Overview')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Stock Overview</li>
@endsection

@section('content')
<x-page-header title="Stock Overview" description="Current inventory by item, warehouse, location and batch — derived from the stock ledger.">
    <x-slot:actions>
        <a href="{{ route('warehouse.stock.movements') }}" class="btn btn-outline-secondary btn-sm">Movement History</a>
        <a href="{{ route('warehouse.stock.summary') }}" class="btn btn-outline-primary btn-sm">Item Summary</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('warehouse.stock.index') }}" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Category</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($categories as $id => $name)<option value="{{ $id }}" @selected(($filters['category_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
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
                <label class="form-label small text-muted mb-1">Location</label>
                <select name="bin_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($bins as $id => $label)<option value="{{ $id }}" @selected(($filters['bin_id'] ?? '') == $id)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label small text-muted mb-1">Batch</label>
                <input type="text" name="batch" value="{{ $filters['batch'] ?? '' }}" class="form-control form-control-sm" placeholder="Batch #">
            </div>
            <div class="col-md-1">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="in_stock" @selected(($filters['status'] ?? '') === 'in_stock')>In Stock</option>
                    <option value="qc_hold" @selected(($filters['status'] ?? '') === 'qc_hold')>QC Hold</option>
                    <option value="empty" @selected(($filters['status'] ?? '') === 'empty')>Empty</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.stock.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Item</th><th>Category</th><th>Warehouse</th>
                    <th>Zone / Rack / Bin</th><th>Batch</th><th>Expiry</th>
                    <th class="text-end">On-Hand</th><th class="text-end">Reserved</th>
                    <th class="text-end">Available</th><th class="text-end">QC Hold</th><th>Unit</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($balances as $b)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $b->item->sku ?? '—' }}</div>
                            <div class="text-muted small">{{ $b->item->name ?? '' }}</div>
                        </td>
                        <td>{{ $b->item->category->name ?? '—' }}</td>
                        <td>{{ $b->warehouse->name ?? '—' }}</td>
                        <td>{{ $b->bin?->fullCode() ?? 'Unlocated' }}{{ $b->bin?->rack?->zone ? ' / '.$b->bin->rack->zone->code : '' }}</td>
                        <td>
                            @if ($b->batch)
                                <a href="{{ route('warehouse.batches.show', $b->batch) }}">{{ $b->batch->batch_number }}</a>
                            @else — @endif
                        </td>
                        <td>
                            @if ($b->batch?->expires_at)
                                @php $days = now()->startOfDay()->diffInDays($b->batch->expires_at, false); @endphp
                                <span class="{{ $days < 0 ? 'text-danger fw-semibold' : ($days <= 30 ? 'text-warning' : '') }}">{{ $b->batch->expires_at->format('d M Y') }}</span>
                            @else — @endif
                        </td>
                        <td class="text-end">{{ number_format((float) $b->on_hand_quantity, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $b->reserved_quantity, 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($b->availableQuantity(), 3) }}</td>
                        <td class="text-end text-warning">{{ number_format((float) $b->qc_hold_quantity, 3) }}</td>
                        <td>{{ $b->item->unit->abbreviation ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11"><x-empty-state icon="bi-box-seam" title="No stock records" message="Stock appears here once goods are put away." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($balances->hasPages())<div class="p-3">{{ $balances->links() }}</div>@endif
</div>
@endsection
