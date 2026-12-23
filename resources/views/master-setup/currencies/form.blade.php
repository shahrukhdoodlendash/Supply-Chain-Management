@extends('layouts.app')

@section('title', $currency->exists ? 'Edit Currency' : 'Add Currency')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('currencies.index') }}" class="text-decoration-none text-muted">Currencies</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $currency->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header
    :title="$currency->exists ? 'Edit Currency: '.$currency->code : 'Add Currency'"
    description="Configure currency code, display symbol, decimal precision, and exchange rate."
/>

<div class="scm-card p-3 p-md-4" style="max-width: 760px;">
    <form method="POST" action="{{ $currency->exists ? route('currencies.update', $currency) : route('currencies.store') }}">
        @csrf
        @if ($currency->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-4">
                <x-form-input name="code" label="Currency Code" :value="$currency->code" placeholder="PKR, USD, GBP" required maxlength="10" />
            </div>
            <div class="col-md-5">
                <x-form-input name="name" label="Currency Name" :value="$currency->name" placeholder="Pakistani Rupee" required />
            </div>
            <div class="col-md-3">
                <x-form-input name="symbol" label="Symbol" :value="$currency->symbol" placeholder="Rs, $, £" required maxlength="15" />
            </div>
            <div class="col-md-6">
                <x-form-input name="decimal_precision" label="Decimal Precision" type="number" min="0" max="6" :value="$currency->decimal_precision" required />
            </div>
            <div class="col-md-6">
                <x-form-input name="exchange_rate" label="Exchange Rate" type="number" step="0.000001" min="0.000001" :value="$currency->exchange_rate" required help="Base rate for future multi-currency procurement." />
            </div>
        </div>

        <div class="d-flex flex-wrap gap-4 mb-3">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $currency->is_active)) @disabled($currency->is_default)>
                <label class="form-check-label small fw-medium" for="is_active">Active</label>
                @if ($currency->is_default)
                    <input type="hidden" name="is_active" value="1">
                @endif
            </div>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="is_default" id="is_default" value="1" @checked(old('is_default', $currency->is_default))>
                <label class="form-check-label small fw-medium" for="is_default">Set as Default Currency</label>
            </div>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $currency->exists ? 'Update Currency' : 'Create Currency' }}</button>
            <a href="{{ route('currencies.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
