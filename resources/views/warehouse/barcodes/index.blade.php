@extends('layouts.app')

@section('title', 'Barcode Links')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Barcode Links</li>
@endsection

@section('content')
<x-page-header title="Barcode Links" description="Associate barcodes with items, batches, locations and suppliers.">
    <x-slot:actions>
        <a href="{{ route('warehouse.barcodes.lookup') }}" class="btn btn-outline-secondary btn-sm">Barcode Lookup</a>
        <a href="{{ route('warehouse.labels.index') }}" class="btn btn-outline-primary btn-sm">Print Labels</a>
    </x-slot:actions>
</x-page-header>

<div class="row">
    <div class="col-lg-4">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Register Barcode</strong></div>
            <div class="card-body">
                @if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif
                <form method="POST" action="{{ route('warehouse.barcodes.store') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="barcode" class="form-label">Barcode Value <span class="text-danger">*</span></label>
                            <input type="text" name="barcode" id="barcode" class="form-control" value="{{ old('barcode') }}" required maxlength="120" placeholder="Scan or type barcode">
                        </div>
                        <div class="col-md-4">
                            <label for="bc-type" class="form-label">Type <span class="text-danger">*</span></label>
                            <select name="type" class="form-select" id="bc-type" required>
                                @foreach ($types as $v => $l)<option value="{{ $v }}" @selected(old('type') === $v)>{{ $l }}</option>@endforeach
                            </select>
                        </div>
                    </div>

                    <hr class="my-3">

                    <div class="row g-3" id="bc-entity-fields">
                        <div class="col-md-6" data-types="item internal">
                            <label class="form-label">Item</label>
                            <select name="item_id" class="form-select" id="bc-item"><option value="">—</option></select>
                        </div>
                        <div class="col-md-6" data-types="batch">
                            <label class="form-label">Batch</label>
                            <select name="inventory_batch_id" class="form-select" id="bc-batch"><option value="">—</option></select>
                        </div>
                        <div class="col-md-6" data-types="location">
                            <label class="form-label">Warehouse</label>
                            <select name="warehouse_id" class="form-select" id="bc-warehouse"><option value="">—</option></select>
                        </div>
                        <div class="col-md-6" data-types="location">
                            <label class="form-label">Bin</label>
                            <select name="warehouse_bin_id" class="form-select" id="bc-bin"><option value="">—</option></select>
                        </div>
                        <div class="col-md-6" data-types="supplier">
                            <label class="form-label">Supplier</label>
                            <select name="supplier_id" class="form-select" id="bc-supplier"><option value="">—</option></select>
                        </div>
                    </div>
                    <p class="text-muted small mt-2 mb-0 d-none" id="bc-type-hint"></p>

                    <div class="mt-3">
                        <button class="btn btn-primary w-100">Register</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="scm-card">
            <div class="p-3 border-bottom">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-4"><input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search barcode value..."></div>
                    <div class="col-md-3">
                        <select name="type" class="form-select form-select-sm">
                            <option value="">All types</option>
                            @foreach ($types as $v => $l)<option value="{{ $v }}" @selected($type === $v)>{{ $l }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All statuses</option>
                            <option value="active" @selected($status === 'active')>Active</option>
                            <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                        </select>
                    </div>
                    <div class="col-auto d-flex gap-2">
                        <button class="btn btn-sm btn-outline-primary">Filter</button>
                        <a href="{{ route('warehouse.barcodes.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Barcode</th><th>Type</th><th>Item</th><th>Batch</th><th>Warehouse</th><th>Bin</th><th>Supplier</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @forelse ($barcodes as $bc)
                            <tr>
                                <td class="fw-semibold font-monospace">{{ $bc->barcode }}</td>
                                <td><span class="scm-badge scm-badge-neutral">{{ $bc->type->label() }}</span></td>
                                <td>{{ $bc->item ? $bc->item->sku.' — '.$bc->item->name : '—' }}</td>
                                <td>{{ $bc->batch->batch_number ?? '—' }}</td>
                                <td>{{ $bc->warehouse->name ?? '—' }}</td>
                                <td>{{ $bc->bin?->fullCode() ?? '—' }}</td>
                                <td>{{ $bc->supplier->name ?? '—' }}</td>
                                <td><x-status-badge :active="$bc->is_active" /></td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('warehouse.barcodes.update', $bc) }}" class="d-inline">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="is_active" value="{{ $bc->is_active ? 0 : 1 }}">
                                        <button class="btn btn-outline-secondary btn-sm">{{ $bc->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('warehouse.barcodes.destroy', $bc) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Remove this barcode?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-outline-danger btn-sm">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9"><x-empty-state icon="bi-upc" title="No barcodes" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($barcodes->hasPages())<div class="p-3">{{ $barcodes->links() }}</div>@endif
        </div>
    </div>
</div>

<script>
(function () {
    const typeSel = document.getElementById('bc-type');
    const hints = {
        item: 'Link this barcode to a specific item.',
        supplier: 'Supplier barcodes are unique per supplier, not globally.',
        internal: 'Internal barcodes may optionally be linked to an item.',
        batch: 'Link this barcode to a specific inventory batch.',
        location: 'Link this barcode to a warehouse bin (optionally its warehouse).'
    };
    const hint = document.getElementById('bc-type-hint');
    function toggle() {
        const t = typeSel.value;
        let visible = 0;
        document.querySelectorAll('#bc-entity-fields [data-types]').forEach(el => {
            const show = el.dataset.types.split(' ').includes(t);
            el.style.display = show ? '' : 'none';
            el.querySelectorAll('select').forEach(s => { s.disabled = !show; });
            if (show) visible++;
        });
        hint.textContent = hints[t] || '';
        hint.classList.toggle('d-none', !hints[t]);
    }
    typeSel.addEventListener('change', toggle);
    toggle();

    let data = null;
    function load() {
        return fetch('{{ route('warehouse.barcodes.api.form-data') }}', {headers: {'Accept': 'application/json'}}).then(r => r.json()).then(d => { data = d; });
    }
    function fill(sel, rows, labelFn) {
        sel.innerHTML = '<option value="">—</option>';
        rows.forEach(r => { const o = document.createElement('option'); o.value = r.id; o.textContent = labelFn(r); sel.appendChild(o); });
    }
    load().then(function () {
        fill(document.getElementById('bc-item'), data.items, r => r.sku + ' — ' + r.name);
        fill(document.getElementById('bc-batch'), data.batches, r => r.batch_number + ' (item #' + r.item_id + ')');
        fill(document.getElementById('bc-warehouse'), data.warehouses, r => r.name);
        fill(document.getElementById('bc-bin'), data.bins, r => r.label);
        fill(document.getElementById('bc-supplier'), data.suppliers, r => r.name);
    });
})();
</script>
@endsection
