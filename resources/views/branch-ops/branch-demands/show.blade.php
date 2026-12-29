@extends('layouts.app')

@section('title', 'Demand '.$demand->demand_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('branch-demands.index') }}" class="text-muted text-decoration-none">Branch Demands</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $demand->demand_number }}</li>
@endsection

@section('content')
<x-page-header :title="'Demand '.$demand->demand_number" :description="$demand->isEditable() ? 'Draft — editable until submitted.' : 'Submitted — read-only pending allocation.'">
    <x-slot:actions>
        <a href="{{ route('branch-demands.index') }}" class="btn btn-outline-secondary btn-sm">Back to list</a>
        @if ($canEdit)
            <a href="{{ route('branch-demands.edit', $demand) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endif
        @if ($canSubmit)
            <button type="button" class="btn btn-primary btn-sm"
                data-confirm-action="{{ route('branch-demands.submit', $demand) }}"
                data-confirm-method="POST"
                data-confirm-title="Submit Demand"
                data-confirm-message="Submit {{ $demand->demand_number }} for allocation review? It becomes read-only afterwards."
                data-confirm-button="Submit" data-confirm-class="btn-primary"><i class="bi bi-send me-1"></i> Submit</button>
        @endif
        @if ($canDelete)
            <button type="button" class="btn btn-outline-danger btn-sm"
                data-confirm-action="{{ route('branch-demands.destroy', $demand) }}"
                data-confirm-title="Delete Draft Demand"
                data-confirm-message="Delete draft {{ $demand->demand_number }}? This cannot be undone."
                data-confirm-button="Delete"><i class="bi bi-trash me-1"></i> Delete</button>
        @endif
        @if ($demand->status->value === 'submitted')
            @can('demand_changes.request')
                <a href="{{ route('demand-changes.create', ['demand_id' => $demand->id, 'type' => 'amendment']) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil-square me-1"></i> Request Amendment</a>
                <a href="{{ route('demand-changes.create', ['demand_id' => $demand->id, 'type' => 'cancellation']) }}" class="btn btn-outline-danger btn-sm"><i class="bi bi-x-octagon me-1"></i> Request Cancellation</a>
            @endcan
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Demand lines</h2></div>
            <div class="table-responsive">
                <table class="table scm-table mb-0">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Unit</th>
                            <th class="text-end">Requested qty</th>
                            <th>Required by</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($demand->items as $line)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $line->item?->name }}</div>
                                    <div class="text-muted small">{{ $line->item?->sku }}</div>
                                </td>
                                <td>{{ $line->unit?->abbreviation ?? $line->unit?->name ?? '—' }}</td>
                                <td class="text-end fw-semibold">{{ rtrim(rtrim((string) $line->requested_quantity, '0'), '.') }}</td>
                                <td class="small">{{ $line->required_date?->format('d M Y') ?? '—' }}</td>
                                <td class="small text-muted">{{ $line->notes ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty-state icon="bi-cart-x" title="No lines" message="This demand has no item lines." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="scm-card">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Activity</h2></div>
            <div class="p-3">
                @forelse ($activity as $log)
                    <div class="d-flex gap-2 mb-2">
                        <i class="bi bi-dot"></i>
                        <div class="small">
                            <div>{{ $log->description }}</div>
                            <div class="text-muted">{{ $log->user->name ?? 'System' }} · {{ $log->created_at->format('d M Y H:i') }}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">No activity recorded yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Details</h2></div>
            <div class="p-3">
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Demand #</dt><dd class="col-7 fw-semibold">{{ $demand->demand_number }}</dd>
                    <dt class="col-5 text-muted">Branch</dt><dd class="col-7">{{ $demand->warehouse?->name }} ({{ $demand->warehouse?->code }})</dd>
                    <dt class="col-5 text-muted">Status</dt><dd class="col-7"><span class="scm-badge scm-badge-{{ ['submitted' => 'primary', 'cancelled' => 'danger'][$demand->status->value] ?? 'neutral' }}">{{ $demand->status->label() }}</span></dd>
                    <dt class="col-5 text-muted">Period</dt><dd class="col-7">{{ $demand->period ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Template</dt><dd class="col-7">{{ $demand->demandTemplate?->name ?? '—' }}{{ $demand->demandTemplate?->trashed() ? ' (deleted)' : '' }}</dd>
                    <dt class="col-5 text-muted">Requested by</dt><dd class="col-7">{{ $demand->requester->name ?? '—' }} · {{ $demand->created_at->format('d M Y') }}</dd>
                    <dt class="col-5 text-muted">Submitted</dt><dd class="col-7">{{ $demand->submitter->name ?? '—' }}{{ $demand->submitted_at ? ' · '.$demand->submitted_at->format('d M Y H:i') : '' }}</dd>
                    <dt class="col-5 text-muted">Notes</dt><dd class="col-7">{{ $demand->notes ?? '—' }}</dd>
                </dl>
            </div>
        </div>

        @if (! $demand->isEditable())
            <div class="alert alert-info small py-2">
                <i class="bi bi-lock me-1"></i> This demand is submitted and read-only. Amendments and cancellations will be handled by a dedicated workflow.
            </div>
        @endif
    </div>
</div>
@endsection
