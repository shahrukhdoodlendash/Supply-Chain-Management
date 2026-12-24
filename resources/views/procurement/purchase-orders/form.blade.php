@extends('layouts.app')

@section('title', $order->exists ? 'Edit '.$order->po_number : 'New Purchase Order')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.purchase-orders.index') }}" class="text-decoration-none text-muted">Purchase Orders</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $order->exists ? 'Edit '.$order->po_number : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$order->exists ? 'Edit '.$order->po_number : 'New Purchase Order'" description="Draft purchase order. Totals are recalculated and verified on the server before saving." />

<form method="POST" action="{{ $order->exists ? route('procurement.purchase-orders.update', $order) : route('procurement.purchase-orders.store') }}" id="po-form">
    @csrf
    @if ($order->exists) @method('PUT') @endif

    <div class="scm-card p-3 p-md-4 mb-3">
        <h6 class="fw-semibold mb-3">General Information</h6>
        <div class="row">
            <div class="col-md-3">
                <x-form-input name="po_number_display" label="PO Number" :value="$order->exists ? $order->po_number : 'Auto-generated'" disabled />
            </div>
            <div class="col-md-3">
                <x-form-select name="supplier_id" label="Supplier" :options="$suppliers" :value="$order->supplier_id" required placeholder="Select supplier" />
            </div>
            <div class="col-md-3">
                <x-form-select name="warehouse_id" label="Warehouse" :options="$warehouses" :value="$order->warehouse_id" required placeholder="Select warehouse" />
            </div>
            <div class="col-md-3">
                <x-form-select name="procurement_team_id" label="Procurement Team" :options="$teams" :value="$order->procurement_team_id" placeholder="No team" />
            </div>
            <div class="col-md-3">
                <x-form-input name="order_date" label="Order Date" type="date" :value="$order->order_date?->format('Y-m-d') ?? now()->toDateString()" required />
            </div>
            <div class="col-md-3">
                <x-form-input name="expected_delivery_date" label="Expected Delivery Date" type="date" :value="$order->expected_delivery_date?->format('Y-m-d')" />
            </div>
            <div class="col-md-3">
                <x-form-select name="currency_id" label="Currency" :options="$currencies" :value="$order->currency_id" placeholder="Default" />
            </div>
            <div class="col-md-3">
                <x-form-input name="payment_terms" label="Payment Terms" :value="$order->payment_terms" placeholder="e.g. Net 30" />
            </div>
            <div class="col-md-6">
                <x-form-input name="delivery_address" label="Delivery Address" :value="$order->delivery_address" />
            </div>
            <div class="col-md-6">
                <x-form-input name="reference_number" label="Reference Number" :value="$order->reference_number" />
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="internal_notes" class="form-label">Internal Notes</label>
                    <textarea name="internal_notes" id="internal_notes" rows="2" class="form-control">{{ old('internal_notes', $order->internal_notes) }}</textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="supplier_notes" class="form-label">Supplier Notes</label>
                    <textarea name="supplier_notes" id="supplier_notes" rows="2" class="form-control">{{ old('supplier_notes', $order->supplier_notes) }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="scm-card p-3 p-md-4 mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-semibold mb-0">Item Details</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" id="add-line-btn"><i class="bi bi-plus-lg me-1"></i> Add Item</button>
        </div>

        <div class="table-responsive">
            <table class="table scm-table align-middle" id="po-lines-table">
                <thead>
                    <tr>
                        <th style="min-width:220px;">Item</th>
                        <th style="min-width:110px;">Unit</th>
                        <th style="width:110px;">Qty</th>
                        <th style="width:130px;">Unit Price</th>
                        <th style="width:90px;">Disc %</th>
                        <th style="width:90px;">Tax %</th>
                        <th class="text-end" style="width:120px;">Line Total</th>
                        <th style="width:45px;"></th>
                    </tr>
                </thead>
                <tbody id="po-lines-body">
                    @foreach ($lines as $index => $line)
                        <tr class="po-line">
                            <td>
                                <select name="items[{{ $index }}][item_id]" class="form-select form-select-sm po-item-select" required>
                                    <option value="">Select item</option>
                                    @foreach ($items as $item)
                                        <option value="{{ $item->id }}" data-unit="{{ $item->unit_id }}" @selected((string) ($line['item_id'] ?? '') === (string) $item->id)>{{ $item->sku }} — {{ $item->name }}</option>
                                    @endforeach
                                </select>
                                <input type="hidden" name="items[{{ $index }}][unit_id]" class="po-unit-id" value="{{ $line['unit_id'] ?? '' }}">
                                <input type="text" name="items[{{ $index }}][description]" class="form-control form-control-sm mt-1" placeholder="Line description (optional)" value="{{ $line['description'] ?? '' }}">
                            </td>
                            <td class="small po-unit-label">{{ $units[$line['unit_id'] ?? ''] ?? '—' }}</td>
                            <td><input type="number" name="items[{{ $index }}][quantity]" class="form-control form-control-sm po-qty" step="0.001" min="0.001" value="{{ $line['quantity'] ?? '' }}" required></td>
                            <td><input type="number" name="items[{{ $index }}][unit_price]" class="form-control form-control-sm po-price" step="0.0001" min="0" value="{{ $line['unit_price'] ?? '' }}"></td>
                            <td><input type="number" name="items[{{ $index }}][discount_percent]" class="form-control form-control-sm po-disc" step="0.01" min="0" max="100" value="{{ $line['discount_percent'] ?? 0 }}"></td>
                            <td><input type="number" name="items[{{ $index }}][tax_percent]" class="form-control form-control-sm po-tax" step="0.01" min="0" max="100" value="{{ $line['tax_percent'] ?? 0 }}"></td>
                            <td class="text-end small fw-semibold po-line-total">0.00</td>
                            <td><button type="button" class="btn btn-sm btn-light border text-danger remove-line-btn" title="Remove"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="text-muted small" id="empty-lines-hint">No items yet — click "Add Item" to begin.</div>
    </div>

    <div class="scm-card p-3 p-md-4 mb-3" style="max-width: 480px; margin-left: auto;">
        <h6 class="fw-semibold mb-3">Summary</h6>
        <div class="row small">
            <div class="col-7 text-muted">Subtotal</div>
            <div class="col-5 text-end fw-medium" id="sum-subtotal">0.00</div>
            <div class="col-7 text-muted">Discount</div>
            <div class="col-5 text-end" id="sum-discount">0.00</div>
            <div class="col-7 text-muted">Tax</div>
            <div class="col-5 text-end" id="sum-tax">0.00</div>
            <div class="col-7 text-muted">Shipping Charges</div>
            <div class="col-5">
                <input type="number" name="shipping_charges" id="shipping_charges" class="form-control form-control-sm text-end po-charge" step="0.01" min="0" value="{{ old('shipping_charges', $order->shipping_charges ?? 0) }}">
            </div>
            <div class="col-7 text-muted">Other Charges</div>
            <div class="col-5">
                <input type="number" name="other_charges" id="other_charges" class="form-control form-control-sm text-end po-charge" step="0.01" min="0" value="{{ old('other_charges', $order->other_charges ?? 0) }}">
            </div>
            <hr class="my-2">
            <div class="col-7 fw-semibold">Grand Total</div>
            <div class="col-5 text-end fw-bold" id="sum-grand">0.00</div>
        </div>
        <div class="text-muted" style="font-size:0.72rem;">Final totals are recalculated on the server; displayed values are indicative.</div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm px-3" name="action" value="draft">
            <i class="bi bi-check-lg me-1"></i> {{ $order->exists ? 'Save Draft' : 'Save as Draft' }}
        </button>
        <a href="{{ $order->exists ? route('procurement.purchase-orders.show', $order) : route('procurement.purchase-orders.drafts') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.getElementById('po-lines-body');
    const unitLabels = @json($units);
    let lineIndex = {{ count($lines) }};

    function money(n) { return (Math.round(n * 10000) / 10000).toFixed(2); }

    function recalcRow(row) {
        const qty = parseFloat(row.querySelector('.po-qty').value) || 0;
        const price = parseFloat(row.querySelector('.po-price').value) || 0;
        const disc = Math.min(100, Math.max(0, parseFloat(row.querySelector('.po-disc').value) || 0));
        const tax = Math.max(0, parseFloat(row.querySelector('.po-tax').value) || 0);
        const gross = qty * price;
        const discount = gross * disc / 100;
        const taxable = gross - discount;
        const taxAmt = taxable * tax / 100;
        row.querySelector('.po-line-total').textContent = money(taxable + taxAmt);
        return taxable + taxAmt;
    }

    function recalcAll() {
        let subtotal = 0, discount = 0, tax = 0;
        tbody.querySelectorAll('.po-line').forEach(function (row) {
            const qty = parseFloat(row.querySelector('.po-qty').value) || 0;
            const price = parseFloat(row.querySelector('.po-price').value) || 0;
            const disc = Math.min(100, Math.max(0, parseFloat(row.querySelector('.po-disc').value) || 0));
            const taxPct = Math.max(0, parseFloat(row.querySelector('.po-tax').value) || 0);
            const gross = qty * price;
            const d = gross * disc / 100;
            const t = (gross - d) * taxPct / 100;
            discount += d; tax += t;
            subtotal += recalcRow(row);
        });
        const shipping = parseFloat(document.getElementById('shipping_charges').value) || 0;
        const other = parseFloat(document.getElementById('other_charges').value) || 0;
        document.getElementById('sum-subtotal').textContent = money(subtotal);
        document.getElementById('sum-discount').textContent = money(discount);
        document.getElementById('sum-tax').textContent = money(tax);
        document.getElementById('sum-grand').textContent = money(subtotal + tax + shipping + other);
        document.getElementById('empty-lines-hint').style.display = tbody.querySelectorAll('.po-line').length ? 'none' : 'block';
    }

    function addLine() {
        const idx = lineIndex++;
        const tr = document.createElement('tr');
        tr.className = 'po-line';
        tr.innerHTML = `
            <td>
                <select name="items[${idx}][item_id]" class="form-select form-select-sm po-item-select" required>
                    <option value="">Select item</option>
                    ${document.getElementById('item-options-template').innerHTML}
                </select>
                <input type="hidden" name="items[${idx}][unit_id]" class="po-unit-id" value="">
                <input type="text" name="items[${idx}][description]" class="form-control form-control-sm mt-1" placeholder="Line description (optional)">
            </td>
            <td class="small po-unit-label">—</td>
            <td><input type="number" name="items[${idx}][quantity]" class="form-control form-control-sm po-qty" step="0.001" min="0.001" required></td>
            <td><input type="number" name="items[${idx}][unit_price]" class="form-control form-control-sm po-price" step="0.0001" min="0"></td>
            <td><input type="number" name="items[${idx}][discount_percent]" class="form-control form-control-sm po-disc" step="0.01" min="0" max="100" value="0"></td>
            <td><input type="number" name="items[${idx}][tax_percent]" class="form-control form-control-sm po-tax" step="0.01" min="0" max="100" value="0"></td>
            <td class="text-end small fw-semibold po-line-total">0.00</td>
            <td><button type="button" class="btn btn-sm btn-light border text-danger remove-line-btn" title="Remove"><i class="bi bi-x-lg"></i></button></td>`;
        tbody.appendChild(tr);
        bindRow(tr);
        recalcAll();
    }

    function bindRow(row) {
        row.querySelector('.po-item-select').addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            const unitId = opt ? opt.getAttribute('data-unit') : '';
            row.querySelector('.po-unit-id').value = unitId || '';
            row.querySelector('.po-unit-label').textContent = unitLabels[unitId] || '—';
        });
        row.querySelectorAll('input').forEach(function (input) {
            input.addEventListener('input', recalcAll);
        });
        row.querySelector('.remove-line-btn').addEventListener('click', function () {
            row.remove();
            recalcAll();
        });
    }

    tbody.querySelectorAll('.po-line').forEach(bindRow);
    document.getElementById('add-line-btn').addEventListener('click', addLine);
    document.querySelectorAll('.po-charge').forEach(function (input) { input.addEventListener('input', recalcAll); });
    document.getElementById('po-form').addEventListener('submit', function (e) {
        if (!tbody.querySelector('.po-line')) {
            e.preventDefault();
            const hint = document.getElementById('empty-lines-hint');
            hint.textContent = 'Add at least one item before saving.';
            hint.classList.add('text-danger');
        }
    });
    recalcAll();
});
</script>

<template id="item-options-template">
    @foreach ($items as $item)
        <option value="{{ $item->id }}" data-unit="{{ $item->unit_id }}">{{ $item->sku }} — {{ $item->name }}</option>
    @endforeach
</template>
@endpush
