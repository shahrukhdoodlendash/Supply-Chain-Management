@extends('layouts.app')

@section('title', $city->name.' — City Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('cities.index') }}" class="text-decoration-none text-muted">Cities</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $city->name }}</li>
@endsection

@section('content')
<x-page-header :title="$city->name" :description="$city->country.' master location record.'">
    <x-slot:actions>
        @can('cities.edit')
            <a href="{{ route('cities.edit', $city) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        <a href="{{ route('cities.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card p-3 p-md-4" style="max-width: 720px;">
    <dl class="row mb-0 small">
        <dt class="col-sm-4 text-muted">City Code</dt>
        <dd class="col-sm-8 fw-semibold">{{ $city->code ?: '—' }}</dd>

        <dt class="col-sm-4 text-muted">City Name</dt>
        <dd class="col-sm-8 fw-semibold">{{ $city->name }}</dd>

        <dt class="col-sm-4 text-muted">State / Province</dt>
        <dd class="col-sm-8">{{ $city->state_province ?: '—' }}</dd>

        <dt class="col-sm-4 text-muted">Country</dt>
        <dd class="col-sm-8">{{ $city->country }}</dd>

        <dt class="col-sm-4 text-muted">Status</dt>
        <dd class="col-sm-8"><x-status-badge :active="$city->is_active" /></dd>

        <dt class="col-sm-4 text-muted">Last Updated</dt>
        <dd class="col-sm-8 mb-0">{{ $city->updated_at->format('d M Y, H:i') }}</dd>
    </dl>
</div>
@endsection
