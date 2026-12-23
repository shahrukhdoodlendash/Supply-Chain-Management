@extends('layouts.app')

@section('title', 'Unit Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('units.index') }}" class="text-decoration-none text-muted">Units</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $unit->abbreviation }}</li>
@endsection

@section('content')
<x-page-header :title="$unit->name.' ('.$unit->abbreviation.')'" description="Unit of measurement details.">
    <x-slot:actions>
        @can('units.edit')
            <a href="{{ route('units.edit', $unit) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        <a href="{{ route('units.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card p-3 p-md-4" style="max-width: 720px;">
    <dl class="row mb-0">
        <dt class="col-sm-4 text-muted small">Unit Name</dt>
        <dd class="col-sm-8 fw-semibold">{{ $unit->name }}</dd>

        <dt class="col-sm-4 text-muted small">Abbreviation</dt>
        <dd class="col-sm-8">{{ $unit->abbreviation }}</dd>

        <dt class="col-sm-4 text-muted small">Base Unit</dt>
        <dd class="col-sm-8">{{ $unit->baseUnit ? $unit->baseUnit->name.' ('.$unit->baseUnit->abbreviation.')' : 'None (Base Unit)' }}</dd>

        @if ($unit->baseUnit)
            <dt class="col-sm-4 text-muted small">Conversion Factor</dt>
            <dd class="col-sm-8">{{ rtrim(rtrim((string) $unit->conversion_factor, '0'), '.') }}</dd>
        @endif

        <dt class="col-sm-4 text-muted small">Items Assigned</dt>
        <dd class="col-sm-8">{{ $unit->items_count }}</dd>

        <dt class="col-sm-4 text-muted small">Description</dt>
        <dd class="col-sm-8">{{ $unit->description ?: '—' }}</dd>

        <dt class="col-sm-4 text-muted small">Status</dt>
        <dd class="col-sm-8 mb-0"><x-status-badge :active="$unit->is_active" /></dd>
    </dl>
</div>
@endsection
