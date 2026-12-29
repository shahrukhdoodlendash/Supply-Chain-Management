@extends('layouts.app')

@section('title', 'Change Request '.$changeRequest->change_number)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('demand-changes.index') }}" class="text-muted text-decoration-none">Amendment / Cancellation</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $changeRequest->change_number }}</li>
@endsection

@section('content')
@php
    $original = $changeRequest->original_payload ?? [];
    $proposed = $changeRequest->proposed_payload;
    $origLines = collect($original['lines'] ?? [])->keyBy('id');
    $badge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$changeRequest->status->value] ?? 'neutral';
@endphp

<x-page-header :title="$changeRequest->change_number" :description="$changeRequest->type->label().' request for demand '.$changeRequest->demand?->demand_number">
    <x-slot:actions>
        <a href="{{ route('branch-demands.show', $changeRequest->branch_demand_id) }}" class="btn btn-sm btn-outline-secondary">View Demand</a>
        <span class="scm-badge scm-badge-{{ $badge }} align-middle">{{ $changeRequest->status->label() }}</span>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        {{-- Summary --}}
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h6 class="mb-0">Request Details</h6></div>
            <div class="p-3">
                <div class="row small">
                    <div class="col-md-4"><span class="text-muted">Demand:</span> <a href="{{ route('branch-demands.show', $changeRequest->branch_demand_id) }}">{{ $changeRequest->demand?->demand_number }}</a></div>
                    <div class="col-md-4"><span class="text-muted">Branch:</span> {{ $changeRequest->demand?->warehouse?->name ?? '—' }}</div>
                    <div class="col-md-4"><span class="text-muted">Type:</span> {{ $changeRequest->type->label() }}</div>
                    <div class="col-md-4 mt-1"><span class="text-muted">Requested by:</span> {{ $changeRequest->requester?->name ?? '—' }} · {{ $changeRequest->created_at?->format('d M Y H:i') }}</div>
                    <div class="col-md-8 mt-1"><span class="text-muted">Reason:</span> {{ $changeRequest->reason }}</div>
                    @if ($changeRequest->reviewer)
                        <div class="col-12 mt-1">
                            <span class="text-muted">Reviewed by:</span> {{ $changeRequest->reviewer->name }} · {{ $changeRequest->reviewed_at?->format('d M Y H:i') }}
                            @if ($changeRequest->review_notes) — <em>{{ $changeRequest->review_notes }}</em> @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Snapshot comparison --}}
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h6 class="mb-0">{{ $changeRequest->type === \App\Enums\ChangeRequestType::Cancellation ? 'Demand at Request Time' : 'Before / After Comparison' }}</h6></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Unit</th>
                            <th class="text-end">Qty (before)</th>
                            <th class="text-end">Qty (after)</th>
                            <th>Required Date</th>
                            <th>Change</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (($proposed['lines'] ?? $original['lines'] ?? []) as $line)
                            @php
                                $lineId = $line['id'] ?? null;
                                $before = $lineId !== null ? ($origLines[$lineId] ?? null) : null;
                                $isNew = $lineId === null || $before === null;
                            @endphp
                            <tr class="{{ $before && ((string) ($before['requested_quantity'] ?? '') !== (string) ($line['requested_quantity'] ?? '')) ? 'table-warning' : '' }}">
                                <td class="small">{{ $line['item'] ?? '—' }}@if ($isNew) <span class="scm-badge scm-badge-info">new</span>@endif</td>
                                <td class="small">{{ $line['unit'] ?? '—' }}</td>
                                <td class="text-end small">{{ $before['requested_quantity'] ?? '—' }}</td>
                                <td class="text-end small fw-semibold">{{ $line['requested_quantity'] ?? '—' }}</td>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($line['required_date'] ?? $before['required_date'] ?? null)?->format('d M Y') ?? '—' }}</td>
                                <td class="small">
                                    @if ($isNew) Added
                                    @elseif ($before && ($before['item_id'] ?? null) != ($line['item_id'] ?? null)) Item changed
                                    @elseif ($before && ($before['unit_id'] ?? null) != ($line['unit_id'] ?? null)) Unit changed
                                    @elseif ($before && (string) $before['requested_quantity'] !== (string) $line['requested_quantity']) Qty {{ (float) $line['requested_quantity'] <=> (float) $before['requested_quantity'] > 0 ? 'increased' : 'decreased' }}
                                    @elseif ($before && ($before['required_date'] ?? null) !== ($line['required_date'] ?? null)) Date changed
                                    @elseif ($before && ($before['notes'] ?? null) !== ($line['notes'] ?? null)) Notes changed
                                    @else No change @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty-state icon="bi-file-earmark" title="No lines" message="—" /></td></tr>
                        @endforelse
                        @if ($changeRequest->type === \App\Enums\ChangeRequestType::Amendment)
                            @foreach ($origLines as $oid => $orig)
                                @if (! collect($proposed['lines'] ?? [])->contains('id', $oid))
                                    <tr class="table-danger">
                                        <td class="small text-decoration-line-through">{{ $orig['item'] ?? '—' }}</td>
                                        <td class="small">{{ $orig['unit'] ?? '—' }}</td>
                                        <td class="text-end small">{{ $orig['requested_quantity'] }}</td>
                                        <td class="text-end small">0</td>
                                        <td class="small">{{ \Illuminate\Support\Carbon::parse($orig['required_date'] ?? null)?->format('d M Y') }}</td>
                                        <td class="small"><span class="scm-badge scm-badge-danger">removed</span></td>
                                    </tr>
                                @endif
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Affected allocations / reservation impact --}}
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Affected Allocations &amp; Reservations</h6>
                <span class="small text-muted">Backend recalculates all releases on approval</span>
            </div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Allocation #</th>
                            <th>Item</th>
                            <th>Source Warehouse</th>
                            <th class="text-end">Allocated</th>
                            <th class="text-end">Reserved</th>
                            <th class="text-end">Released</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($allocations as $a)
                            <tr>
                                <td class="fw-semibold small"><a href="{{ route('allocations.show', $a) }}" class="text-decoration-none">{{ $a->allocation_number }}</a></td>
                                <td class="small">{{ ($a->item ?? $a->demandItem?->item)?->sku ?? '—' }}</td>
                                <td class="small">{{ $a->sourceWarehouse?->name ?? '—' }}</td>
                                <td class="text-end small">{{ rtrim(rtrim(number_format((float) $a->allocated_quantity, 4, '.', ''), '0'), '.') }} {{ $a->unit?->abbreviation ?? '' }}</td>
                                <td class="text-end small">{{ rtrim(rtrim(number_format((float) $a->reserved_quantity, 4, '.', ''), '0'), '.') }}</td>
                                <td class="text-end small">{{ rtrim(rtrim(number_format((float) $a->released_quantity, 4, '.', ''), '0'), '.') }}</td>
                                <td><span class="scm-badge scm-badge-{{ ['draft' => 'neutral', 'pending_approval' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'danger', 'partially_fulfilled' => 'info', 'fulfilled' => 'success'][$a->status->value] ?? 'primary' }}">{{ $a->status->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><x-empty-state icon="bi-box-seam" title="No allocations" message="This demand has no allocations — approval will not move any stock." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        @if ($canReview)
            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h6 class="mb-0">Review</h6></div>
                <div class="p-3">
                    @can('demand_changes.approve')
                        <form method="POST" action="{{ route('demand-changes.approve', $changeRequest) }}" onsubmit="return confirm('Approve {{ $changeRequest->change_number }}? {{ $changeRequest->type === \App\Enums\ChangeRequestType::Cancellation ? 'This cancels the demand and releases all reservations.' : 'This applies the proposed demand and reconciles reservations.' }}')">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label small mb-1">Review notes (optional)</label>
                                <input type="text" name="review_notes" class="form-control form-control-sm" maxlength="1000">
                            </div>
                            <button type="submit" class="btn btn-sm btn-success w-100 mb-2"><i class="bi bi-check-lg me-1"></i> Approve</button>
                        </form>
                    @endcan
                    @can('demand_changes.reject')
                        <form method="POST" action="{{ route('demand-changes.reject', $changeRequest) }}" class="mt-2">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label small mb-1">Rejection reason (optional)</label>
                                <input type="text" name="review_notes" class="form-control form-control-sm" maxlength="1000">
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-x-lg me-1"></i> Reject</button>
                        </form>
                    @endcan
                </div>
            </div>
        @endif

        <div class="scm-card">
            <div class="p-3 border-bottom"><h6 class="mb-0">Activity</h6></div>
            <ul class="list-group list-group-flush">
                @forelse ($changeRequest->activityLogs as $log)
                    <li class="list-group-item px-3 py-2 small">
                        <div class="fw-semibold">{{ $log->action }}</div>
                        <div class="text-muted">{{ $log->created_at?->format('d M Y H:i') }}{{ $log->user ? ' · '.$log->user->name : '' }}</div>
                    </li>
                @empty
                    <li class="list-group-item px-3 py-2 small text-muted">No activity recorded.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
