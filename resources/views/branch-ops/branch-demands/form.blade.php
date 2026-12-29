@extends('layouts.app')

@section('title', $demand->exists ? 'Edit Branch Demand' : 'New Branch Demand')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('branch-demands.index') }}" class="text-muted text-decoration-none">Branch Demands</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $demand->exists ? $demand->demand_number : 'New' }}</li>
@endsection

@section('content')
@php
    $isEdit = $demand->exists;
    $existingLines = $isEdit
        ? $demand->items->map(fn ($l) => [
            'item_id' => $l->item_id,
            'unit_id' => $l->unit_id,
            'requested_quantity' => (float) $l->requested_quantity,
            'required_date' => $l->required_date?->toDateString(),
            'notes' => $l->notes,
        ])->values()->all()
        : [];
@endphp

<x-page-header :title="$isEdit ? 'Edit '.$demand->demand_number : 'New Branch Demand'" :description="$isEdit ? 'Update this draft demand. Submitted demands are read-only.' : 'Raise an inventory requirement for a branch — manually or from a template.'">
    <x-slot:actions>
        <a href="{{ route('branch-demands.index') }}" class="btn btn-outline-secondary btn-sm">Back to list</a>
    </x-slot:actions>
</x-page-header>

<form method="POST" action="{{ $isEdit ? route('branch-demands.update', $demand) : route('branch-demands.store') }}">
    @csrf
    @if ($isEdit) @method('PUT') @endif

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom"><h2 class="h6 mb-0">Demand details</h2></div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="warehouse_id" class="form-label">Branch <span class="text-danger">*</span></label>
                    <select name="warehouse_id" id="warehouse_id" class="form-select" required>
                        <option value="">Select branch…</option>
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}" @selected((string) old('warehouse_id', $demand->warehouse_id) === (string) $b->id)>{{ $b->name }} ({{ $b->code }})</option>
                        @endforeach
                    </select>
                    @error('warehouse_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label for="demand_template_id" class="form-label">Template <span class="text-muted">(optional — prefills lines)</span></label>
                    <select name="demand_template_id" id="demand_template_id" class="form-select">
                        <option value="">— Manual entry —</option>
                        @foreach ($templates as $tpl)
                            <option value="{{ $tpl->id }}" @selected((string) old('demand_template_id', $demand->demand_template_id) === (string) $tpl->id)>{{ $tpl->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Selecting a template replaces the current lines with its items — review before saving.</div>
                </div>
                <div class="col-md-4">
                    <x-form-input name="period" label="Period" :value="$demand->period" maxlength="50" placeholder="e.g. 2026-W02" />
                </div>
                <div class="col-12">
                    <x-form-input name="notes" label="Notes" :value="$demand->notes" maxlength="2000" placeholder="Optional context for the allocation team" />
                </div>
            </div>
        </div>
    </div>

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom d-flex align-items-center">
            <h2 class="h6 mb-0 me-auto">Demand lines</h2>
            <button type="button" class="btn btn-sm btn-outline-primary" id="demandAddLine"><i class="bi bi-plus-lg me-1"></i> Add Line</button>
        </div>
        <div class="table-responsive">
            <table class="table scm-table mb-0">
                <thead>
                    <tr>
                        <th style="width:34%">Item</th>
                        <th style="width:16%">Unit</th>
                        <th style="width:12%">Requested qty</th>
                        <th style="width:16%">Required by</th>
                        <th>Notes</th>
                        <th style="width:60px"></th>
                    </tr>
                </thead>
                <tbody id="demandLines"></tbody>
            </table>
        </div>
        <div class="p-3 border-top text-muted small" id="demandEmptyHint">No lines yet — add items manually or pick a template above.</div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ route('branch-demands.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Save Draft' : 'Save Draft' }}</button>
    </div>
    <div class="text-end mt-2">
        <small class="text-muted">After saving, open the demand and use <strong>Submit</strong> to send it for allocation review.</small>
    </div>
</form>

<template id="demand-item-options">
    @foreach ($items as $item)
        <option value="{{ $item->id }}" data-unit="{{ $item->unit_id }}">{{ $item->sku }} — {{ $item->name }}</option>
    @endforeach
</template>
<template id="demand-unit-options">
    @foreach ($units as $unit)
        <option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->abbreviation }})</option>
    @endforeach
