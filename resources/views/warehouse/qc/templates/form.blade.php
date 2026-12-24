@extends('layouts.app')

@section('title', $template->exists ? 'Edit QC Template' : 'New QC Template')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.qc.templates.index') }}" class="text-decoration-none">QC Templates</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $template->exists ? 'Edit' : 'New' }}</li>
@endsection

@section('content')
<x-page-header :title="$template->exists ? 'Edit '.$template->name : 'New QC Checklist Template'" />

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ $template->exists ? route('warehouse.qc.templates.update', $template) : route('warehouse.qc.templates.store') }}">
    @csrf
    @if ($template->exists) @method('PUT') @endif

    <div class="row">
        <div class="col-lg-8">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Template</strong></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4"><x-form-input name="code" label="Code" :value="$template->code" required /></div>
                        <div class="col-md-8"><x-form-input name="name" label="Name" :value="$template->name" required /></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" rows="2" class="form-control">{{ old('description', $template->description) }}</textarea>
                    </div>
                    <x-form-select name="item_category_id" label="Applicable Category (optional)" :options="$categories" :value="$template->item_category_id" placeholder="Any category" />
                    <div class="form-check">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $template->is_active))>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>
            </div>

            <div class="scm-card mb-3">
                <div class="card-header bg-light d-flex justify-content-between">
                    <strong>Checklist Items</strong>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="add-check">+ Add Criterion</button>
                </div>
                <div class="table-responsive">
                    <table class="table scm-table" id="checklist-table">
                        <thead><tr><th style="width:35%">Question *</th><th>Description</th><th>Type</th><th>Required</th><th>Acceptance Criteria</th><th></th></tr></thead>
                        <tbody id="checklist-body">
                            @php $existingChecks = old('checklist', $template->checklistItems?->map(fn($c) => ['question'=>$c->question,'description'=>$c->description,'response_type'=>$c->response_type->value,'is_required'=>$c->is_required,'acceptance_criteria'=>$c->acceptance_criteria])->all() ?? []); @endphp
                            @foreach ($existingChecks as $i => $c)
                                <tr>
                                    <td><input type="text" name="checklist[{{ $i }}][question]" class="form-control form-control-sm" value="{{ $c['question'] ?? '' }}" required></td>
                                    <td><input type="text" name="checklist[{{ $i }}][description]" class="form-control form-control-sm" value="{{ $c['description'] ?? '' }}"></td>
                                    <td>
                                        <select name="checklist[{{ $i }}][response_type]" class="form-select form-select-sm">
                                            @foreach ($responseTypes as $v => $l)<option value="{{ $v }}" @selected(($c['response_type'] ?? 'pass_fail') === $v)>{{ $l }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td class="text-center"><input type="checkbox" name="checklist[{{ $i }}][is_required]" value="1" @checked($c['is_required'] ?? true) class="form-check-input"></td>
                                    <td><input type="text" name="checklist[{{ $i }}][acceptance_criteria]" class="form-control form-control-sm" value="{{ $c['acceptance_criteria'] ?? '' }}"></td>
                                    <td><button type="button" class="btn btn-outline-danger btn-sm remove-row">×</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Item Assignments</strong></div>
                <div class="card-body" style="max-height:420px; overflow:auto;">
                    <p class="text-muted small">Select specific items this template applies to (overrides category matching).</p>
                    @foreach ($items as $id => $name)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="item_ids[]" value="{{ $id }}" id="item_{{ $id }}" @checked(in_array($id, old('item_ids', $assignedItemIds ?? [])))>
                            <label class="form-check-label small" for="item_{{ $id }}">{{ $name }}</label>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $template->exists ? 'Update' : 'Create' }}</button>
                <a href="{{ route('warehouse.qc.templates.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </div>
    </div>
</form>

<template id="check-row-tpl">
    <tr>
        <td><input type="text" name="checklist[IDX][question]" class="form-control form-control-sm" required></td>
        <td><input type="text" name="checklist[IDX][description]" class="form-control form-control-sm"></td>
        <td>
            <select name="checklist[IDX][response_type]" class="form-select form-select-sm">
                @foreach ($responseTypes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
        </td>
        <td class="text-center"><input type="checkbox" name="checklist[IDX][is_required]" value="1" checked class="form-check-input"></td>
        <td><input type="text" name="checklist[IDX][acceptance_criteria]" class="form-control form-control-sm"></td>
        <td><button type="button" class="btn btn-outline-danger btn-sm remove-row">×</button></td>
    </tr>
</template>

<script>
document.getElementById('add-check').addEventListener('click', function () {
    const body = document.getElementById('checklist-body');
    const idx = body.children.length;
    const html = document.getElementById('check-row-tpl').innerHTML.replaceAll('IDX', idx);
    body.insertAdjacentHTML('beforeend', html);
});
document.getElementById('checklist-body').addEventListener('click', function (e) {
    if (e.target.classList.contains('remove-row')) {
        e.target.closest('tr').remove();
    }
});
</script>
@endsection
