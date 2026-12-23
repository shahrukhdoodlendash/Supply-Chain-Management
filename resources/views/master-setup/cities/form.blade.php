@extends('layouts.app')

@section('title', $city->exists ? 'Edit City' : 'Add City')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('cities.index') }}" class="text-decoration-none text-muted">Cities</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $city->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header
    :title="$city->exists ? 'Edit City: '.$city->name : 'Add City'"
    description="Configure city name, optional short code, state/province, and country."
/>

<div class="scm-card p-3 p-md-4" style="max-width: 720px;">
    <form method="POST" action="{{ $city->exists ? route('cities.update', $city) : route('cities.store') }}">
        @csrf
        @if ($city->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-4">
                <x-form-input name="code" label="City Code (Optional)" :value="$city->code" placeholder="e.g., KHI, LHR" maxlength="20" />
            </div>
            <div class="col-md-8">
                <x-form-input name="name" label="City Name" :value="$city->name" placeholder="e.g., Karachi" required />
            </div>
            <div class="col-md-6">
                <x-form-input name="state_province" label="State / Province" :value="$city->state_province" placeholder="e.g., Sindh" />
            </div>
            <div class="col-md-6">
                <x-form-input name="country" label="Country" :value="$city->country" placeholder="e.g., Pakistan" required />
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $city->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $city->exists ? 'Update City' : 'Create City' }}</button>
            <a href="{{ route('cities.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
