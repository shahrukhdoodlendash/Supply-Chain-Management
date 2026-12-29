@extends('layouts.app')

@section('title', $allocation ?? null ? 'Edit Allocation' : 'New Allocation')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('allocations.index') }}" class="text-muted text-decoration-none">Allocation Approvals</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $allocation ?? null ? $allocation->allocation_number : 'New' }}</li>
@endsection

@section('content')
@php $isEdit = ($allocation ?? null) !== null; @endphp

<x-page-header :title="$isEdit ? 'Edit '.$allocation->allocation_number : 'New Allocation'" :description="$isEdit ? 'Adjust the draft quantity — the stock-row breakdown is rebuilt automatically.' : 'Assign submitted demand lines to source warehouses. Drafts reserve nothing until approval.'">
    <x-slot:actions>
        <a href="{{ route('allocations.index') }}" class="btn btn-outline-secondary btn-sm">Back to list</a>
    </x-slot:actions>
</x-page-header>

@if ($isEdit)
{{-- ===================== EDIT MODE ===================== --}}
<form method="POST" action="{{ route('allocations.update', $allocation) }}">
    @csrf
    @method('PUT')

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom"><h2 class="h6 mb-0">Allocation details</h2></div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Demand</label>
                    <div class="form-control-plaintext fw-semibold">{{ $allocation->demand?->demand_number }}</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Demand line</label>
                    <div class="form-control-plaintext">{{ $allocation->demandItem?->item?->sku }} — {{ $allocation->demandItem?->item?->name }}</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Source warehouse</label>
                    <div class="form-control-plaintext">{{ $allocation->sourceWarehouse?->name }}</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Requested</label>
                    <div class="form-control-plaintext">{{ rtrim(rtrim(number_format((float) $allocation->demandItem?->requested_quantity, 4, '.', ''), '0'), '.') }} {{ $allocation->demandItem?->unit?->abbreviation }}</div>
                </div>
                <div class="col-md-4">
                    <label for="allocated_quantity" class="form-label">Allocated qty <span class="text-danger">*</span></label>
                    <input type="number" name="allocated_quantity" id="allocated_quantity" class="form-control" step="0.0001" min="0.0001"
                           value="{{ old('allocated_quantity', (float) $allocation->allocated_quantity) }}" required>
                    <div class="form-text">In {{ $allocation->unit?->abbreviation }}. Re-splits across eligible stock rows on save.</div>
                    @error('allocated_quantity')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <x-form-input name="notes" label="Notes" :value="$allocation->notes" maxlength="500" placeholder="Optional" />
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ route('allocations.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">Save Draft</button>
    </div>
</form>

@else
{{-- ===================== CREATE MODE ===================== --}}
<form method="POST" action="{{ route('allocations.store') }}">
    @csrf
    <input type="hidden" name="branch_demand_id" id="branch_demand_id" value="{{ old('branch_demand_id', $demand?->id) }}">

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom"><h2 class="h6 mb-0">Demand</h2></div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="demandSelect" class="form-label">Submitted demand <span class="text-danger">*</span></label>
                    <select id="demandSelect" class="form-select" required>
                        <option value="">Select a submitted demand…</option>
                        @foreach ($demands as $d)
                            <option value="{{ $d->id }}" @selected((string) old('branch_demand_id', $demand?->id) === (string) $d->id)>
                                {{ $d->demand_number }} — {{ $d->warehouse?->name }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Only submitted demands can be allocated. Drafts must be submitted first.</div>
                    @error('branch_demand_id')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="scm-card mb-3" id="allocCard" style="display:none">
        <div class="p-3 border-bottom d-flex align-items-center">
            <h2 class="h6 mb-0 me-auto">Allocation lines</h2>
            <span class="text-muted small" id="demandMeta"></span>
        </div>
        <div id="allocLines"></div>
        <div class="p-3 border-top text-muted small" id="allocEmptyHint">Select a demand above to load its lines.</div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ route('allocations.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary" id="allocSubmit" disabled>Save Draft Allocations</button>
    </div>
    <div class="text-end mt-2">
        <small class="text-muted">Drafts can be edited and submitted for approval. No stock is reserved until approval (later stage).</small>
    </div>
</form>

<template id="wh-options">
    @foreach ($sourceWarehouses as $w)
        <option value="{{ $w->id }}">{{ $w->name }} ({{ $w->code }})</option>
    @endforeach
</template>
@endsection

@push('scripts')
<script>
(function () {
    const demandSelect = document.getElementById('demandSelect');
    const demandIdInput = document.getElementById('branch_demand_id');
    const allocCard = document.getElementById('allocCard');
    const allocLines = document.getElementById('allocLines');
    const allocEmptyHint = document.getElementById('allocEmptyHint');
    const allocSubmit = document.getElementById('allocSubmit');
    const demandMeta = document.getElementById('demandMeta');
    const whOpts = document.getElementById('wh-options').innerHTML;
    const linesUrlBase = @json(url('/allocations/api/demands'));
    const availUrl = @json(route('allocations.api.availability'));
    let rowIdx = 0;

    const fmt = (n) => {
        const v = Number(n);
        return Number.isFinite(v) ? String(parseFloat(v.toFixed(4))) : '';
    };

    function syncSubmit() {
        allocSubmit.disabled = !allocLines.querySelector('input[name$="[allocated_quantity]"]');
    }

    function availabilityHint(row) {
        const wh = row.querySelector('.alloc-wh').value;
        const itemId = row.dataset.itemId;
        const hint = row.querySelector('.alloc-avail');
        if (!wh || !itemId) { hint.textContent = ''; return; }
        fetch(`${availUrl}?item_id=${itemId}&warehouse_id=${wh}`, { headers: { 'Accept': 'application/json' } })
            .then((r) => r.ok ? r.json() : null)
            .then((data) => {
                hint.textContent = data ? `${fmt(data.available)} available (base units)` : '';
                hint.classList.toggle('text-danger', data && Number(row.querySelector('.alloc-qty').value) > Number(data.available) + 0.0001);
            })
            .catch(() => { hint.textContent = ''; });
    }

    function addSourceRow(lineBlock, data) {
        const i = rowIdx++;
        const wrap = document.createElement('div');
        wrap.className = 'border-top px-3 py-2 alloc-source-row';
        wrap.dataset.itemId = lineBlock.dataset.itemId;
        wrap.innerHTML = `
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small mb-1">Source warehouse</label>
                    <select name="allocations[${i}][source_warehouse_id]" class="form-select form-select-sm alloc-wh" required>
                        <option value="">Select warehouse…</option>${whOpts}
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Allocated qty</label>
                    <input type="number" name="allocations[${i}][allocated_quantity]" class="form-control form-control-sm alloc-qty"
                           step="0.0001" min="0.0001" value="${data?.allocated_quantity ?? ''}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Notes</label>
                    <input type="text" name="allocations[${i}][notes]" class="form-control form-control-sm" maxlength="500" value="${(data?.notes ?? '').replace(/"/g, '&quot;')}" placeholder="Optional">
                </div>
                <div class="col-md-1 text-end">
                    <button type="button" class="btn btn-sm btn-light border text-danger alloc-remove" title="Remove"><i class="bi bi-x-lg"></i></button>
                </div>
            </div>
            <input type="hidden" name="allocations[${i}][branch_demand_item_id]" value="${lineBlock.dataset.lineId}">
            <div class="small mt-1"><span class="alloc-avail text-muted"></span></div>`;
        lineBlock.appendChild(wrap);

        wrap.querySelector('.alloc-wh').addEventListener('change', () => availabilityHint(wrap));
        wrap.querySelector('.alloc-qty').addEventListener('input', () => availabilityHint(wrap));
        wrap.querySelector('.alloc-remove').addEventListener('click', () => {
            const rows = lineBlock.querySelectorAll('.alloc-source-row');
            wrap.remove();
            if (!rows.length || lineBlock.querySelectorAll('.alloc-source-row').length === 0) {
                lineBlock.querySelector('.alloc-line-remove')?.remove();
            }
            syncSubmit();
        });
        syncSubmit();
    }

    function renderDemand(data) {
        allocLines.innerHTML = '';
        rowIdx = 0;
        demandMeta.textContent = `${data.demand_number} — ${data.lines.length} line(s)`;
        allocEmptyHint.style.display = 'none';

        data.lines.forEach((line) => {
            const block = document.createElement('div');
            block.className = 'border-bottom p-3 alloc-line-block';
            block.dataset.lineId = line.id;
            block.dataset.itemId = line.item_id;
            const remaining = Math.max(0, line.remaining_quantity);
            block.innerHTML = `
                <div class="d-flex align-items-center mb-2">
                    <div class="me-auto">
                        <span class="fw-semibold">${line.item}</span>
                        <span class="text-muted small ms-2">requested ${fmt(line.requested_quantity)} ${line.unit ?? ''} · unallocated ${fmt(remaining)} ${line.unit ?? ''}</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary alloc-add-source"><i class="bi bi-plus-lg me-1"></i> Add source</button>
                </div>`;
            allocLines.appendChild(block);
            block.querySelector('.alloc-add-source').addEventListener('click', () => addSourceRow(block, null));
            if (remaining <= 0) {
                const note = document.createElement('div');
                note.className = 'small text-muted';
                note.textContent = 'Fully allocated — no remaining quantity.';
                block.appendChild(note);
            }
        });
        syncSubmit();
    }

    async function loadDemand(demandId) {
        if (!demandId) {
            allocCard.style.display = 'none';
            allocLines.innerHTML = '';
            syncSubmit();
            return;
        }
        const res = await fetch(`${linesUrlBase}/${demandId}/lines`, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) {
            if (window.scmToast) { window.scmToast('Could not load demand lines.', 'error'); }
            return;
        }
        allocCard.style.display = '';
        renderDemand(await res.json());
    }

    demandSelect.addEventListener('change', () => {
        demandIdInput.value = demandSelect.value;
        loadDemand(demandSelect.value);
    });

    if (demandSelect.value) {
        demandIdInput.value = demandSelect.value;
        loadDemand(demandSelect.value);
    }
})();
</script>
@endpush
