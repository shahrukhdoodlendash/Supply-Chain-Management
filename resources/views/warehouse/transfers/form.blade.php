@extends('layouts.app')

@section('title', $transfer->exists ? 'Edit Transfer' : 'New Transfer')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.transfers.index') }}" class="text-decoration-none">Transfers</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $transfer->exists ? 'Edit' : 'New' }}</li>
@endsection

@section('content')
<x-page-header :title="$transfer->exists ? 'Edit '.$transfer->transfer_number : 'New Warehouse Transfer'" description="Stock leaves available at source on dispatch and becomes available at destination on receipt." />

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ $transfer->exists ? route('warehouse.transfers.update', $transfer) : route('warehouse.transfers.store') }}">
    @csrf
    @if ($transfer->exists) @method('PUT') @endif

    <div class="row">
        <div class="col-lg-8">
            <div class="scm-card mb-3">
                <div class="card-header bg-light d-flex justify-content-between">
                    <strong>Transfer Items</strong>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="add-line">+ Add Item</button>
                </div>
                <div class="table-responsive">
                    <table class="table scm-table">
                        <thead><tr><th style="width:32%">Item *</th><th>Unit</th><th>Batch ID</th><th>Source Bin ID</th><th class="text-end">Requested Qty *</th><th></th></tr></thead>
                        <tbody id="lines-body">
                            @php $oldLines = old('items', $transfer->items?->map(fn($i) => ['item_id'=>$i->item_id,'unit_id'=>$i->unit_id,'inventory_batch_id'=>$i->inventory_batch_id,'source_bin_id'=>$i->source_bin_id,'requested_quantity'=>$i->requested_quantity])->all() ?? [[]]); @endphp
                            @foreach ($oldLines as $i => $line)
                                <tr>
                                    <td>
                                        <select name="items[{{ $i }}][item_id]" class="form-select form-select-sm" required>
                                            <option value="">— select —</option>
                                            @foreach ($items as $id => $item)<option value="{{ $id }}" @selected(($line['item_id'] ?? '') == $id)>{{ $item->sku }} — {{ $item->name }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="items[{{ $i }}][unit_id]" class="form-select form-select-sm">
                                            <option value="">—</option>
                                            @foreach ($units as $id => $name)<option value="{{ $id }}" @selected(($line['unit_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td><input type="number" name="items[{{ $i }}][inventory_batch_id]" class="form-control form-control-sm" value="{{ $line['inventory_batch_id'] ?? '' }}" placeholder="opt"></td>
                                    <td><input type="number" name="items[{{ $i }}][source_bin_id]" class="form-control form-control-sm" value="{{ $line['source_bin_id'] ?? '' }}" placeholder="opt"></td>
                                    <td><input type="number" step="0.001" min="0.001" name="items[{{ $i }}][requested_quantity]" class="form-control form-control-sm text-end" value="{{ $line['requested_quantity'] ?? '' }}" required></td>
                                    <td><button type="button" class="btn btn-outline-danger btn-sm remove-line">×</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Transfer Details</strong></div>
                <div class="card-body">
                    <label class="form-label">Source Warehouse *</label>
                    <select name="source_warehouse_id" id="src-wh" class="form-select mb-3" required>
                        <option value="">— select —</option>
                        @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(old('source_warehouse_id', $transfer->source_warehouse_id) == $id)>{{ $name }}</option>@endforeach
                    </select>
                    <label class="form-label">Destination Warehouse *</label>
                    <select name="destination_warehouse_id" class="form-select mb-3" required>
                        <option value="">— select —</option>
                        @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(old('destination_warehouse_id', $transfer->destination_warehouse_id) == $id)>{{ $name }}</option>@endforeach
                    </select>
                    <div class="row">
                        <div class="col-6"><label class="form-label">Transfer Date *</label><input type="date" name="transfer_date" class="form-control" value="{{ old('transfer_date', $transfer->transfer_date?->toDateString() ?? now()->toDateString()) }}" required></div>
                        <div class="col-6"><label class="form-label">Expected Arrival</label><input type="date" name="expected_arrival_date" class="form-control" value="{{ old('expected_arrival_date', $transfer->expected_arrival_date?->toDateString()) }}"></div>
                    </div>
                    <label class="form-label mt-3">Reason</label>
                    <input type="text" name="reason" class="form-control mb-3" value="{{ old('reason', $transfer->reason) }}" maxlength="60" placeholder="e.g. Rebalancing">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="3" class="form-control">{{ old('notes', $transfer->notes) }}</textarea>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary">{{ $transfer->exists ? 'Update' : 'Create Draft' }}</button>
                <a href="{{ route('warehouse.transfers.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </div>
    </div>
</form>

<template id="line-tpl">
    <tr>
        <td>
            <select name="items[IDX][item_id]" class="form-select form-select-sm" required>
                <option value="">— select —</option>
                @foreach ($items as $id => $item)<option value="{{ $id }}">{{ $item->sku }} — {{ $item->name }}</option>@endforeach
            </select>
        </td>
        <td>
            <select name="items[IDX][unit_id]" class="form-select form-select-sm">
                <option value="">—</option>
                @foreach ($units as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </td>
        <td><input type="number" name="items[IDX][inventory_batch_id]" class="form-control form-control-sm" placeholder="opt"></td>
        <td><input type="number" name="items[IDX][source_bin_id]" class="form-control form-control-sm" placeholder="opt"></td>
        <td><input type="number" step="0.001" min="0.001" name="items[IDX][requested_quantity]" class="form-control form-control-sm text-end" required></td>
        <td><button type="button" class="btn btn-outline-danger btn-sm remove-line">×</button></td>
    </tr>
</template>

<script>
document.getElementById('add-line').addEventListener('click', function () {
    const body = document.getElementById('lines-body');
    const idx = body.children.length;
    body.insertAdjacentHTML('beforeend', document.getElementById('line-tpl').innerHTML.replaceAll('IDX', idx));
});
document.getElementById('lines-body').addEventListener('click', function (e) {
    if (e.target.classList.contains('remove-line')) e.target.closest('tr').remove();
});
</script>
@endsection
