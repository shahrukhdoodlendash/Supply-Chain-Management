@extends('layouts.app')

@section('title', 'PO '.$order->po_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.purchase-orders.index') }}" class="text-decoration-none text-muted">Purchase Orders</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $order->po_number }}</li>
@endsection

@section('content')
<x-page-header :title="$order->po_number" :description="'Purchase order · '.$order->status->label()">
    <x-slot:actions>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button>
        @if ($order->isDraft())
            @can('purchase_orders.edit')
                <a href="{{ route('procurement.purchase-orders.edit', $order) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil me-1"></i> Edit Draft</a>
            @endcan
            @can('purchase_orders.submit')
                <form method="POST" action="{{ route('procurement.purchase-orders.submit', $order) }}" class="d-inline"
                    data-confirm-action="{{ route('procurement.purchase-orders.submit', $order) }}"
                    data-confirm-method="POST"
                    data-confirm-title="Submit for Review"
                    data-confirm-message="Submit {{ $order->po_number }} for review? It will no longer be editable as a draft."
                    data-confirm-button="Submit" data-confirm-class="btn-primary">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i> Submit for Review</button>
                </form>
            @endcan
        @endif
        @can('purchase_orders.duplicate')
            <form method="POST" action="{{ route('procurement.purchase-orders.duplicate', $order) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-files me-1"></i> Duplicate</button>
            </form>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card p-4" id="po-preview">
    <div class="row mb-4">
        <div class="col-md-6">
            <h5 class="fw-bold mb-1">{{ $siteSettings['organization_name'] ?? 'Enterprise SCM' }}</h5>
            <div class="text-muted small">{{ $siteSettings['organization_address'] ?? '' }}</div>
        </div>
        <div class="col-md-6 text-md-end">
            <h4 class="fw-bold mb-1">PURCHASE ORDER</h4>
            <div class="fw-semibold">{{ $order->po_number }}</div>
            <span class="scm-badge scm-badge-{{ $order->status->value === 'draft' ? 'neutral' : 'primary' }}">{{ $order->status->label() }}</span>
            @if ($order->isDraft())
                <div class="text-muted" style="font-size:0.75rem;">Draft — not sent to supplier, does not affect inventory.</div>
            @endif
        </div>
    </div>

    <div class="row mb-4 small">
        <div class="col-md-6">
            <div class="text-muted text-uppercase" style="font-size:0.7rem;">Supplier</div>
            <div class="fw-semibold">{{ $order->supplier->name }}</div>
            <div>{{ $order->supplier->address }}</div>
            <div>{{ $order->supplier->city?->name }}{{ $order->supplier->country ? ', '.$order->supplier->country : '' }}</div>
            <div class="text-muted">{{ $order->supplier->email }} · {{ $order->supplier->phone }}</div>
        </div>
        <div class="col-md-6">
            <div class="text-muted text-uppercase" style="font-size:0.7rem;">Order Details</div>
            <table class="table table-sm table-borderless mb-0">
                <tr><td class="text-muted" style="width:40%;">Order Date</td><td>{{ $order->order_date?->format('d M Y') }}</td></tr>
                <tr><td class="text-muted">Expected Delivery</td><td>{{ $order->expected_delivery_date?->format('d M Y') ?? '—' }}</td></tr>
                <tr><td class="text-muted">Warehouse</td><td>{{ $order->warehouse->name }}</td></tr>
                <tr><td class="text-muted">Team</td><td>{{ $order->procurementTeam->name ?? '—' }}</td></tr>
                <tr><td class="text-muted">Currency</td><td>{{ $order->currency?->code ?? '—' }}</td></tr>
                <tr><td class="text-muted">Payment Terms</td><td>{{ $order->payment_terms ?? '—' }}</td></tr>
                @if ($order->reference_number)<tr><td class="text-muted">Reference</td><td>{{ $order->reference_number }}</td></tr>@endif
                @if ($order->delivery_address)<tr><td class="text-muted">Deliver To</td><td>{{ $order->delivery_address }}</td></tr>@endif
            </table>
        </div>
    </div>

    <div class="table-responsive mb-4">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>Description</th>
                    <th>Unit</th>
                    <th class="text-end">Qty</th>
                    <th class="text-end">Unit Price</th>
                    <th class="text-end">Disc %</th>
                    <th class="text-end">Tax %</th>
                    <th class="text-end">Line Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $index => $line)
                    <tr>
                        <td class="text-muted">{{ $index + 1 }}</td>
                        <td>
                            <div class="fw-semibold">{{ $line->item->name }}</div>
                            <div class="text-muted" style="font-size:0.72rem;">{{ $line->item->sku }}</div>
                        </td>
                        <td class="small">{{ $line->description ?? '—' }}</td>
                        <td class="small">{{ $line->unit?->abbreviation ?? $line->item?->unit?->abbreviation }}</td>
                        <td class="text-end">{{ rtrim(rtrim((string) $line->quantity, '0'), '.') }}</td>
                        <td class="text-end">{{ number_format((float) $line->unit_price, 4) }}</td>
                        <td class="text-end">{{ rtrim(rtrim((string) $line->discount_percent, '0'), '.') ?: '0' }}</td>
                        <td class="text-end">{{ rtrim(rtrim((string) $line->tax_percent, '0'), '.') ?: '0' }}</td>
                        <td class="text-end fw-medium">{{ number_format((float) $line->line_total, 4) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="row">
        @if ($order->internal_notes || $order->supplier_notes)
            <div class="col-md-6">
                @if ($order->internal_notes)
                    <div class="small mb-2"><span class="text-muted">Internal Notes:</span> {{ $order->internal_notes }}</div>
                @endif
                @if ($order->supplier_notes)
                    <div class="small"><span class="text-muted">Supplier Notes:</span> {{ $order->supplier_notes }}</div>
                @endif
            </div>
        @endif
        <div class="col-md-6 ms-auto" style="max-width: 340px;">
            <table class="table table-sm">
                <tr><td class="text-muted">Subtotal</td><td class="text-end">{{ number_format((float) $order->subtotal, 4) }}</td></tr>
                <tr><td class="text-muted">Discount</td><td class="text-end">-{{ number_format((float) $order->discount_total, 4) }}</td></tr>
                <tr><td class="text-muted">Tax</td><td class="text-end">{{ number_format((float) $order->tax_total, 4) }}</td></tr>
                <tr><td class="text-muted">Shipping</td><td class="text-end">{{ number_format((float) $order->shipping_charges, 4) }}</td></tr>
                <tr><td class="text-muted">Other Charges</td><td class="text-end">{{ number_format((float) $order->other_charges, 4) }}</td></tr>
                <tr class="fw-bold"><td>Grand Total</td><td class="text-end">{{ number_format((float) $order->grand_total, 4) }} {{ $order->currency?->code ?? '' }}</td></tr>
            </table>
        </div>
    </div>

    <hr class="my-4">
    <div class="row small text-muted">
        <div class="col-md-4">Created by {{ $order->creator->name ?? '—' }} · {{ $order->created_at?->format('d M Y H:i') }}</div>
        <div class="col-md-4">Updated by {{ $order->updater->name ?? '—' }} · {{ $order->updated_at?->format('d M Y H:i') }}</div>
        <div class="col-md-4 text-md-end">
            @if ($order->submitted_at)
                Submitted by {{ $order->submitter->name ?? '—' }} · {{ $order->submitted_at->format('d M Y H:i') }}
            @endif
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    @@media print {
        .scm-sidebar, .scm-topbar, .breadcrumb, .page-header-actions, .btn { display: none !important; }
        .scm-card { border: none !important; box-shadow: none !important; }
    }
</style>
@endpush
