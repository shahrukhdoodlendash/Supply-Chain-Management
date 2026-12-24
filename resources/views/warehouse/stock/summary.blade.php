@extends('layouts.app')

@section('title', 'Stock Summary')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.stock.index') }}" class="text-decoration-none">Stock Overview</a></li>
    <li class="breadcrumb-item active" aria-current="page">Summary</li>
@endsection

@section('content')
<x-page-header title="Stock Summary" description="Totals per item across warehouses.">
    <x-slot:actions>
        <a href="{{ route('warehouse.stock.index') }}" class="btn btn-outline-secondary btn-sm">Detailed View</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected($warehouseId == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
        </form>
    </div>
</div>

<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Item</th><th>Unit</th><th class="text-end">On-Hand</th><th class="text-end">Reserved</th><th class="text-end">Available</th><th class="text-end">QC Hold</th></tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td><div class="fw-semibold">{{ $row->item->sku ?? '—' }}</div><div class="text-muted small">{{ $row->item->name ?? '' }}</div></td>
                        <td>{{ $row->item->unit->abbreviation ?? '—' }}</td>
                        <td class="text-end">{{ number_format((float) $row->on_hand, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $row->reserved, 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format((float) $row->on_hand - (float) $row->reserved, 3) }}</td>
                        <td class="text-end text-warning">{{ number_format((float) $row->qc_hold, 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-box-seam" title="No stock" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
</div>
@endsection
