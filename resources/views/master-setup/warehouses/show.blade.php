@extends('layouts.app')

@section('title', $warehouse->code.' — Warehouse Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouses.index') }}" class="text-decoration-none text-muted">Warehouses</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $warehouse->code }}</li>
@endsection

@section('content')
<x-page-header :title="$warehouse->name" :description="$warehouse->code.' &middot; '.$warehouse->type?->label()">
    <x-slot:actions>
        @can('warehouses.edit')
            <a href="{{ route('warehouses.edit', $warehouse) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        <a href="{{ route('warehouses.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="scm-card p-3 p-md-4">
            <h6 class="fw-semibold mb-3">Location Details</h6>
            <dl class="row mb-0 small">
                <dt class="col-sm-4 text-muted">Code</dt>
                <dd class="col-sm-8 fw-semibold">{{ $warehouse->code }}</dd>
                <dt class="col-sm-4 text-muted">Type</dt>
                <dd class="col-sm-8"><span class="scm-badge scm-badge-neutral">{{ $warehouse->type?->label() }}</span></dd>
                <dt class="col-sm-4 text-muted">Manager</dt>
                <dd class="col-sm-8">{{ $warehouse->manager?->name ?? 'Unassigned' }}</dd>
                <dt class="col-sm-4 text-muted">Contact Person</dt>
                <dd class="col-sm-8">{{ $warehouse->contact_person ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Contact Number</dt>
                <dd class="col-sm-8">{{ $warehouse->contact_number ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Email</dt>
                <dd class="col-sm-8">{{ $warehouse->email ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Address</dt>
                <dd class="col-sm-8">{{ $warehouse->address ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Status</dt>
                <dd class="col-sm-8 mb-0"><x-status-badge :active="$warehouse->is_active" /></dd>
            </dl>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="scm-card">
            <div class="scm-card-header">
                <h6 class="fw-semibold mb-0">Assigned PAR Targets</h6>
                @can('par_targets.create')
                    <a href="{{ route('par-targets.create', ['warehouse_id' => $warehouse->id]) }}" class="btn btn-sm btn-outline-primary">Add PAR Target</a>
                @endcan
            </div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>PAR Target</th>
                            <th>Min / Max</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($warehouse->parTargets as $target)
                            <tr>
                                <td>
                                    <div class="fw-medium">{{ $target->item?->name }}</div>
                                    <div class="text-muted small">{{ $target->item?->sku }}</div>
                                </td>
                                <td class="fw-semibold">{{ rtrim(rtrim((string) $target->par_target, '0'), '.') ?: '0' }} {{ $target->item?->unit?->abbreviation }}</td>
                                <td class="small text-muted">{{ rtrim(rtrim((string) $target->min_quantity, '0'), '.') ?: '0' }} / {{ rtrim(rtrim((string) $target->max_quantity, '0'), '.') ?: '0' }}</td>
                                <td><x-status-badge :active="$target->is_active" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted small py-3">No PAR targets assigned to this warehouse yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
