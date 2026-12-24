@extends('layouts.app')

@section('title', 'Procurement Teams')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item active" aria-current="page">Procurement Teams</li>
@endsection

@section('content')
<x-page-header title="Procurement Teams" description="Teams responsible for purchasing across warehouses and item categories.">
    <x-slot:actions>
        @can('procurement_teams.create')
            <a href="{{ route('procurement.procurement-teams.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Team
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('procurement.procurement-teams.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search code or name...">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if ($search !== '' || $status)
                    <a href="{{ route('procurement.procurement-teams.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Team</th>
                    <th>Team Lead</th>
                    <th class="text-center">Members</th>
                    <th class="text-center">Warehouses</th>
                    <th class="text-center">Categories</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($teams as $team)
                    <tr>
                        <td>
                            <a href="{{ route('procurement.procurement-teams.show', $team) }}" class="fw-semibold text-dark text-decoration-none">{{ $team->name }}</a>
                            <div class="text-muted" style="font-size:0.74rem;">{{ $team->code }}</div>
                        </td>
                        <td class="small">{{ $team->teamLead->name ?? '—' }}</td>
                        <td class="text-center small">{{ $team->members_count }}</td>
                        <td class="text-center small">{{ $team->warehouses_count }}</td>
                        <td class="text-center small">{{ $team->categories_count }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$team->is_active" :target="'team-'.$team->id" />
                                @can('procurement_teams.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($team->is_active) data-toggle-status-url="{{ route('procurement.procurement-teams.toggle-status', $team) }}" data-status-target="team-{{ $team->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('procurement.procurement-teams.show', $team) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('procurement_teams.edit')
                                <a href="{{ route('procurement.procurement-teams.edit', $team) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('procurement_teams.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('procurement.procurement-teams.destroy', $team) }}"
                                    data-confirm-title="Delete Procurement Team"
                                    data-confirm-message="Are you sure you want to delete {{ $team->code }} — {{ $team->name }}?"
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="bi-people" title="No procurement teams" message="Create a team to assign procurement responsibilities." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($teams->hasPages())
        <div class="px-3 py-2 border-top">{{ $teams->links() }}</div>
    @endif
</div>
@endsection
