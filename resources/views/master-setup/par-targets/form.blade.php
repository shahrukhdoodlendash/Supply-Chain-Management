@extends('layouts.app')

@section('title', $parTarget->exists ? 'Edit PAR Target' : 'Add PAR Target')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('par-targets.index') }}" class="text-decoration-none text-muted">Items &amp; PAR Targets</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $parTarget->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$parTarget->exists ? 'Edit PAR Target' : 'Add PAR Target'" description="Only one active PAR configuration is allowed per item and warehouse pair." />

<div class="scm-card p-3 p-md-4" style="max-width: 780px;">
    <form method="POST" action="{{ $parTarget->exists ? route('par-targets.update', $parTarget) : route('par-targets.store') }}">
        @csrf
        @if ($parTarget->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-6">
                <x-form-select name="item_id" label="Item" :options="$items" :value="$parTarget->item_id" required placeholder="Select item" />
            </div>
            <div class="col-md-6">
                <x-form-select name="warehouse_id" label="Warehouse" :options="$warehouses" :value="$parTarget->warehouse_id" required placeholder="Select warehouse" />
            </div>
            <div class="col-md-3">
                <x-form-input name="par_target" label="PAR Target Qty" type="number" step="0.001" min="0" :value="$parTarget->par_target" required />
            </div>
            <div class="col-md-3">
                <x-form-input name="min_quantity" label="Minimum Qty" type="number" step="0.001" min="0" :value="$parTarget->min_quantity" required />
            </div>
            <div class="col-md-3">
                <x-form-input name="reorder_threshold" label="Reorder Threshold" type="number" step="0.001" min="0" :value="$parTarget->reorder_threshold" required />
            </div>
            <div class="col-md-3">
                <x-form-input name="max_quantity" label="Maximum Qty" type="number" step="0.001" min="0" :value="$parTarget->max_quantity" required />
            </div>
        </div>

        <div class="mb-3">
            <label for="notes" class="form-label">Notes (Optional)</label>
            <textarea name="notes" id="notes" rows="2" class="form-control">{{ old('notes', $parTarget->notes) }}</textarea>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $parTarget->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $parTarget->exists ? 'Update PAR Target' : 'Save PAR Target' }}</button>
            <a href="{{ route('par-targets.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
