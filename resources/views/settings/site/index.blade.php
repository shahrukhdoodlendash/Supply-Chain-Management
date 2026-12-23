@extends('layouts.app')

@section('title', 'Site Settings')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item active" aria-current="page">Site Settings</li>
@endsection

@section('content')
<x-page-header title="Site Settings" description="Configure organization branding, localization, default currency, and system preferences." />

<div class="scm-card p-3 p-md-4">
    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <h6 class="fw-semibold mb-3">Organization Details</h6>
        <div class="row">
            <div class="col-md-6">
                <x-form-input name="organization_name" label="Organization Name" :value="$values['organization_name'] ?? ''" required />
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="organization_logo" class="form-label">Organization Logo</label>
                    <input type="file" name="organization_logo" id="organization_logo" class="form-control @error('organization_logo') is-invalid @enderror" accept="image/*">
                    @error('organization_logo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="col-md-6">
                <x-form-input name="contact_number" label="Contact Number" :value="$values['contact_number'] ?? ''" />
            </div>
            <div class="col-md-6">
                <x-form-input name="email_address" label="Email Address" type="email" :value="$values['email_address'] ?? ''" />
            </div>
            <div class="col-12">
                <div class="mb-3">
                    <label for="organization_address" class="form-label">Organization Address</label>
                    <textarea name="organization_address" id="organization_address" rows="2" class="form-control">{{ old('organization_address', $values['organization_address'] ?? '') }}</textarea>
                </div>
            </div>
        </div>

        <hr class="my-3">
        <h6 class="fw-semibold mb-3">Localization &amp; Defaults</h6>
        <div class="row">
            <div class="col-md-6">
                <x-form-select name="default_currency_id" label="Default Currency" :options="$currencies" :value="$values['default_currency_id'] ?? ''" placeholder="Select default currency" />
            </div>
            <div class="col-md-6">
                <x-form-select name="timezone" label="Timezone" :options="$timezones" :value="$values['timezone'] ?? 'UTC'" required placeholder="" />
            </div>
            <div class="col-md-6">
                <x-form-select name="date_format" label="Date Format" :options="$dateFormats" :value="$values['date_format'] ?? 'd M Y'" required placeholder="" />
            </div>
            <div class="col-md-6">
                <x-form-select name="time_format" label="Time Format" :options="$timeFormats" :value="$values['time_format'] ?? 'H:i'" required placeholder="" />
            </div>
        </div>

        <hr class="my-3">
        <h6 class="fw-semibold mb-3">System Identity</h6>
        <div class="row">
            <div class="col-md-6">
                <x-form-input name="system_name" label="System Name" :value="$values['system_name'] ?? 'Supply Chain Management'" required />
            </div>
            <div class="col-md-6">
                <x-form-input name="system_description" label="System Description" :value="$values['system_description'] ?? ''" />
            </div>
        </div>

        @can('settings.edit')
            <div class="pt-2 border-top d-flex justify-content-end">
                <button type="submit" class="btn btn-primary btn-sm px-4">Save Settings</button>
            </div>
        @endcan
    </form>
</div>
@endsection
