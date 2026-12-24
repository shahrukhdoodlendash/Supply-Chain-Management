@extends('layouts.app')

@section('title', $supplier->exists ? 'Edit Supplier' : 'Add Supplier')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.suppliers.index') }}" class="text-decoration-none text-muted">Suppliers</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $supplier->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$supplier->exists ? 'Edit Supplier: '.$supplier->name : 'Add Supplier'" description="Maintain supplier master data used for sourcing and purchase orders." />

<div class="scm-card p-3 p-md-4">
    <form method="POST" action="{{ $supplier->exists ? route('procurement.suppliers.update', $supplier) : route('procurement.suppliers.store') }}">
        @csrf
        @if ($supplier->exists) @method('PUT') @endif

        <h6 class="fw-semibold mb-3">General Information</h6>
        <div class="row">
            <div class="col-md-3">
                <x-form-input name="code" label="Supplier Code" :value="$supplier->code" placeholder="Auto-generated if blank" maxlength="30" help="Unique identifier, e.g. SUP-00001." />
            </div>
            <div class="col-md-5">
                <x-form-input name="name" label="Supplier Name" :value="$supplier->name" required />
            </div>
            <div class="col-md-4">
                <x-form-input name="legal_name" label="Legal Business Name" :value="$supplier->legal_name" />
            </div>
            <div class="col-md-4">
                <x-form-select name="type" label="Supplier Type" :options="$types" :value="$supplier->type?->value ?? $supplier->type" required placeholder="" />
            </div>
            <div class="col-md-4">
                <x-form-input name="contact_person" label="Contact Person" :value="$supplier->contact_person" />
            </div>
            <div class="col-md-4">
                <x-form-input name="email" label="Email Address" type="email" :value="$supplier->email" />
            </div>
            <div class="col-md-4">
                <x-form-input name="phone" label="Phone Number" :value="$supplier->phone" />
            </div>
            <div class="col-md-4">
                <x-form-input name="alt_phone" label="Alternative Phone" :value="$supplier->alt_phone" />
            </div>
            <div class="col-md-4">
                <x-form-input name="website" label="Website" :value="$supplier->website" placeholder="https://" />
            </div>
        </div>

        <hr class="my-3">
        <h6 class="fw-semibold mb-3">Registration & Location</h6>
        <div class="row">
            <div class="col-md-4">
                <x-form-input name="tax_number" label="Tax Registration Number" :value="$supplier->tax_number" />
            </div>
            <div class="col-md-4">
                <x-form-input name="business_registration_number" label="Business Registration Number" :value="$supplier->business_registration_number" />
            </div>
            <div class="col-md-4">
                <x-form-select name="city_id" label="City" :options="$cities" :value="$supplier->city_id" placeholder="Select city" />
            </div>
            <div class="col-md-4">
                <x-form-input name="country" label="Country" :value="$supplier->country" />
            </div>
            <div class="col-md-4">
                <x-form-select name="currency_id" label="Currency" :options="$currencies" :value="$supplier->currency_id" placeholder="Select currency" />
            </div>
            <div class="col-md-4">
                <x-form-input name="address" label="Address" :value="$supplier->address" />
            </div>
        </div>

        <hr class="my-3">
        <h6 class="fw-semibold mb-3">Commercial Terms</h6>
        <div class="row">
            <div class="col-md-4">
                <x-form-input name="payment_terms" label="Payment Terms" :value="$supplier->payment_terms" placeholder="e.g. Net 30" />
            </div>
            <div class="col-md-4">
                <x-form-input name="credit_period_days" label="Credit Period (days)" type="number" min="0" max="3650" :value="$supplier->credit_period_days" />
            </div>
            <div class="col-12">
                <div class="mb-3">
                    <label for="description" class="form-label">Description</label>
                    <textarea name="description" id="description" rows="2" class="form-control @error('description') is-invalid @enderror">{{ old('description', $supplier->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $supplier->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $supplier->exists ? 'Update Supplier' : 'Create Supplier' }}</button>
            <a href="{{ route('procurement.suppliers.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
