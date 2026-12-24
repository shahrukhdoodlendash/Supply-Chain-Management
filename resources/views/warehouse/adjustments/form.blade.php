@extends('layouts.app')

@section('title', 'New Stock Adjustment')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.adjustments.index') }}" class="text-decoration-none">Adjustments</a></li>
    <li class="breadcrumb-item active" aria-current="page">New Adjustment</li>
@endsection

@section('content')
<x-page-header title="New Stock Adjustment" description="Request a manual stock correction. It must be approved before posting to the ledger." />

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ route('warehouse.adjustments.store') }}">
    @csrf
    <div class="row">
        <div class="col-lg-8">
            <div class="scm-card mb-3">
                <div class="card-header bg-light d-flex justify-content-between">
                    <strong>Adjustment Lines</strong>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="add-line">+ Add Line</button>
                </div>
                <div class="table-responsive">
                    <table class="table scm-table">
                        <thead><tr><th style="width:30%">Item *</th><th>Bin ID</th><th>Batch ID</th><th class="text-end">Adjusted Qty *</th><th></th></tr></thead>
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
                                    <td><input type="number" name="items[{{ $i }}][warehouse_bin_id]" class="form-control form-control-sm" value="{{ $line['warehouse_bin_id'] ?? '' }}" placeholder="bin id (opt)"></td>
                                    <td><input type="number" name="items[{{ $i }}][inventory_batch_id]" class="form-control form-control-sm" value="{{ $line['inventory_batch_id'] ?? '' }}" placeholder="batch id (opt)"></td>
                                    <td><input type="number" step="0.001" min="0" name="items[{{ $i }}][adjusted_quantity]" class="form-control form-control-sm text-end" value="{{ $line['adjusted_quantity'] ?? '' }}" required></td>
                                    <td><button type="button" class="btn btn-outline-danger btn-sm remove-line">×</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body pt-0 text-muted small">System quantity is read automatically per line. The variance is the difference between system and adjusted quantity.</div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Details</strong></div>
                <div class="card-body">
                    <label class="form-label">Warehouse *</label>
                    <select name="warehouse_id" class="form-select mb-3" required>
                        <option value="">— select —</option>
                        @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected(old('warehouse_id') == $id)>{{ $name }}</option>@endforeach
                    </select>
                    <label class="form-label">Reason *</label>
                    <select name="reason" class="form-select mb-3" required>
                        <option value="">— select —</option>
                        @foreach ($reasons as $v => $l)<option value="{{ $v }}" @selected(old('reason') === $v)>{{ $l }}</option>@endforeach
                    </select>
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="3" class="form-control">{{ old('notes') }}</textarea>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary">Submit for Approval</button>
                <a href="{{ route('warehouse.adjustments.index') }}" class="btn btn-outline-secondary">Cancel</a>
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
        <td><input type="number" name="items[IDX][warehouse_bin_id]" class="form-control form-control-sm" placeholder="bin id (opt)"></td>
        <td><input type="number" name="items[IDX][inventory_batch_id]" class="form-control form-control-sm" placeholder="batch id (opt)"></td>
        <td><input type="number" step="0.001" min="0" name="items[IDX][adjusted_quantity]" class="form-control form-control-sm text-end" required></td>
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
