@extends('layouts.app')

@section('title', 'Putaway History')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.putaway.index') }}" class="text-decoration-none">Putaway</a></li>
    <li class="breadcrumb-item active" aria-current="page">History</li>
@endsection

@section('content')
<x-page-header title="Putaway History" description="Completed putaway placements.">
    <x-slot:actions>
        <a href="{{ route('warehouse.putaway.index') }}" class="btn btn-outline-secondary btn-sm">Back to Queue</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected($warehouseId == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Filter</button></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Date/Time</th><th>Item</th><th>Warehouse</th><th>Zone / Rack / Bin</th><th>Batch</th><th class="text-end">Quantity</th><th>By</th></tr></thead>
            <tbody>
                @forelse ($putaways as $p)
                    <tr>
                        <td>{{ $p->putaway_at?->format('d M Y H:i') }}</td>
                        <td>
                            <div class="fw-semibold">{{ $p->item->sku ?? '—' }}</div>
                            <div class="text-muted small">{{ $p->item->name ?? '' }}</div>
                        </td>
                        <td>{{ $p->warehouse->name ?? '—' }}</td>
                        <td>{{ $p->bin?->fullCode() ?? '—' }}{{ $p->bin ? ' — '.$p->bin->name : '' }}</td>
                        <td>{{ $p->batch->batch_number ?? '—' }}</td>
                        <td class="text-end fw-semibold">{{ number_format((float) $p->quantity, 3) }}</td>
                        <td>{{ $p->creator->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="bi-boxes" title="No putaway records" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($putaways->hasPages())<div class="p-3">{{ $putaways->links() }}</div>@endif
</div>
@endsection
