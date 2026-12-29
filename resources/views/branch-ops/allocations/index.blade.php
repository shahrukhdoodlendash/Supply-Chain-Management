@extends('layouts.app')

@section('title', 'Allocation Approvals')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Allocation Approvals</li>
@endsection

@section('content')
<x-page-header title="Allocation Approvals" description="Draft stock allocations against submitted branch demands. Approval and reservation happen in a later stage.">
    <x-slot:actions>
        @can('allocations.create')
            <a href="{{ route('allocations.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> New Allocation
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('allocations.index') }}" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Allocation #, demand #...">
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
                <select name="source_warehouse_id" class="form-select form-select-sm">
                    <option value="">All Source Warehouses</option>
                    @foreach ($sourceWarehouses as $w)
                        <option value="{{ $w->id }}" @selected((string) ($filters['source_warehouse_id'] ?? '') === (string) $w->id)>{{ $w->name }}</option>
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
                    <a href="{{ route('allocations.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Allocation #</th>
                    <th>Demand</th>
                    <th>Branch</th>
                    <th>Item</th>
                    <th>Source Warehouse</th>
                    <th class="text-end">Qty</th>
                    <th>Rev</th>
                    <th>Status</th>
                    <th>Submitted</th>
                    <th>Created</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($allocations as $allocation)
                    <tr>
                        <td class="fw-semibold">{{ $allocation->allocation_number }}</td>
                        <td>
                            <a href="{{ route('branch-demands.show', $allocation->branch_demand_id) }}" class="text-decoration-none">{{ $allocation->demand?->demand_number }}</a>
                        </td>
                        <td class="small">{{ $allocation->demand?->warehouse?->name ?? '—' }}</td>
                        <td class="small">{{ ($allocation->item ?? $allocation->demandItem?->item)?->sku ?? '—' }}</td>
                        <td class="small">{{ $allocation->sourceWarehouse?->name ?? '—' }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format((float) $allocation->allocated_quantity, 4, '.', ''), '0'), '.') }} {{ $allocation->unit?->abbreviation ?? '' }}</td>
                        <td class="text-center">{{ $allocation->revision }}</td>
                        <td><span class="scm-badge scm-badge-{{ ['draft' => 'neutral', 'pending_approval' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'danger'][$allocation->status->value] ?? 'primary' }}">{{ $allocation->status->label() }}</span></td>
                        <td class="small text-muted">{{ $allocation->submitted_at ? $allocation->submitted_at->format('d M Y') : '—' }}{{ $allocation->submitter ? ' · '.$allocation->submitter->name : '' }}</td>
                        <td class="small text-muted">{{ $allocation->created_at?->format('d M Y') }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('allocations.show', $allocation) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @if ($allocation->isEditable())
                                @can('allocations.edit')
                                    <a href="{{ route('allocations.edit', $allocation) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                                @endcan
                                @can('allocations.submit')
                                    <button type="button" class="btn btn-sm btn-light border text-primary" title="Submit"
                                        data-confirm-action="{{ route('allocations.submit', $allocation) }}"
                                        data-confirm-method="POST"
                                        data-confirm-title="Submit Allocation"
                                        data-confirm-message="Submit {{ $allocation->allocation_number }} for approval? It becomes read-only afterwards."
                                        data-confirm-button="Submit" data-confirm-class="btn-primary"><i class="bi bi-send"></i></button>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11"><x-empty-state icon="bi-diagram-3" title="No allocations" message="Create a draft allocation from a submitted branch demand." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($allocations->hasPages())
        <div class="px-3 py-2 border-top">{{ $allocations->links() }}</div>
    @endif
</div>
@endsection
