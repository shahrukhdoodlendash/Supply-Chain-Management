@extends('layouts.app')

@section('title', 'Branch Demands')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Branch Demands</li>
@endsection

@section('content')
<x-page-header title="Branch Demands" description="Inventory requirements submitted by branches. Drafts are editable; submitted demands await allocation.">
    <x-slot:actions>
        @can('branch_demands.create')
            <a href="{{ route('branch-demands.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> New Demand
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('branch-demands.index') }}" class="row g-2 align-items-center">
            <div class="col-md-3 col-lg-3">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Demand #, period, notes...">
            </div>
            <div class="col-md-2 col-lg-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $b->id)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-lg-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-lg-2">
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm" title="Created from">
            </div>
            <div class="col-md-2 col-lg-2">
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm" title="Created to">
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if (collect($filters)->filter()->isNotEmpty())
                    <a href="{{ route('branch-demands.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Demand #</th>
                    <th>Branch</th>
                    <th>Period</th>
                    <th>Template</th>
                    <th class="text-center">Lines</th>
                    <th>Status</th>
                    <th>Requested By</th>
                    <th>Created</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($demands as $demand)
                    <tr>
                        <td class="fw-semibold">{{ $demand->demand_number }}</td>
                        <td>
                            <div class="fw-medium">{{ $demand->warehouse?->name }}</div>
                            <div class="text-muted small">{{ $demand->warehouse?->code }}</div>
                        </td>
                        <td class="small">{{ $demand->period ?: '—' }}</td>
                        <td class="small text-muted">{{ $demand->demandTemplate?->name ?? '—' }}</td>
                        <td class="text-center">{{ $demand->items_count }}</td>
                        <td><span class="scm-badge scm-badge-{{ $demand->status->value === 'submitted' ? 'primary' : 'neutral' }}">{{ $demand->status->label() }}</span></td>
                        <td class="small">{{ $demand->requester?->name ?? '—' }}</td>
                        <td class="small text-muted">{{ $demand->created_at?->format('d M Y') }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('branch-demands.show', $demand) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @if ($demand->isEditable())
                                @can('branch_demands.edit')
                                    <a href="{{ route('branch-demands.edit', $demand) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                                @endcan
                                @can('branch_demands.submit')
                                    <button type="button" class="btn btn-sm btn-light border text-primary" title="Submit"
                                        data-confirm-action="{{ route('branch-demands.submit', $demand) }}"
                                        data-confirm-method="POST"
                                        data-confirm-title="Submit Demand"
                                        data-confirm-message="Submit {{ $demand->demand_number }} for allocation review? It becomes read-only afterwards."
                                        data-confirm-button="Submit" data-confirm-class="btn-primary"><i class="bi bi-send"></i></button>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-cart" title="No branch demands" message="Create a demand manually or from a template." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($demands->hasPages())
        <div class="px-3 py-2 border-top">{{ $demands->links() }}</div>
    @endif
</div>
@endsection
