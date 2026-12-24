@extends('layouts.app')

@section('title', $unit->exists ? 'Edit Unit' : 'Add Unit')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('units.index') }}" class="text-decoration-none text-muted">Units</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $unit->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$unit->exists ? 'Edit Unit: '.$unit->name : 'Add Unit'" description="Define unit details and optional base unit conversion factor." />

<div class="scm-card p-3 p-md-4" style="max-width: 720px;">
    <form method="POST" action="{{ $unit->exists ? route('units.update', $unit) : route('units.store') }}">
        @csrf
        @if ($unit->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-8">
                <x-form-input name="name" label="Unit Name" :value="$unit->name" placeholder="e.g., Kilograms" required />
            </div>
            <div class="col-md-4">
                <x-form-input name="abbreviation" label="Abbreviation" :value="$unit->abbreviation" placeholder="e.g., KG" required maxlength="20" />
            </div>
            <div class="col-md-6">
                <x-form-select name="dimension" label="Unit Dimension" :options="$dimensions" :value="$unit->dimension?->value ?? $unit->dimension ?? 'count'" required placeholder="" help="Used to filter weight/volume/length units." />
            </div>
            <div class="col-md-6">
                <x-form-select name="base_unit_id" label="Base Unit (Optional)" :options="$baseUnits" :value="$unit->base_unit_id" placeholder="None (Base Unit)" help="Foundation for future unit conversions." />
            </div>
            <div class="col-md-6">
                <x-form-input name="conversion_factor" label="Conversion Factor" type="number" step="0.000001" min="0.000001" :value="$unit->conversion_factor" placeholder="e.g., 1000" help="How many base units equal 1 of this unit." />
            </div>
        </div>

        <div class="mb-3">
            <label for="description" class="form-label">Description</label>
            <textarea name="description" id="description" rows="2" class="form-control @error('description') is-invalid @enderror">{{ old('description', $unit->description) }}</textarea>
            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $unit->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $unit->exists ? 'Update Unit' : 'Create Unit' }}</button>
            <a href="{{ route('units.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
