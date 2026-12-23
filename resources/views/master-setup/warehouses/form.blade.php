@extends('layouts.app')

@section('title', $warehouse->exists ? 'Edit Warehouse' : 'Add Warehouse')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouses.index') }}" class="text-decoration-none text-muted">Warehouses</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $warehouse->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$warehouse->exists ? 'Edit Warehouse: '.$warehouse->code : 'Add Warehouse'" description="Configure warehouse identity, type, contact information, and optional manager." />

<div class="scm-card p-3 p-md-4">
    <form method="POST" action="{{ $warehouse->exists ? route('warehouses.update', $warehouse) : route('warehouses.store') }}">
        @csrf
        @if ($warehouse->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-4">
                <x-form-input name="code" label="Warehouse Code" :value="$warehouse->code" placeholder="e.g., WH-CEN-01" required maxlength="30" />
            </div>
            <div class="col-md-8">
                <x-form-input name="name" label="Warehouse Name" :value="$warehouse->name" required />
            </div>
            <div class="col-md-6">
                <x-form-select name="type" label="Warehouse Type" :options="$types" :value="$warehouse->type?->value ?? $warehouse->type" required placeholder="" />
            </div>
            <div class="col-md-6">
                <x-form-select name="manager_id" label="Warehouse Manager (Optional)" :options="$managers" :value="$warehouse->manager_id" placeholder="Unassigned" />
            </div>
            <div class="col-md-4">
                <x-form-input name="contact_person" label="Contact Person" :value="$warehouse->contact_person" />
            </div>
            <div class="col-md-4">
                <x-form-input name="contact_number" label="Contact Number" :value="$warehouse->contact_number" />
            </div>
            <div class="col-md-4">
                <x-form-input name="email" label="Email Address" type="email" :value="$warehouse->email" />
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="address" class="form-label">Address</label>
                    <textarea name="address" id="address" rows="2" class="form-control">{{ old('address', $warehouse->address) }}</textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="description" class="form-label">Description</label>
                    <textarea name="description" id="description" rows="2" class="form-control">{{ old('description', $warehouse->description) }}</textarea>
                </div>
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $warehouse->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $warehouse->exists ? 'Update Warehouse' : 'Create Warehouse' }}</button>
            <a href="{{ route('warehouses.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
