@extends('layouts.app')

@section('title', 'Currency Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('currencies.index') }}" class="text-decoration-none text-muted">Currencies</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $currency->code }}</li>
@endsection

@section('content')
<x-page-header :title="$currency->name.' ('.$currency->code.')'" description="Currency master configuration details.">
    <x-slot:actions>
        @can('currencies.edit')
            <a href="{{ route('currencies.edit', $currency) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        <a href="{{ route('currencies.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card p-3 p-md-4" style="max-width: 720px;">
    <dl class="row mb-0">
        <dt class="col-sm-4 text-muted small">Currency Code</dt>
        <dd class="col-sm-8 fw-semibold">{{ $currency->code }}</dd>

        <dt class="col-sm-4 text-muted small">Name</dt>
        <dd class="col-sm-8">{{ $currency->name }}</dd>

        <dt class="col-sm-4 text-muted small">Symbol</dt>
        <dd class="col-sm-8">{{ $currency->symbol }}</dd>

        <dt class="col-sm-4 text-muted small">Decimal Precision</dt>
        <dd class="col-sm-8">{{ $currency->decimal_precision }}</dd>

        <dt class="col-sm-4 text-muted small">Exchange Rate</dt>
        <dd class="col-sm-8">{{ number_format((float) $currency->exchange_rate, 6) }}</dd>

        <dt class="col-sm-4 text-muted small">Default Currency</dt>
        <dd class="col-sm-8">{!! $currency->is_default ? '<span class="scm-badge scm-badge-primary">Yes</span>' : 'No' !!}</dd>

        <dt class="col-sm-4 text-muted small">Status</dt>
        <dd class="col-sm-8"><x-status-badge :active="$currency->is_active" /></dd>

        <dt class="col-sm-4 text-muted small">Last Updated</dt>
        <dd class="col-sm-8 mb-0">{{ $currency->updated_at->format('d M Y, H:i') }}</dd>
    </dl>
</div>
@endsection
