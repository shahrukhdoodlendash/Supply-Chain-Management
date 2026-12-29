@extends('layouts.app')

@section('title', 'Receive ' . $ti->ti_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('transfer-in.index') }}" class="text-muted text-decoration-none">Transfer In</a></li>
    <li class="breadcrumb-item"><a href="{{ route('transfer-in.show', $ti) }}" class="text-muted text-decoration-none">{{ $ti->ti_number }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">Receiving</li>
@endsection

@section('content')
<x-page-header title="Receiving — {{ $ti->ti_number }}" description="{{ $ti->warehouse->name ?? '' }}{{ $ti->transfer ? ' · Transfer ' . $ti->transfer->transfer_number : ' · Manual receipt' }}">
    <x-slot:actions>
        <span class="scm-badge scm-badge-neutral">{{ $ti->status->label() }}</span>
        <a href="{{ route('transfer-in.show', $ti) }}" class="btn btn-outline-secondary btn-sm">Details</a>
    </x-slot:actions>
</x-page-header>

<form method="POST" action="{{ route('transfer-in.update', $ti) }}" id="tiEditForm">
    @csrf
    @method('PUT')

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom"><h2 class="h6 mb-0">TI details</h2></div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-md-3"><label class="form-label">TI date</label><input type="date" name="ti_date" value="{{ $ti->ti_date?->toDateString() }}" class="form-control"></div>
                <div class="col-md-4"><label class="form-label">Invoice / docket ref</label><input type="text" name="invoice_number" value="{{ $ti->invoice_number }}" class="form-control" maxlength="80"></div>
                <div class="col-md-5"><label class="form-label">{{ $ti->isManual() ? 'Reason / notes' : 'Notes' }}</label><input type="text" name="notes" value="{{ $ti->notes }}" class="form-control" maxlength="2000" {{ $ti->isManual() ? 'required' : '' }}></div>
            </div>
        </div>
    </div>

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom d-flex flex-wrap align-items-center gap-3">
            <h2 class="h6 mb-0 me-auto">Receiving lines ({{ $ti->items->count() }})</h2>
            @if ($ti->isManual())
                <div style="min-width:280px">
                    <label class="form-label small mb-1">Scan barcode <span class="text-muted">(USB scanner — press Enter)</span></label>
                    <input type="text" id="tiBarcode" class="form-control form-control-sm" placeholder="Scan or type barcode…" autocomplete="off">
                </div>
                <div style="min-width:280px">
                    <label class="form-label small mb-1">Or search item</label>
                    <input type="text" id="tiItemSearch" class="form-control form-control-sm" placeholder="SKU / name / barcode…" autocomplete="off">
                </div>
            @endif
        </div>
        <div class="p-3" id="tiLines"></div>
        <div class="p-3 border-top text-muted small">
            Enter physical counts and the accepted / damaged / rejected / missing split. Discrepancy notes are required for missing, damaged or rejected quantities. Stock is posted only on verification.
        </div>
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

    <div class="d-flex justify-content-between">
        <a href="{{ route('transfer-in.show', $ti) }}" class="btn btn-outline-secondary">Back</a>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-outline-primary">Save draft</button>
            <button type="button" class="btn btn-success" id="submitTiBtn">Submit for verification</button>
        </div>
    </div>
</form>
@endsection

@php
    $existingLines = $ti->items->map(fn ($i) => [
        'warehouse_transfer_item_id' => $i->warehouse_transfer_item_id,
        'item_id' => $i->item_id,
        'received_item_id' => $i->received_item_id,
        'received_label' => $i->receivedItem ? $i->receivedItem->sku . ' — ' . $i->receivedItem->name : null,
        'unit_id' => $i->unit_id,
        'label' => ($i->item->sku ?? '?') . ' — ' . ($i->item->name ?? '?'),
        'meta' => collect([
            $i->expected_quantity !== null ? 'Expected ' . $i->expected_quantity : null,
            $i->warehouseTransferItem?->batch?->batch_number ? 'Batch ' . $i->warehouseTransferItem->batch->batch_number : null,
        ])->filter()->implode(' · '),
        'expected_quantity' => $i->expected_quantity,
        'physical_quantity' => $i->physical_quantity,
        'accepted_quantity' => $i->accepted_quantity,
        'damaged_quantity' => $i->damaged_quantity,
        'rejected_quantity' => $i->rejected_quantity,
        'missing_quantity' => $i->missing_quantity,
        'batch_number' => $i->batch_number,
        'manufactured_at' => $i->manufactured_at?->toDateString(),
        'expires_at' => $i->expires_at?->toDateString(),
        'bin_id' => $i->bin_id,
        'discrepancy_note' => $i->discrepancy_note,
    ])->values();
@endphp

@push('scripts')
<script src="{{ asset('js/ti-receive.js') }}"></script>
<script>
(function () {
    const endpoints = {
        itemSearch: @json(route('transfer-in.api.items')),
        bins: @json(url('/transfer-in/api/branches/{branch}/bins')),
        barcodeLookup: @json(route('warehouse.barcodes.api.lookup')),
    };

    const existingLines = @json($existingLines);

    const isManual = @json($ti->isManual());

    window.TiReceive.init({
        linesEl: '#tiLines',
        barcodeInput: isManual ? '#tiBarcode' : null,
        searchInput: isManual ? '#tiItemSearch' : null,
        itemSearchUrl: endpoints.itemSearch,
        binsUrl: endpoints.bins,
        barcodeLookupUrl: endpoints.barcodeLookup,
        units: @json($units),
        linkedMode: !isManual,
        canOverrideItem: @json(auth()->user()->can('transfer_in.verify_override')),
        branchId: {{ $ti->warehouse_id }},
        existingLines: existingLines,
        emptyMessage: 'No receiving lines.',
    });

    // Submit for verification = save draft (PUT) then POST submit.
    const submitBtn = document.getElementById('submitTiBtn');
    const editForm = document.getElementById('tiEditForm');
    submitBtn.addEventListener('click', async () => {
        if (!window.confirm('Save receiving details and submit this TI for verification? Lines become read-only.')) {
            return;
        }
        submitBtn.disabled = true;
        submitBtn.textContent = 'Submitting…';
        try {
            const saveRes = await fetch(editForm.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: new FormData(editForm),
            });
            if (!saveRes.ok) {
                const err = await saveRes.json().catch(() => ({}));
                const first = err.errors ? Object.values(err.errors)[0][0] : (err.message || 'Unable to save draft.');
                window.scmToast ? window.scmToast(first, 'error') : alert(first);
                return;
            }
            const submitRes = await fetch(@json(route('transfer-in.submit', $ti)), {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
            });
            if (!submitRes.ok) {
                const err = await submitRes.json().catch(() => ({}));
                window.scmToast ? window.scmToast(err.message || 'Unable to submit.', 'error') : alert(err.message || 'Unable to submit.');
                return;
            }
            window.location.href = @json(route('transfer-in.verify-form', $ti));
        } catch (e) {
            window.scmToast ? window.scmToast('A network error occurred.', 'error') : alert('A network error occurred.');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Submit for verification';
        }
    });
})();
</script>
@endpush
