@extends('layouts.app')

@section('title', 'Amendment / Cancellation')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Amendment / Cancellation</li>
@endsection

@section('content')
<x-page-header title="Amendment / Cancellation" description="Change requests against submitted branch demands. Approving an amendment or cancellation reconciles stock reservations automatically.">
    <x-slot:actions>
        @can('demand_changes.request')
            <a href="{{ route('demand-changes.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> New Request
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('demand-changes.index') }}" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Request #, demand #...">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="branch_warehouse_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" @selected((string) ($filters['branch_warehouse_id'] ?? '') === (string) $b->id)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if (collect($filters)->filter()->isNotEmpty())
                    <a href="{{ route('demand-changes.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Request #</th>
                    <th>Demand</th>
                    <th>Branch</th>
                    <th>Type</th>
                    <th>Requested By</th>
                    <th>Requested</th>
                    <th>Status</th>
                    <th>Reviewed By</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($requests as $cr)
                    <tr>
                        <td class="fw-semibold">{{ $cr->change_number }}</td>
                        <td>
                            <a href="{{ route('branch-demands.show', $cr->branch_demand_id) }}" class="text-decoration-none">{{ $cr->demand?->demand_number }}</a>
                        </td>
                        <td class="small">{{ $cr->demand?->warehouse?->name ?? '—' }}</td>
                        <td><span class="scm-badge scm-badge-{{ $cr->type === \App\Enums\ChangeRequestType::Cancellation ? 'danger' : 'info' }}">{{ $cr->type->label() }}</span></td>
                        <td class="small">{{ $cr->requester?->name ?? '—' }}</td>
                        <td class="small text-muted">{{ $cr->created_at?->format('d M Y H:i') }}</td>
                        <td><span class="scm-badge scm-badge-{{ ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$cr->status->value] ?? 'neutral' }}">{{ $cr->status->label() }}</span></td>
                        <td class="small text-muted">{{ $cr->reviewer?->name ?? '—' }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('demand-changes.show', $cr) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-pencil-square" title="No change requests" message="Amendment and cancellation requests for submitted demands will appear here." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($requests->hasPages())
        <div class="px-3 py-2 border-top">{{ $requests->links() }}</div>
    @endif
</div>
@endsection
