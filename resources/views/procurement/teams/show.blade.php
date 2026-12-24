@extends('layouts.app')

@section('title', 'Team: '.$team->name)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.procurement-teams.index') }}" class="text-decoration-none text-muted">Procurement Teams</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $team->name }}</li>
@endsection

@section('content')
<x-page-header :title="$team->name" :description="$team->code.($team->description ? ' — '.$team->description : '')">
    <x-slot:actions>
        @can('procurement_teams.edit')
            <a href="{{ route('procurement.procurement-teams.edit', $team) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="scm-card p-3">
            <h6 class="fw-semibold mb-3">Overview</h6>
            <dl class="row small mb-0">
                <dt class="col-5 text-muted">Code</dt><dd class="col-7 fw-medium">{{ $team->code }}</dd>
                <dt class="col-5 text-muted">Team Lead</dt><dd class="col-7">{{ $team->teamLead->name ?? '—' }}</dd>
                <dt class="col-5 text-muted">Status</dt>
                <dd class="col-7"><x-status-badge :active="$team->is_active" /></dd>
                <dt class="col-5 text-muted">Created</dt><dd class="col-7">{{ $team->created_at?->format('d M Y') }}</dd>
                <dt class="col-5 text-muted">Created By</dt><dd class="col-7">{{ $team->creator->name ?? '—' }}</dd>
            </dl>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="scm-card p-3 mb-3">
            <h6 class="fw-semibold mb-3">Members ({{ $team->members->count() }})</h6>
            @if ($team->members->isEmpty())
                <div class="text-muted small">No members assigned.</div>
            @else
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($team->members as $member)
                        <span class="scm-badge scm-badge-neutral">
                            {{ $member->name }}
                            @if ($member->id === $team->team_lead_id) <span class="scm-badge scm-badge-primary">Lead</span> @endif
                        </span>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="scm-card p-3 mb-3">
            <h6 class="fw-semibold mb-3">Warehouses ({{ $team->warehouses->count() }})</h6>
            @if ($team->warehouses->isEmpty())
                <div class="text-muted small">No warehouses assigned — team covers all warehouses by default.</div>
            @else
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($team->warehouses as $warehouse)
                        <span class="scm-badge scm-badge-neutral">{{ $warehouse->name }}</span>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="scm-card p-3">
            <h6 class="fw-semibold mb-3">Item Categories ({{ $team->categories->count() }})</h6>
            @if ($team->categories->isEmpty())
                <div class="text-muted small">No categories assigned — team covers all categories by default.</div>
            @else
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($team->categories as $category)
                        <span class="scm-badge scm-badge-neutral">{{ $category->name }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
