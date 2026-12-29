@extends('layouts.app')

@section('title', 'GRN '.$grn->grn_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.grn.index') }}" class="text-decoration-none">GRN / Receiving</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $grn->grn_number }}</li>
@endsection

@section('content')
@php
    $badge = match($grn->status->value) { 'draft' => 'neutral', 'fully_received' => 'success', 'cancelled' => 'danger', 'received' => 'primary', default => 'warning' };
@endphp
<x-page-header :title="'GRN '.$grn->grn_number" :description="'Against PO '.($grn->purchaseOrder->po_number ?? '—')">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ $badge }}">{{ $grn->status->label() }}</span>
        @if ($grn->status === \App\Enums\GrnStatus::Draft)
            @can('grn.edit')
                <a href="{{ route('warehouse.grn.edit', $grn) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                <form method="POST" action="{{ route('warehouse.grn.confirm', $grn) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Confirm GRN {{ $grn->grn_number }}? This posts received quantities into QC hold.">
                    @csrf
                    @if ($expiredItems->isNotEmpty() && $canReceiveExpired)
                        <input type="text" name="expiry_exception_reason" class="form-control form-control-sm d-inline-block" style="width: 220px;" placeholder="Expiry exception reason (required)" required>
                    @endif
                    <button class="btn btn-success btn-sm">Confirm &amp; Post to QC</button>
                </form>
            @endcan
            @can('grn.cancel')
                <form method="POST" action="{{ route('warehouse.grn.cancel', $grn) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Cancel this draft GRN?">
                    @csrf
                    <button class="btn btn-outline-danger btn-sm">Cancel GRN</button>
                </form>
            @endcan
        @elseif (in_array($grn->status, [\App\Enums\GrnStatus::Received, \App\Enums\GrnStatus::PartiallyReceived], true))
            @can('grn.cancel')
                <form method="POST" action="{{ route('warehouse.grn.cancel', $grn) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Cancel GRN {{ $grn->grn_number }}? QC-hold stock will be reversed.">
                    @csrf
                    <input type="hidden" name="reason" value="Cancelled from GRN page">
                    <button class="btn btn-outline-danger btn-sm">Cancel GRN</button>
                </form>
            @endcan
        @endif
    </x-slot:actions>
</x-page-header>

@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

@if ($expiredItems->isNotEmpty())
    <div class="alert alert-warning py-2">
        <strong>Expired batch(es) on this GRN:</strong>
        @foreach ($expiredItems as $expiredItem)
            {{ $expiredItem->item->sku ?? 'Item #'.$expiredItem->item_id }}{{ $expiredItem->batch_number ? ' / '.$expiredItem->batch_number : '' }} (expiry {{ $expiredItem->expires_at?->format('d M Y') ?? '—' }}){{ !$loop->last ? ', ' : '' }}
        @endforeach
        @if ($canReceiveExpired)
            Confirmation requires the receive-expired permission and a recorded reason. Expired stock stays in QC hold and can never be sold, allocated or put away.
        @else
            Confirmation will be blocked — receiving expired batches requires the receive-expired permission.
        @endif
    </div>
@endif

<div class="row">
    <div class="col-lg-8">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Received Items</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Unit</th>
                            <th class="text-end">Ordered</th>
                            <th class="text-end">Received</th>
                            <th class="text-end">Damaged</th>
                            <th class="text-end">Rejected</th>
                            <th class="text-end">Accepted</th>
                            <th>Batch</th>
                            <th>Expiry</th>
                            <th class="text-end">QC / Putaway</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($grn->items as $item)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $item->item->sku }}</div>
                                    <div class="text-muted small">{{ $item->item->name }}</div>
                                </td>
                                <td>{{ $item->unit->abbreviation ?? '—' }}</td>
                                <td class="text-end">{{ number_format((float) $item->ordered_quantity, 3) }}</td>
                                <td class="text-end fw-semibold">{{ number_format((float) $item->received_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $item->damaged_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $item->rejected_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $item->accepted_quantity, 3) }}</td>
                                <td>{{ $item->batch_number ?? $item->batch?->batch_number ?? '—' }}</td>
                                <td>{{ $item->expires_at?->format('d M Y') ?? '—' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('warehouse.qc.history', $item) }}" class="btn btn-outline-secondary btn-sm">QC</a>
                                    @can('putaway.execute')
                                        <a href="{{ route('warehouse.putaway.index', ['warehouse_id' => $grn->warehouse_id]) }}" class="btn btn-outline-primary btn-sm">Putaway</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Details</strong></div>
            <div class="card-body p-0">
                <table class="table scm-table mb-0">
                    <tbody>
                        <tr><th>PO Number</th><td>{{ $grn->purchaseOrder->po_number ?? '—' }}</td></tr>
                        <tr><th>Supplier</th><td>{{ $grn->supplier->name ?? '—' }}</td></tr>
                        <tr><th>Warehouse</th><td>{{ $grn->warehouse->name ?? '—' }}</td></tr>
                        <tr><th>Received Date</th><td>{{ $grn->received_date->format('d M Y') }}</td></tr>
                        <tr><th>Challan #</th><td>{{ $grn->delivery_challan_no ?? '—' }}</td></tr>
                        <tr><th>Invoice #</th><td>{{ $grn->supplier_invoice_no ?? '—' }}</td></tr>
                        <tr><th>Received By</th><td>{{ $grn->receiver->name ?? '—' }}</td></tr>
                        @if ($grn->remarks)
                            <tr><th>Remarks</th><td>{{ $grn->remarks }}</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

        @if ($grn->items->contains(fn ($i) => $i->inspections->isNotEmpty()))
            <div class="scm-card">
                <div class="card-header bg-light"><strong>QC Summary</strong></div>
                <div class="table-responsive">
                    <table class="table scm-table mb-0">
                        <thead><tr><th>Item</th><th class="text-end">Inspected</th><th class="text-end">Accepted</th><th class="text-end">Rejected</th><th class="text-end">Quarantined</th></tr></thead>
                        <tbody>
                            @foreach ($grn->items as $item)
                                <tr>
                                    <td>{{ $item->item->sku }}</td>
                                    <td class="text-end">{{ number_format($item->inspections->sum('inspected_quantity'), 3) }}</td>
                                    <td class="text-end">{{ number_format($item->inspections->sum('accepted_quantity'), 3) }}</td>
                                    <td class="text-end">{{ number_format($item->inspections->sum('rejected_quantity'), 3) }}</td>
                                    <td class="text-end">{{ number_format($item->inspections->sum('quarantined_quantity'), 3) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
