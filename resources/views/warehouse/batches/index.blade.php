@extends('layouts.app')

@section('title', 'Batches & Expiry')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Batches &amp; Expiry</li>
@endsection

@section('content')
<x-page-header title="Batches &amp; Expiry" description="Batch traceability and expiry tracking." />

<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('warehouse.batches.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Batch #, SKU or name..."></div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All items</option>
                    @foreach ($items as $id => $name)<option value="{{ $id }}" @selected(($filters['item_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="expiry" class="form-select form-select-sm">
                    <option value="">Any expiry</option>
                    <option value="7" @selected(($filters['expiry'] ?? '') === '7')>Expiring in 7 days</option>
                    <option value="15" @selected(($filters['expiry'] ?? '') === '15')>Expiring in 15 days</option>
                    <option value="30" @selected(($filters['expiry'] ?? '') === '30')>Expiring in 30 days</option>
                    <option value="expired" @selected(($filters['expiry'] ?? '') === 'expired')>Already expired</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.batches.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr><th>Batch #</th><th>Item</th><th>Supplier</th><th>Warehouse</th><th>GRN</th><th>Mfg Date</th><th>Expiry</th><th class="text-end">Received</th><th class="text-end">On Hand</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($batches as $b)
                    @php
                        $days = $b->expires_at ? now()->startOfDay()->diffInDays($b->expires_at, false) : null;
                        $qty = (float) ($qtys[$b->id] ?? 0);
                    @endphp
                    <tr>
                        <td class="fw-semibold">{{ $b->batch_number }}</td>
                        <td><div class="fw-semibold">{{ $b->item->sku ?? '—' }}</div><div class="text-muted small">{{ $b->item->name ?? '' }}</div></td>
                        <td>{{ $b->supplier->name ?? '—' }}</td>
                        <td>{{ $b->warehouse->name ?? '—' }}</td>
                        <td>{{ $b->goodsReceiptItem?->goodsReceipt->grn_number ?? '—' }}</td>
                        <td>{{ $b->manufactured_at?->format('d M Y') ?? '—' }}</td>
                        <td>
                            @if ($b->expires_at)
                                <span class="{{ $days < 0 ? 'text-danger fw-semibold' : ($days !== null && $days <= 30 ? 'text-warning' : '') }}">
                                    {{ $b->expires_at->format('d M Y') }}
                                    @if ($days < 0) (expired) @elseif ($days !== null) ({{ (int) $days }}d) @endif
                                </span>
                            @else — @endif
                        </td>
                        <td class="text-end">{{ number_format((float) $b->received_quantity, 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($qty, 3) }}</td>
                        <td>
                            @if ($b->expiryDatePassed() && $qty > 0)<span class="scm-badge scm-badge-danger">Expired</span>
                            @elseif ($days !== null && $days <= 30 && $qty > 0)<span class="scm-badge scm-badge-warning">Near expiry</span>
                            @else <span class="scm-badge scm-badge-success">Active</span> @endif
                        </td>
                        <td class="text-end"><a href="{{ route('warehouse.batches.show', $b) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="11"><x-empty-state icon="bi-upc-scan" title="No batches" message="Batches are created when goods are received with batch numbers." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($batches->hasPages())<div class="p-3">{{ $batches->links() }}</div>@endif
</div>
@endsection
