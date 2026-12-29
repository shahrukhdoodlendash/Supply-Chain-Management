@extends('layouts.app')

@section('title', $template->exists ? 'Edit Demand Template' : 'New Demand Template')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('demand-templates.index') }}" class="text-muted text-decoration-none">Demand Templates</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $template->exists ? 'Edit' : 'New' }}</li>
@endsection

@section('content')
@php
    $isEdit = $template->exists;
    $existingLines = $isEdit
        ? $template->items->map(fn ($l) => [
            'item_id' => $l->item_id,
            'unit_id' => $l->unit_id,
            'quantity' => (float) $l->quantity,
            'required_date' => $l->required_date?->toDateString(),
            'sort_order' => $l->sort_order,
        ])->values()->all()
        : [];
@endphp

<x-page-header :title="$isEdit ? 'Edit Demand Template' : 'New Demand Template'" description="Define a reusable set of items and quantities that branches can apply to their demands.">
    <x-slot:actions>
        <a href="{{ route('demand-templates.index') }}" class="btn btn-outline-secondary btn-sm">Back to list</a>
    </x-slot:actions>
</x-page-header>

<form method="POST" action="{{ $isEdit ? route('demand-templates.update', $template) : route('demand-templates.store') }}">
    @csrf
    @if ($isEdit) @method('PUT') @endif

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom"><h2 class="h6 mb-0">Template details</h2></div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-md-6">
                    <x-form-input name="name" label="Template name" :value="$template->name" required maxlength="150" />
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="tplActive" @checked(old('is_active', $template->is_active))>
                        <label class="form-check-label" for="tplActive">Active (selectable for new demands)</label>
                    </div>
                </div>
                <div class="col-12">
                    <x-form-input name="description" label="Description" :value="$template->description" maxlength="1000" />
                </div>
            </div>
        </div>
    </div>

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom d-flex align-items-center">
            <h2 class="h6 mb-0 me-auto">Template items</h2>
            <button type="button" class="btn btn-sm btn-outline-primary" id="tplAddLine"><i class="bi bi-plus-lg me-1"></i> Add Item</button>
        </div>
        <div class="table-responsive">
            <table class="table scm-table mb-0">
                <thead>
                    <tr>
                        <th style="width:32%">Item</th>
                        <th style="width:18%">Unit</th>
                        <th style="width:14%">Default qty</th>
                        <th style="width:16%">Required by</th>
                        <th style="width:10%">Order</th>
                        <th style="width:60px"></th>
                    </tr>
                </thead>
                <tbody id="tplLines"></tbody>
            </table>
        </div>
        <div class="p-3 border-top text-muted small" id="tplEmptyHint">No items yet — click "Add Item" to define template lines.</div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ route('demand-templates.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Save Changes' : 'Create Template' }}</button>
    </div>
</form>

<template id="tpl-item-options">
    @foreach ($items as $item)
        <option value="{{ $item->id }}" data-unit="{{ $item->unit_id }}">{{ $item->sku }} — {{ $item->name }}</option>
    @endforeach
</template>
<template id="tpl-unit-options">
    @foreach ($units as $unit)
        <option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->abbreviation }})</option>
    @endforeach
</template>
@endsection

@push('scripts')
<script>
(function () {
    const tbody = document.getElementById('tplLines');
    const hint = document.getElementById('tplEmptyHint');
    const itemOpts = document.getElementById('tpl-item-options').innerHTML;
    const unitOpts = document.getElementById('tpl-unit-options').innerHTML;
    let idx = 0;

    function syncHint() {
        hint.style.display = tbody.children.length ? 'none' : '';
    }

    function addLine(data) {
        const i = idx++;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <select name="items[${i}][item_id]" class="form-select form-select-sm tpl-item" required>
                    <option value="">Select item</option>${itemOpts}
                </select>
            </td>
            <td>
                <select name="items[${i}][unit_id]" class="form-select form-select-sm tpl-unit" required>${unitOpts}</select>
            </td>
            <td><input type="number" name="items[${i}][quantity]" class="form-control form-control-sm" step="0.0001" min="0.0001" value="${data?.quantity ?? ''}" required></td>
            <td><input type="date" name="items[${i}][required_date]" class="form-control form-control-sm" value="${data?.required_date ?? ''}"></td>
            <td><input type="number" name="items[${i}][sort_order]" class="form-control form-control-sm" min="0" value="${data?.sort_order ?? i}" title="Display order"></td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-light border text-danger tpl-remove" title="Remove"><i class="bi bi-x-lg"></i></button></td>`;
        tbody.appendChild(tr);

        const itemSel = tr.querySelector('.tpl-item');
        const unitSel = tr.querySelector('.tpl-unit');
        if (data?.item_id) { itemSel.value = data.item_id; }
        if (data?.unit_id) { unitSel.value = data.unit_id; }
        itemSel.addEventListener('change', () => {
            const opt = itemSel.selectedOptions[0];
            const stockUnit = opt ? opt.getAttribute('data-unit') : '';
            if (stockUnit && [...unitSel.options].some((o) => o.value === stockUnit)) {
                unitSel.value = stockUnit;
            }
        });
        tr.querySelector('.tpl-remove').addEventListener('click', () => { tr.remove(); syncHint(); });
        syncHint();
    }

    document.getElementById('tplAddLine').addEventListener('click', () => addLine(null));

    const existing = @json($existingLines);
    if (existing.length) {
        existing.forEach((l) => addLine(l));
    } else {
        addLine(null);
    }
})();
</script>
@endpush
