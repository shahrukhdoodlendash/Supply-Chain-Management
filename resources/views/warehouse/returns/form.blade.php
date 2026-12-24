@extends('layouts.app')

@section('title', 'New Supplier Return')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.returns.index') }}" class="text-decoration-none">Supplier Returns</a></li>
    <li class="breadcrumb-item active" aria-current="page">New Return</li>
@endsection

@section('content')
<x-page-header title="New Supplier Return" description="Returned stock is removed from available inventory on dispatch through an authorized stock movement." />

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ route('warehouse.returns.store') }}">
    @csrf
    <div class="row">
        <div class="col-lg-8">
            <div class="scm-card mb-3">
                <div class="card-header bg-light d-flex justify-content-between">
                    <strong>Return Items</strong>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="add-line">+ Add Item</button>
                </div>
                <div class="table-responsive">
                    <table class="table scm-table">
                        <thead><tr><th style="width:30%">Item *</th><th>Unit</th><th>Batch ID</th><th>Bin ID</th><th class="text-end">Return Qty *</th><th>Condition</th><th>Reason</th><th></th></tr></thead>
                        <tbody id="lines-body">
                            @php $oldLines = old('items', [[]]); @endphp
                            @foreach ($oldLines as $i => $line)
                                <tr>
                                    <td>
                                        <select name="items[{{ $i }}][item_id]" class="form-select form-select-sm" required>
                                            <option value="">— select —</option>
                                            @foreach ($items as $id => $name)<option value="{{ $id }}" @selected(($line['item_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="items[{{ $i }}][unit_id]" class="form-select form-select-sm">
                                            <option value="">—</option>
                                            @foreach ($units as $id => $name)<option value="{{ $id }}" @selected(($line['unit_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td><input type="number" name="items[{{ $i }}][inventory_batch_id]" class="form-control form-control-sm" value="{{ $line['inventory_batch_id'] ?? '' }}" placeholder="opt"></td>
                                    <td><input type="number" name="items[{{ $i }}][warehouse_bin_id]" class="form-control form-control-sm" value="{{ $line['warehouse_bin_id'] ?? '' }}" placeholder="opt"></td>
                                    <td><input type="number" step="0.001" min="0.001" name="items[{{ $i }}][return_quantity]" class="form-control form-control-sm text-end" value="{{ $line['return_quantity'] ?? '' }}" required></td>
                                    <td><input type="text" name="items[{{ $i }}][condition]" class="form-control form-control-sm" value="{{ $line['condition'] ?? 'good' }}" maxlength="40"></td>
                                    <td><input type="text" name="items[{{ $i }}][reason]" class="form-control form-control-sm" value="{{ $line['reason'] ?? '' }}" maxlength="60"></td>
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
                <div class="card-header bg-light"><strong>Return Details</strong></div>
                <div class="card-body">
                    <label class="form-label">Supplier *</label>
                    <select name="supplier_id" class="form-select mb-3" required>
                        <option value="">— select —</option>
                        @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected(old('supplier_id', $goodsReceipt?->supplier_id) == $id)>{{ $name }}</option>@endforeach
                    </select>
                    <label class="form-label">Original GRN</label>
                    <select name="goods_receipt_id" class="form-select mb-3">
                        <option value="">— none / manual —</option>
                        @foreach ($eligibleGrns as $g)<option value="{{ $g->id }}" @selected(old('goods_receipt_id', $goodsReceipt?->id) == $g->id)>{{ $g->grn_number }} — {{ $g->supplier->name ?? '' }}</option>@endforeach
                    </select>
                    <label class="form-label">Warehouse *</label>
                    <select name="warehouse_id" class="form-select mb-3" required>
                        <option value="">— select —</option>
                        @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(old('warehouse_id', $goodsReceipt?->warehouse_id) == $id)>{{ $name }}</option>@endforeach
                    </select>
                    <div class="row">
                        <div class="col-6"><label class="form-label">Return Date *</label><input type="date" name="return_date" class="form-control" value="{{ old('return_date', now()->toDateString()) }}" required></div>
                    </div>
                    <label class="form-label mt-3">Return Reason *</label>
                    <select name="reason" class="form-select mb-3" required>
                        <option value="">— select —</option>
                        @foreach ($reasons as $v => $l)<option value="{{ $v }}" @selected(old('reason') === $v)>{{ $l }}</option>@endforeach
                    </select>
                    <label class="form-label">Description</label>
                    <textarea name="description" rows="3" class="form-control">{{ old('description') }}</textarea>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary">Create Draft Return</button>
                <a href="{{ route('warehouse.returns.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </div>
    </div>
</form>

<template id="line-tpl">
    <tr>
        <td>
            <select name="items[IDX][item_id]" class="form-select form-select-sm" required>
                <option value="">— select —</option>
                @foreach ($items as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </td>
        <td>
            <select name="items[IDX][unit_id]" class="form-select form-select-sm">
                <option value="">—</option>
                @foreach ($units as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </td>
        <td><input type="number" name="items[IDX][inventory_batch_id]" class="form-control form-control-sm" placeholder="opt"></td>
        <td><input type="number" name="items[IDX][warehouse_bin_id]" class="form-control form-control-sm" placeholder="opt"></td>
        <td><input type="number" step="0.001" min="0.001" name="items[IDX][return_quantity]" class="form-control form-control-sm text-end" required></td>
        <td><input type="text" name="items[IDX][condition]" class="form-control form-control-sm" value="good" maxlength="40"></td>
        <td><input type="text" name="items[IDX][reason]" class="form-control form-control-sm" maxlength="60"></td>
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
