@extends('layouts.app')

@section('title', 'New Transfer In')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('transfer-in.index') }}" class="text-muted text-decoration-none">Transfer In</a></li>
    <li class="breadcrumb-item active" aria-current="page">New TI</li>
@endsection

@section('content')
<x-page-header title="New Transfer In" description="Receive stock into a branch — from a warehouse transfer or manually.">
    <x-slot:actions>
        <a href="{{ route('transfer-in.index') }}" class="btn btn-outline-secondary btn-sm">Back to list</a>
    </x-slot:actions>
</x-page-header>

<ul class="nav nav-tabs mb-3" id="tiCreateTabs">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabLinked" type="button">From Warehouse Transfer</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabManual" type="button">Manual Entry</button></li>
</ul>

<div class="tab-content">
    {{-- ============ Transfer-linked ============ --}}
    <div class="tab-pane fade show active" id="tabLinked">
        <form method="POST" action="{{ route('transfer-in.store') }}" id="linkedForm">
            @csrf
            <input type="hidden" name="warehouse_transfer_id" id="linkedTransferId" value="">

            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Select transfer</h2></div>
                <div class="p-3">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Destination branch <span class="text-danger">*</span></label>
                            <select id="linkedBranch" class="form-select">
                                <option value="">Select branch…</option>
                                @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Eligible transfer <span class="text-danger">*</span></label>
                            <select id="linkedTransfer" class="form-select" disabled>
                                <option value="">Select a branch first…</option>
                            </select>
                            <div class="form-text" id="linkedTransferHint"></div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Transfer details</label>
                            <div class="form-control-plaintext small" id="linkedTransferInfo" style="min-height:38px">—</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Items to receive</h2></div>
                <div class="table-responsive">
                    <table class="table scm-table mb-0" id="linkedLinesTable">
                        <thead><tr><th style="width:40px"><input type="checkbox" id="linkedCheckAll" class="form-check-input"></th><th>SKU</th><th>Item</th><th>Batch</th><th class="text-end">Expected (in transit)</th><th>Unit</th></tr></thead>
                        <tbody id="linkedLinesBody">
                            <tr><td colspan="6" class="text-muted small py-3">Select a branch and transfer to load receivable items.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top text-muted small" id="linkedLinesHint">Select the items arriving on this shipment. Partial receipts are supported — leave unchecked items for a later TI.</div>
            </div>

            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">TI details</h2></div>
                <div class="p-3">
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label">TI date</label><input type="date" name="ti_date" value="{{ now()->toDateString() }}" class="form-control"></div>
                        <div class="col-md-4"><label class="form-label">Invoice / docket ref <span class="text-muted">(optional)</span></label><input type="text" name="invoice_number" class="form-control" maxlength="80"></div>
                        <div class="col-md-5"><label class="form-label">Notes</label><input type="text" name="notes" class="form-control" maxlength="2000" placeholder="Optional for linked TIs"></div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('transfer-in.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary" id="linkedSubmit" disabled>Create draft TI</button>
            </div>
        </form>
    </div>

    {{-- ============ Manual ============ --}}
    <div class="tab-pane fade" id="tabManual">
        <form method="POST" action="{{ route('transfer-in.store') }}" id="manualForm">
            @csrf

            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Source &amp; reason</h2></div>
                <div class="p-3">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Destination branch <span class="text-danger">*</span></label>
                            <select name="warehouse_id" id="manualBranch" class="form-select" required>
                                <option value="">Select branch…</option>
                                @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Source warehouse / reference <span class="text-muted">(optional)</span></label>
                            <select name="source_warehouse_id" class="form-select">
                                <option value="">—</option>
                                @foreach ($sources as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">TI date</label><input type="date" name="ti_date" value="{{ now()->toDateString() }}" class="form-control"></div>
                        <div class="col-md-8"><label class="form-label">Reason / notes <span class="text-danger">*</span></label><input type="text" name="notes" class="form-control" maxlength="2000" required placeholder="Why is this stock being received manually?"></div>
                        <div class="col-md-4"><label class="form-label">Invoice / docket ref <span class="text-muted">(optional)</span></label><input type="text" name="invoice_number" class="form-control" maxlength="80"></div>
                    </div>
                </div>
            </div>

            <div class="scm-card mb-3">
                <div class="p-3 border-bottom d-flex flex-wrap align-items-center gap-3">
                    <h2 class="h6 mb-0 me-auto">Received items</h2>
                    <div style="min-width:280px">
                        <label class="form-label small mb-1">Scan barcode <span class="text-muted">(USB scanner — press Enter)</span></label>
                        <input type="text" id="manualBarcode" class="form-control form-control-sm" placeholder="Scan or type barcode…" autocomplete="off">
                    </div>
                    <div style="min-width:280px">
                        <label class="form-label small mb-1">Or search item</label>
                        <input type="text" id="manualItemSearch" class="form-control form-control-sm" placeholder="SKU / name / barcode…" autocomplete="off">
                    </div>
                </div>
                <div class="p-3" id="manualLines"><div class="text-muted small py-3">Scan a barcode or search for an item to add receiving lines.</div></div>
                <div class="p-3 border-top text-muted small">Enter physical counts and the accepted / damaged / rejected / missing split for each item. Actual stock posting happens on verification.</div>
            </div>

            {{-- Duplicate-scan choice modal --}}
            <div class="modal fade" id="tiDupModal" tabindex="-1">
                <div class="modal-dialog modal-sm">
                    <div class="modal-content">
                        <div class="modal-header"><h5 class="modal-title h6">Duplicate item</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body small" id="tiDupText"></div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="tiDupExisting">Use existing line</button>
                            <button type="button" class="btn btn-primary btn-sm" id="tiDupAdd">Add as new line</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('transfer-in.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary" id="manualSubmit">Create draft TI</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/ti-receive.js') }}"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const units = @json($units);
    const endpoints = {
        itemSearch: @json(route('transfer-in.api.items')),
        bins: @json(url('/transfer-in/api/branches/{branch}/bins')),
        barcodeLookup: @json(route('warehouse.barcodes.api.lookup')),
    };

    // ---------- Transfer-linked tab ----------
    const branchSel = document.getElementById('linkedBranch');
    const transferSel = document.getElementById('linkedTransfer');
    const transferInfo = document.getElementById('linkedTransferInfo');
    const linesBody = document.getElementById('linkedLinesBody');
    const checkAll = document.getElementById('linkedCheckAll');
    const submitBtn = document.getElementById('linkedSubmit');
    let linkedLines = [];

    branchSel.addEventListener('change', async () => {
        transferSel.innerHTML = '<option value="">Loading…</option>';
        transferSel.disabled = true;
        linesBody.innerHTML = '<tr><td colspan="6" class="text-muted small py-3">Loading…</td></tr>';
        transferInfo.textContent = '—';
        linkedLines = [];
        submitBtn.disabled = true;
        if (!branchSel.value) {
            transferSel.innerHTML = '<option value="">Select a branch first…</option>';
            linesBody.innerHTML = '<tr><td colspan="6" class="text-muted small py-3">Select a branch and transfer to load receivable items.</td></tr>';
            return;
        }
        const res = await fetch(`{{ url('/transfer-in/api/branches') }}/${branchSel.value}/transfers`, { headers: { 'Accept': 'application/json' } });
        const transfers = res.ok ? await res.json() : [];
        transferSel.innerHTML = transfers.length
            ? '<option value="">Select transfer…</option>' + transfers.map((t) => `<option value="${t.id}">${t.transfer_number} — ${t.source || '—'} (${t.remaining_items} items)</option>`).join('')
            : '<option value="">No eligible transfers</option>';
        transferSel.disabled = !transfers.length;
        if (!transfers.length) {
            linesBody.innerHTML = '<tr><td colspan="6" class="text-muted small py-3">No in-transit or partially received transfers with remaining quantities for this branch.</td></tr>';
        }
    });

    transferSel.addEventListener('change', async () => {
        document.getElementById('linkedTransferId').value = transferSel.value || '';
        linesBody.innerHTML = '<tr><td colspan="6" class="text-muted small py-3">Loading…</td></tr>';
        transferInfo.textContent = '—';
        linkedLines = [];
        submitBtn.disabled = true;
        if (!transferSel.value) {
            linesBody.innerHTML = '<tr><td colspan="6" class="text-muted small py-3">Select a branch and transfer to load receivable items.</td></tr>';
            return;
        }
        const res = await fetch(`{{ url('/transfer-in/api/transfers') }}/${transferSel.value}/lines`, { headers: { 'Accept': 'application/json' } });
        const data = res.ok ? await res.json() : null;
        if (!data) { linesBody.innerHTML = '<tr><td colspan="6" class="text-danger small py-3">Failed to load transfer lines.</td></tr>'; return; }
        linkedLines = data.lines;
        transferInfo.innerHTML = `<strong>${data.transfer_number}</strong><br>${data.source || '—'} → ${data.destination || '—'} · ${data.status}`;
        if (!linkedLines.length) {
            linesBody.innerHTML = '<tr><td colspan="6" class="text-muted small py-3">No remaining receivable quantities on this transfer.</td></tr>';
            return;
        }
        linesBody.innerHTML = linkedLines.map((l, i) => `
            <tr>
                <td><input type="checkbox" class="form-check-input linked-line-check" data-wti="${l.warehouse_transfer_item_id}" checked></td>
                <td class="fw-semibold">${l.sku}</td>
                <td>${l.name}${l.batch_number ? `<br><small class="text-muted">Batch ${l.batch_number}${l.expires_at ? ' · exp ' + l.expires_at : ''}</small>` : ''}</td>
                <td>${l.batch_number || '—'}</td>
                <td class="text-end">${parseFloat(l.remaining).toLocaleString(undefined, { maximumFractionDigits: 4 })}</td>
                <td>${l.unit || '—'}</td>
            </tr>`).join('');
        submitBtn.disabled = false;
    });

    linesBody.addEventListener('change', (e) => {
        if (e.target.id === 'linkedCheckAll' || e.target.classList.contains('linked-line-check')) {
            const checks = [...linesBody.querySelectorAll('.linked-line-check')];
            if (e.target.id === 'linkedCheckAll') {
                checks.forEach((c) => { c.checked = checkAll.checked; });
            } else {
                checkAll.checked = checks.every((c) => c.checked);
            }
            submitBtn.disabled = !checks.some((c) => c.checked);
        }
    });

    document.getElementById('linkedForm').addEventListener('submit', (e) => {
        const selected = [...linesBody.querySelectorAll('.linked-line-check:checked')].map((c) => c.dataset.wti);
        if (!selected.length) {
            e.preventDefault();
            if (window.scmToast) { window.scmToast('Select at least one item to receive.', 'error'); }
        }
    });

    // checked checkboxes are submitted via hidden inputs injected on submit
    document.getElementById('linkedForm').addEventListener('submit', () => {
        document.querySelectorAll('input[name="warehouse_transfer_item_ids[]"]').forEach((n) => n.remove());
        [...linesBody.querySelectorAll('.linked-line-check:checked')].forEach((c) => {
            const h = document.createElement('input');
            h.type = 'hidden'; h.name = 'warehouse_transfer_item_ids[]'; h.value = c.dataset.wti;
            document.getElementById('linkedForm').appendChild(h);
        });
    });

    // ---------- Manual tab ----------
    const manualBranch = document.getElementById('manualBranch');
    manualBranch.addEventListener('change', () => {
        if (window.tiReceiveSetBranch) { window.tiReceiveSetBranch(manualBranch.value || null); }
    });

    window.TiReceive.init({
        linesEl: '#manualLines',
        barcodeInput: '#manualBarcode',
        searchInput: '#manualItemSearch',
        itemSearchUrl: endpoints.itemSearch,
        binsUrl: endpoints.bins,
        barcodeLookupUrl: endpoints.barcodeLookup,
        units: units,
        linkedMode: false,
        canOverrideItem: @json(auth()->user()->can('transfer_in.verify_override')),
        branchId: null,
        emptyMessage: 'Scan a barcode or search for an item to add receiving lines.',
        existingLines: [],
    });
})();
</script>
@endpush