</template>
@endsection

@push('scripts')
<script>
(function () {
    const tbody = document.getElementById('demandLines');
    const hint = document.getElementById('demandEmptyHint');
    const itemOpts = document.getElementById('demand-item-options').innerHTML;
    const unitOpts = document.getElementById('demand-unit-options').innerHTML;
    const templateSelect = document.getElementById('demand_template_id');
    const templateLinesUrl = @json(url('/branch-demands/api/templates'));
    let idx = 0;

    function syncHint() {
        hint.style.display = tbody.children.length ? 'none' : '';
    }

    function addLine(data) {
        const i = idx++;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <select name="lines[${i}][item_id]" class="form-select form-select-sm demand-item" required>
                    <option value="">Select item</option>${itemOpts}
                </select>
                @error("lines.{$i}.item_id")<div class="text-danger small">{{ $message }}</div>@enderror
            </td>
            <td>
                <select name="lines[${i}][unit_id]" class="form-select form-select-sm demand-unit" required>${unitOpts}</select>
            </td>
            <td><input type="number" name="lines[${i}][requested_quantity]" class="form-control form-control-sm" step="0.0001" min="0.0001" value="${data?.requested_quantity ?? ''}" required></td>
            <td><input type="date" name="lines[${i}][required_date]" class="form-control form-control-sm" value="${data?.required_date ?? ''}"></td>
            <td><input type="text" name="lines[${i}][notes]" class="form-control form-control-sm" maxlength="500" value="${(data?.notes ?? '').replace(/"/g, '&quot;')}" placeholder="Optional"></td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-light border text-danger demand-remove" title="Remove"><i class="bi bi-x-lg"></i></button></td>`;
        tbody.appendChild(tr);

        const itemSel = tr.querySelector('.demand-item');
        const unitSel = tr.querySelector('.demand-unit');
        if (data?.item_id) { itemSel.value = data.item_id; }
        if (data?.unit_id) { unitSel.value = data.unit_id; }
        itemSel.addEventListener('change', () => {
            const opt = itemSel.selectedOptions[0];
            const stockUnit = opt ? opt.getAttribute('data-unit') : '';
            if (stockUnit && [...unitSel.options].some((o) => o.value === stockUnit)) {
                unitSel.value = stockUnit;
            }
        });
        tr.querySelector('.demand-remove').addEventListener('click', () => { tr.remove(); syncHint(); });
        syncHint();
    }

    document.getElementById('demandAddLine').addEventListener('click', () => addLine(null));

    templateSelect.addEventListener('change', async () => {
        if (!templateSelect.value) { return; }
        const res = await fetch(`${templateLinesUrl}/${templateSelect.value}/lines`, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) {
            if (window.scmToast) { window.scmToast('Could not load template lines.', 'error'); }
            return;
        }
        const data = await res.json();
        if (!data.lines || !data.lines.length) {
            if (window.scmToast) { window.scmToast('This template has no items.', 'warning'); }
            return;
        }
        tbody.innerHTML = '';
        idx = 0;
        data.lines.forEach((l) => addLine({
            item_id: l.item_id,
            unit_id: l.unit_id,
            requested_quantity: l.requested_quantity,
            required_date: l.required_date,
            notes: l.notes,
        }));
        if (window.scmToast) { window.scmToast(`Loaded ${data.lines.length} line(s) from "${data.name}".`, 'success'); }
    });

    const existing = @json($existingLines);
    if (existing.length) {
        existing.forEach((l) => addLine(l));
    } else {
        addLine(null);
    }
})();
</script>
@endpush
