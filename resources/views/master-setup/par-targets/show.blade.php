@extends('layouts.app')

@section('title', 'PAR Target Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('par-targets.index') }}" class="text-decoration-none text-muted">Items &amp; PAR Targets</a></li>
    <li class="breadcrumb-item active" aria-current="page">Details</li>
@endsection

@section('content')
<x-page-header :title="$parTarget->item?->name.' @ '.$parTarget->warehouse?->name" description="Periodic Automatic Replenishment configuration details.">
    <x-slot:actions>
        @can('par_targets.edit')
            <a href="{{ route('par-targets.edit', $parTarget) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        <a href="{{ route('par-targets.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card p-3 p-md-4" style="max-width: 720px;">
    <dl class="row mb-0 small">
        <dt class="col-sm-4 text-muted">Item</dt>
        <dd class="col-sm-8 fw-semibold">{{ $parTarget->item?->sku }} — {{ $parTarget->item?->name }}</dd>
        <dt class="col-sm-4 text-muted">Warehouse</dt>
        <dd class="col-sm-8 fw-semibold">{{ $parTarget->warehouse?->code }} — {{ $parTarget->warehouse?->name }}</dd>
        <dt class="col-sm-4 text-muted">PAR Target</dt>
        <dd class="col-sm-8">{{ rtrim(rtrim((string) $parTarget->par_target, '0'), '.') ?: '0' }} {{ $parTarget->item?->unit?->abbreviation }}</dd>
        <dt class="col-sm-4 text-muted">Minimum Quantity</dt>
        <dd class="col-sm-8">{{ rtrim(rtrim((string) $parTarget->min_quantity, '0'), '.') ?: '0' }}</dd>
        <dt class="col-sm-4 text-muted">Reorder Threshold</dt>
        <dd class="col-sm-8">{{ rtrim(rtrim((string) $parTarget->reorder_threshold, '0'), '.') ?: '0' }}</dd>
        <dt class="col-sm-4 text-muted">Maximum Quantity</dt>
        <dd class="col-sm-8">{{ rtrim(rtrim((string) $parTarget->max_quantity, '0'), '.') ?: '0' }}</dd>
        <dt class="col-sm-4 text-muted">Status</dt>
        <dd class="col-sm-8"><x-status-badge :active="$parTarget->is_active" /></dd>
        <dt class="col-sm-4 text-muted">Notes</dt>
        <dd class="col-sm-8 mb-0">{{ $parTarget->notes ?: '—' }}</dd>
    </dl>
</div>
@endsection
