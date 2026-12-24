@extends('layouts.app')

@section('title', $grn->exists ? 'Edit GRN '.$grn->grn_number : 'New GRN')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.grn.index') }}" class="text-decoration-none">GRN / Receiving</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $grn->exists ? 'Edit' : 'New' }}</li>
@endsection

@section('content')
<x-page-header :title="$grn->exists ? 'Edit GRN '.$grn->grn_number : 'New Goods Received Note'" description="Receive quantities against a submitted purchase order." />

@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('warehouse.grn.create') }}" class="row g-2 align-items-end">
            <div class="col-md-8">
                <label class="form-label small text-muted mb-1">Select Purchase Order</label>
                <select name="purchase_order_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">— choose a submitted PO —</option>
                    @foreach ($eligiblePos as $po)
                        <option value="{{ $po->id }}" @selected($purchaseOrder?->id === $po->id)>
                            {{ $po->po_number }} — {{ $po->supplier->name ?? '' }} ({{ $po->warehouse->name ?? '' }})
                        </option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>
</div>

@if ($purchaseOrder)
<form method="POST" action="{{ $grn->exists ? route('warehouse.grn.update', $grn) : route('warehouse.grn.store') }}">
    @csrf
    @if ($grn->exists) @method('PUT') @endif
    <input type="hidden" name="purchase_order_id" value="{{ $purchaseOrder->id }}">

    <div class="row">
        <div class="col-lg-8">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Purchase Order</strong></div>
                <div class="table-responsive">
                    <table class="table scm-table mb-0">
                        <tbody>
                            <tr><th style="width: 220px;">PO Number</th><td>{{ $purchaseOrder->po_number }}</td></tr>
                            <tr><th>Supplier</th><td>{{ $purchaseOrder->supplier->name ?? '—' }}</td></tr>
                            <tr><th>Order Date</th><td>{{ $purchaseOrder->order_date?->format('d M Y') }}</td></tr>
                            <tr><th>Expected Delivery</th><td>{{ $purchaseOrder->expected_delivery_date?->format('d M Y') ?? '—' }}</td></tr>
                            <tr><th>Warehouse</th><td>{{ $purchaseOrder->warehouse->name ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="scm-card">
                <div class="card-header bg-light d-flex justify-content-between">
                    <strong>Received Items</strong>
                    <span class="text-muted small">Enter received, damaged and rejected quantities per line.</span>
                </div>
                <div class="table-responsive">
                    <table class="table scm-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Unit</th>
                                <th class="text-end">Ordered</th>
                                <th class="text-end">Prev. Received</th>
                                <th class="text-end">Outstanding</th>
                                <th class="text-end" style="width:110px;">Received</th>
                                <th class="text-end" style="width:110px;">Damaged</th>
                                <th class="text-end" style="width:110px;">Rejected</th>
                                <th style="width:130px;">Batch #</th>
                                <th style="width:140px;">Expiry</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($poItems as $row)
                                @php
                                    $poItem = $row['po_item'];
                                    $existing = $row['existing'] ?? null;
                                    $lineKey = $poItem->id;
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $poItem->item->sku }}</div>
                                        <div class="text-muted small">{{ $poItem->item->name }}</div>
                                    </td>
                                    <td>{{ $poItem->unit->abbreviation ?? '—' }}</td>
                                    <td class="text-end">{{ number_format((float) $poItem->quantity, 3) }}</td>
                                    <td class="text-end">{{ number_format($row['previously_received'], 3) }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($row['outstanding'], 3) }}</td>
                                    <td><input type="number" step="0.001" min="0" max="{{ $row['outstanding'] }}" name="items[{{ $lineKey }}][received_quantity]" class="form-control form-control-sm text-end" value="{{ old("items.$lineKey.received_quantity", $existing?->received_quantity) }}"></td>
                                    <td><input type="number" step="0.001" min="0" name="items[{{ $lineKey }}][damaged_quantity]" class="form-control form-control-sm text-end" value="{{ old("items.$lineKey.damaged_quantity", $existing?->damaged_quantity) }}"></td>
                                    <td><input type="number" step="0.001" min="0" name="items[{{ $lineKey }}][rejected_quantity]" class="form-control form-control-sm text-end" value="{{ old("items.$lineKey.rejected_quantity", $existing?->rejected_quantity) }}"></td>
                                    <td><input type="text" name="items[{{ $lineKey }}][batch_number]" class="form-control form-control-sm" value="{{ old("items.$lineKey.batch_number", $existing?->batch_number) }}"></td>
                                    <td><input type="date" name="items[{{ $lineKey }}][expires_at]" class="form-control form-control-sm" value="{{ old("items.$lineKey.expires_at", $existing?->expires_at?->toDateString()) }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Receiving Details</strong></div>
                <div class="card-body">
                    <x-form-input name="warehouse_id" label="Receiving Warehouse" type="hidden" :value="$purchaseOrder->warehouse_id" />
                    <x-form-input name="received_date" label="Received Date" type="date" :value="old('received_date', $grn->received_date?->toDateString() ?? now()->toDateString())" required />
                    <x-form-input name="delivery_challan_no" label="Delivery Challan #" :value="$grn->delivery_challan_no" />
                    <x-form-input name="supplier_invoice_no" label="Supplier Invoice #" :value="$grn->supplier_invoice_no" />
                    <div class="mb-3">
                        <label class="form-label">Internal Remarks</label>
                        <textarea name="remarks" rows="3" class="form-control">{{ old('remarks', $grn->remarks) }}</textarea>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $grn->exists ? 'Update Draft' : 'Save Draft GRN' }}</button>
                <a href="{{ route('warehouse.grn.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
            <p class="text-muted small mt-2 mb-0">After saving, open the GRN and confirm it to post quantities into QC hold.</p>
        </div>
    </div>
</form>
@else
    <div class="scm-card"><x-empty-state icon="bi-box-arrow-in-down" title="Select a purchase order" message="Choose a submitted purchase order above to start receiving." /></div>
@endif
@endsection
