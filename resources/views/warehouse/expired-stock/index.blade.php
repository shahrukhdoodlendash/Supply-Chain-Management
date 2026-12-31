@extends('layouts.app')

@section('title', 'Expired Stock Report')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Expired Stock Report</li>
@endsection

@section('content')
<x-page-header title="Expired Stock Report" description="Current expired physical inventory by batch, location and bucket.">
    <x-slot:actions>
        <a href="{{ route('warehouse.expired-stock.export', request()->query()) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-download"></i> Export CSV
        </a>
        <a href="{{ route('warehouse.stock.index') }}" class="btn btn-outline-primary btn-sm">Stock Overview</a>
    </x-slot:actions>
</x-page-header>

{{-- Summary Cards --}}
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3 col-xl-2">
        <div class="scm-card p-3 text-center">
            <div class="text-muted small">Total Expired Qty</div>
            <div class="h4 fw-bold text-danger mb-0">{{ number_format($summary['total_physical'], 3) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
        <div class="scm-card p-3 text-center">
            <div class="text-muted small">On-Hand Expired</div>
            <div class="h5 fw-semibold text-warning mb-0">{{ number_format($summary['total_on_hand'], 3) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
        <div class="scm-card p-3 text-center">
            <div class="text-muted small">QC Hold Expired</div>
            <div class="h5 fw-semibold text-info mb-0">{{ number_format($summary['total_qc_hold'], 3) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
        <div class="scm-card p-3 text-center">
            <div class="text-muted small">Affected Batches</div>
            <div class="h5 fw-semibold mb-0">{{ number_format($summary['affected_batches']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
        <div class="scm-card p-3 text-center">
            <div class="text-muted small">Affected Items</div>
            <div class="h5 fw-semibold mb-0">{{ number_format($summary['affected_items']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
        <div class="scm-card p-3 text-center">
            <div class="text-muted small">Warehouses / Locations</div>
            <div class="h5 fw-semibold mb-0">{{ number_format($summary['affected_warehouses']) }} / {{ number_format($summary['affected_locations']) }}</div>
        </div>
    </div>
</div>

{{-- Filters --}}
<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('warehouse.expired-stock.index') }}" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Warehouse / Branch</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Warehouse Type</label>
                <select name="warehouse_type" class="form-select form-select-sm">
                    <option value="">All types</option>
                    @foreach ($warehouseTypes as $value => $label)<option value="{{ $value }}" @selected(($filters['warehouse_type'] ?? '') === $value)>{{ $label }}</option>@endforeach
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
                <label class="form-label small text-muted mb-1">Batch #</label>
                <input type="text" name="batch" value="{{ $filters['batch'] ?? '' }}" class="form-control form-control-sm" placeholder="Search batch...">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Bucket</label>
                <select name="bucket" class="form-select form-select-sm">
                    <option value="">All buckets</option>
                    @foreach ($buckets as $value => $label)<option value="{{ $value }}" @selected(($filters['bucket'] ?? '') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Expiry From</label>
                <input type="date" name="expiry_from" value="{{ $filters['expiry_from'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Expiry To</label>
                <input type="date" name="expiry_to" value="{{ $filters['expiry_to'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Days Overdue Min</label>
                <input type="number" name="days_overdue_min" value="{{ $filters['days_overdue_min'] ?? '' }}" class="form-control form-control-sm" min="0" placeholder="Min">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Days Overdue Max</label>
                <input type="number" name="days_overdue_max" value="{{ $filters['days_overdue_max'] ?? '' }}" class="form-control form-control-sm" min="0" placeholder="Max">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Bin / Location</label>
                <select name="bin_id" class="form-select form-select-sm">
                    <option value="">All locations</option>
                    @foreach ($bins as $id => $label)<option value="{{ $id }}" @selected(($filters['bin_id'] ?? '') == $id)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('warehouse.expired-stock.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

{{-- Results Table --}}
<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Item</th>
                    <th>Category</th>
                    <th>Batch</th>
                    <th>Expiry Date</th>
                    <th class="text-end">Days Overdue</th>
                    <th>Warehouse / Branch</th>
                    <th>Bin / Location</th>
                    <th>Bucket</th>
                    <th class="text-end">Physical Qty</th>
                    <th class="text-end">Reserved</th>
                    <th class="text-end">Available</th>
                    <th>Unit</th>
                    <th>Source Reference</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td class="fw-semibold">{{ $row['sku'] }}</td>
                        <td>{{ $row['item_name'] }}</td>
                        <td>{{ $row['category_name'] ?? '—' }}</td>
                        <td>
                            @if ($row['batch_id'])
                                <a href="{{ route('warehouse.batches.show', $row['batch_id']) }}">{{ $row['batch_number'] }}</a>
                            @else
                                {{ $row['batch_number'] }}
                            @endif
                        </td>
                        <td>
                            @if ($row['expires_at'])
                                <span class="text-danger fw-semibold">{{ $row['expires_at']->format('d M Y') }}</span>
                            @else — @endif
                        </td>
                        <td class="text-end text-danger fw-semibold">{{ $row['days_overdue'] !== null ? $row['days_overdue'].'d' : '—' }}</td>
                        <td>
                            {{ $row['warehouse_name'] }}
                            @if (! $row['warehouse_active'])
                                <span class="scm-badge scm-badge-neutral ms-1">Inactive</span>
                            @endif
                            <div class="text-muted small">{{ $row['warehouse_type'] }}</div>
                        </td>
                        <td>
                            @if ($row['has_bin'])
                                {{ $row['bin_code'] ?? 'Unlocated' }}
                                @if ($row['bin_active'] === false)
                                    <span class="scm-badge scm-badge-neutral ms-1">Inactive</span>
                                @endif
                            @else
                                <span class="text-muted">Unlocated</span>
                            @endif
                        </td>
                        <td>
                            @if ($row['bucket'] === 'on_hand')
                                <span class="scm-badge scm-badge-warning">On Hand</span>
                            @else
                                <span class="scm-badge scm-badge-primary">QC Hold</span>
                            @endif
                        </td>
                        <td class="text-end fw-semibold">{{ number_format($row['physical_quantity'], 3) }}</td>
                        <td class="text-end">
                            @if ($row['reserved_quantity'] !== null && $row['reserved_quantity'] > 0)
                                {{ number_format($row['reserved_quantity'], 3) }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end text-muted">0.000</td>
                        <td>{{ $row['unit_abbreviation'] ?? '—' }}</td>
                        <td>{{ $row['source_reference'] ?? '—' }}</td>
                        <td>
                            @php
                                $inactiveFlags = [];
                                if (! $row['item_active']) $inactiveFlags[] = 'Item';
                                if ($row['batch_status'] !== 'active') $inactiveFlags[] = 'Batch';
                                if (! $row['warehouse_active']) $inactiveFlags[] = 'Warehouse';
                                if ($row['bin_active'] === false) $inactiveFlags[] = 'Bin';
                            @endphp
                            @if ($inactiveFlags !== [])
                                <span class="scm-badge scm-badge-neutral">{{ implode(', ', $inactiveFlags) }} inactive</span>
                            @else
                                <span class="scm-badge scm-badge-success">Active</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="15"><x-empty-state icon="bi-exclamation-triangle" title="No expired stock" message="No expired physical inventory matches the current filters." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
</div>
@endsection
