@extends('layouts.app')

@section('title', 'Batch '.$batch->batch_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.batches.index') }}" class="text-decoration-none">Batches &amp; Expiry</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $batch->batch_number }}</li>
@endsection

@section('content')
<x-page-header :title="$batch->batch_number" :description="$batch->item->sku.' — '.$batch->item->name">
    <x-slot:actions>
        @if ($batch->expiryDatePassed())
            <span class="scm-badge scm-badge-danger">Expired</span>
        @elseif ($batch->expires_at && $batch->daysToExpiry() <= 30)
            <span class="scm-badge scm-badge-warning">Expires in {{ (int) $batch->daysToExpiry() }} days</span>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row">
    <div class="col-lg-4">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Batch Details</strong></div>
            <div class="card-body p-0">
                <table class="table scm-table mb-0">
                    <tbody>
                        <tr><th>Item</th><td>{{ $batch->item->sku }} — {{ $batch->item->name }}</td></tr>
                        <tr><th>Supplier</th><td>{{ $batch->supplier->name ?? '—' }}</td></tr>
                        <tr><th>Warehouse</th><td>{{ $batch->warehouse->name ?? '—' }}</td></tr>
                        <tr><th>GRN</th><td>{{ $batch->goodsReceiptItem?->goodsReceipt?->grn_number ?? '—' }}</td></tr>
                        <tr><th>PO</th><td>{{ $batch->goodsReceiptItem?->goodsReceipt?->purchaseOrder?->po_number ?? '—' }}</td></tr>
                        <tr><th>Manufactured</th><td>{{ $batch->manufactured_at?->format('d M Y') ?? '—' }}</td></tr>
                        <tr><th>Expiry</th><td>{{ $batch->expires_at?->format('d M Y') ?? '—' }}</td></tr>
                        <tr><th>Received Qty</th><td>{{ number_format((float) $batch->received_quantity, 3) }}</td></tr>
                        <tr><th>Status</th><td>{{ $batch->status }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Current Stock by Location</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Warehouse</th><th>Zone / Rack / Bin</th><th class="text-end">On-Hand</th><th class="text-end">Reserved</th><th class="text-end">Available</th><th class="text-end">QC Hold</th></tr></thead>
                    <tbody>
                        @forelse ($balances as $bal)
                            <tr>
                                <td>{{ $bal->warehouse->name ?? '—' }}</td>
                                <td>{{ $bal->bin?->fullCode() ?? 'Unlocated' }}</td>
                                <td class="text-end">{{ number_format((float) $bal->on_hand_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $bal->reserved_quantity, 3) }}</td>
                                <td class="text-end fw-semibold">{{ number_format($bal->availableQuantity(), 3) }}</td>
                                <td class="text-end text-warning">{{ number_format((float) $bal->qc_hold_quantity, 3) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-3">No stock on hand for this batch.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="scm-card">
            <div class="card-header bg-light"><strong>Movement History</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Date</th><th>Type</th><th>Warehouse</th><th>Location</th><th class="text-end">Quantity</th><th>By</th></tr></thead>
                    <tbody>
                        @forelse ($movements as $mv)
                            <tr>
                                <td>{{ $mv->stockMovement->movement_date?->format('d M Y') }}</td>
                                <td><span class="scm-badge scm-badge-primary">{{ $mv->stockMovement->type->label() }}</span></td>
                                <td>{{ $mv->stockMovement->warehouse->name ?? '—' }}</td>
                                <td>{{ $mv->bin?->fullCode() ?? '—' }}</td>
                                <td class="text-end">{{ number_format((float) $mv->quantity, 3) }}</td>
                                <td>{{ $mv->stockMovement->creator->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-3">No movements recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
