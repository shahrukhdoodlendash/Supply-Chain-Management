@extends('layouts.app')

@section('title', $level === 'zone' ? ($record->exists ? 'Edit Zone' : 'Add Zone') : ($level === 'rack' ? ($record->exists ? 'Edit Rack' : 'Add Rack') : ($record->exists ? 'Edit Bin' : 'Add Bin')))

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.locations.index') }}" class="text-decoration-none">Locations</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ ucfirst($level) }}</li>
@endsection

@section('content')
@php
    $isEdit = $record->exists;
    $formAction = match($level) {
        'zone' => $isEdit ? route('warehouse.locations.zones.update', $record) : route('warehouse.locations.zones.store'),
        'rack' => $isEdit ? route('warehouse.locations.racks.update', $record) : route('warehouse.locations.racks.store', $zone),
        'bin' => $isEdit ? route('warehouse.locations.bins.update', $record) : route('warehouse.locations.bins.store', $rack),
    };
@endphp

<x-page-header :title="$isEdit ? 'Edit '.ucfirst($level) : 'Add '.ucfirst($level)" :description="'Manage '.$level.' storage location.'" />

<div class="scm-card">
    <div class="card-body p-4" style="max-width: 720px;">
        <form method="POST" action="{{ $formAction }}">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            @if ($level === 'zone')
                <x-form-select name="warehouse_id" label="Warehouse" :options="$warehouses" :value="$record->warehouse_id" required />
            @else
                <x-form-input name="warehouse_display" label="Warehouse" :value="$record->warehouse->name ?? optional($zone ?? $rack?->zone)->warehouse?->name" disabled />
            @endif

            @if ($level === 'rack' && ! $isEdit)
                <x-form-input name="zone_display" label="Zone" :value="$zone->code.' — '.$zone->name" disabled />
            @elseif ($level === 'bin' && ! $isEdit)
                <x-form-input name="rack_display" label="Rack" :value="$rack->code.' — '.$rack->name" disabled />
            @endif

            <x-form-input name="code" label="Code" :value="$record->code" required placeholder="e.g. A-01" />
            <x-form-input name="name" label="Name" :value="$record->name" required placeholder="e.g. Ambient Shelving" />
            <div class="mb-3">
                <label for="description" class="form-label">Description</label>
                <textarea name="description" id="description" rows="2" class="form-control">{{ old('description', $record->description) }}</textarea>
            </div>

            @if ($level === 'bin')
                <div class="row">
                    <div class="col-md-6">
                        <x-form-input name="capacity" label="Capacity" :value="$record->capacity" type="number" step="0.001" min="0" />
                    </div>
                    <div class="col-md-6">
                        <x-form-select name="capacity_unit_id" label="Capacity Unit" :options="$units" :value="$record->capacity_unit_id" placeholder="Select unit" />
                    </div>
                </div>
                <x-form-select name="bin_type" label="Bin Type" :options="$binTypes" :value="$record->bin_type?->value ?? $record->bin_type" required />
            @endif

            <div class="form-check mb-3">
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $record->is_active))>
                <label class="form-check-label" for="is_active">Active</label>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Update' : 'Create' }}</button>
                <a href="{{ route('warehouse.locations.index', ['warehouse_id' => $record->warehouse_id ?? ($zone->warehouse_id ?? $rack->warehouse_id ?? null)]) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
