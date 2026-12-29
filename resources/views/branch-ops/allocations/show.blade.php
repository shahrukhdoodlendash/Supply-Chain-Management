@extends('layouts.app')

@section('title', 'Allocation '.$allocation->allocation_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('allocations.index') }}" class="text-muted text-decoration-none">Allocation Approvals</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $allocation->allocation_number }}</li>
@endsection

@section('content')
<x-page-header :title="$allocation->allocation_number" :description="'Allocation revision '.$allocation->revision.' for '.$allocation->demand?->demand_number">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ ['draft' => 'neutral', 'pending_approval' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'danger'][$allocation->status->value] ?? 'primary' }} me-2">{{ $allocation->status->label() }}</span>
        @if ($allocation->status === \App\Enums\AllocationStatus::PendingApproval)
            @can('allocations.approve')
                @if ($canApprove)
                    <button type="button" class="btn btn-success btn-sm me-1"
                        data-confirm-action="{{ route('allocations.approve', $allocation) }}"
                        data-confirm-method="POST"
                        data-confirm-title="Approve Allocation"
                        data-confirm-message="Approve {{ $allocation->allocation_number }}? This reserves the listed stock quantities at {{ $allocation->sourceWarehouse?->name }}."
                        data-confirm-button="Approve" data-confirm-class="btn-success"><i class="bi bi-check-lg me-1"></i> Approve</button>
                @endif
            @endcan
            @can('allocations.reject')
                @if ($canReject)
                    <button type="button" class="btn btn-outline-danger btn-sm me-1" data-bs-toggle="modal" data-bs-target="#rejectModal"><i class="bi bi-x-lg me-1"></i> Reject</button>
                @endif
            @endcan
        @endif
        @if ($allocation->isEditable())
            @can('allocations.edit')
                <a href="{{ route('allocations.edit', $allocation) }}" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-pencil me-1"></i> Edit</a>
            @endcan
            @can('allocations.submit')
                <button type="button" class="btn btn-primary btn-sm me-1"
                    data-confirm-action="{{ route('allocations.submit', $allocation) }}"
                    data-confirm-method="POST"
                    data-confirm-title="Submit Allocation"
                    data-confirm-message="Submit {{ $allocation->allocation_number }} for approval? It becomes read-only afterwards."
                    data-confirm-button="Submit" data-confirm-class="btn-primary"><i class="bi bi-send me-1"></i> Submit</button>
            @endcan
            @can('allocations.delete')
                <button type="button" class="btn btn-outline-danger btn-sm"
                    data-confirm-action="{{ route('allocations.destroy', $allocation) }}"
                    data-confirm-method="DELETE"
                    data-confirm-title="Delete Allocation"
                    data-confirm-message="Delete draft allocation {{ $allocation->allocation_number }}? This cannot be undone."
                    data-confirm-button="Delete" data-confirm-class="btn-danger"><i class="bi bi-trash"></i></button>
            @endcan
        @endif
        <a href="{{ route('allocations.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Allocation</h2></div>
            <div class="table-responsive">
                <table class="table scm-table mb-0">
                    <tbody>
                        <tr><th style="width:220px">Demand</th><td><a href="{{ route('branch-demands.show', $allocation->branch_demand_id) }}">{{ $allocation->demand?->demand_number }}</a></td></tr>
                        <tr><th>Branch</th><td>{{ $allocation->demand?->warehouse?->name }} ({{ $allocation->demand?->warehouse?->code }})</td></tr>
                        <tr><th>Demand line</th><td>{{ ($allocation->item ?? $allocation->demandItem?->item)?->sku }} — {{ ($allocation->item ?? $allocation->demandItem?->item)?->name }} · requested {{ rtrim(rtrim(number_format((float) $allocation->demandItem?->requested_quantity, 4, '.', ''), '0'), '.') }} {{ $allocation->unit?->abbreviation }}</td></tr>
                        <tr><th>Source warehouse</th><td>{{ $allocation->sourceWarehouse?->name }} ({{ $allocation->sourceWarehouse?->code }})</td></tr>
                        <tr><th>Allocated qty</th><td class="fw-semibold">{{ rtrim(rtrim(number_format((float) $allocation->allocated_quantity, 4, '.', ''), '0'), '.') }} {{ $allocation->unit?->abbreviation }}</td></tr>
                        <tr><th>Revision</th><td>{{ $allocation->revision }}</td></tr>
                        <tr><th>Created by</th><td>{{ $allocation->creator?->name ?? '—' }} · {{ $allocation->created_at?->format('d M Y H:i') }}</td></tr>
                        @if ($allocation->submitted_at)
                            <tr><th>Submitted</th><td>{{ $allocation->submitter?->name ?? '—' }} · {{ $allocation->submitted_at->format('d M Y H:i') }}</td></tr>
                        @endif
                        @if ($allocation->approved_at)
                            <tr><th>Approved</th><td>{{ $allocation->approver?->name ?? '—' }} · {{ $allocation->approved_at->format('d M Y H:i') }}</td></tr>
                        @endif
                        @if ($allocation->rejected_at)
                            <tr><th>Rejected</th><td>{{ $allocation->rejector?->name ?? '—' }} · {{ $allocation->rejected_at->format('d M Y H:i') }}@if ($allocation->rejection_reason) — {{ $allocation->rejection_reason }}@endif</td></tr>
                        @endif
                        @if ((float) $allocation->reserved_quantity > 0)
                            <tr><th>Reserved</th><td>{{ rtrim(rtrim(number_format((float) $allocation->reserved_quantity, 4, '.', ''), '0'), '.') }} {{ $allocation->unit?->abbreviation }}</td></tr>
                        @endif
                        @if ($allocation->notes)
                            <tr><th>Notes</th><td>{{ $allocation->notes }}</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

        <div class="scm-card">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Stock row breakdown</h2></div>
            <div class="table-responsive">
                <table class="table scm-table mb-0">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Bin</th>
                            <th>Batch</th>
                            <th>Expiry</th>
                            <th class="text-end">Allocated (base)</th>
                            <th class="text-end">Reserved</th>
                            <th class="text-end">Released</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($allocation->lines as $line)
                            <tr>
                                <td class="small">{{ $line->item?->sku ?? '—' }}</td>
                                <td class="small">{{ $line->bin?->code ?? ($line->warehouse_bin_id ? '#'.$line->warehouse_bin_id : '—') }}</td>
                                <td class="small">{{ $line->batch?->batch_number ?? ($line->inventory_batch_id ? '#'.$line->inventory_batch_id : '—') }}</td>
                                <td class="small text-muted">{{ $line->batch?->expires_at?->toDateString() ?? '—' }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->allocated_quantity, 4, '.', ''), '0'), '.') }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->reserved_quantity, 4, '.', ''), '0'), '.') }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->released_quantity, 4, '.', ''), '0'), '.') }}</td>
                                <td><span class="scm-badge scm-badge-neutral">{{ $line->status->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><x-empty-state icon="bi-boxes" title="No stock lines" message="This allocation has no stock row breakdown." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="scm-card">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Activity</h2></div>
            <div class="p-3">
                @forelse ($activity as $log)
                    <div class="mb-3">
                        <div class="small fw-semibold">{{ $log->description }}</div>
                        <div class="text-muted" style="font-size:.75rem">{{ $log->user?->name ?? 'System' }} · {{ $log->created_at?->format('d M Y H:i') }}</div>
                    </div>
                @empty
                    <div class="text-muted small">No activity yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

@if ($canReject ?? false)
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="{{ route('allocations.reject', $allocation) }}">
                @csrf
                <div class="modal-header border-bottom py-2 px-3">
                    <h6 class="modal-title fw-semibold mb-0">Reject {{ $allocation->allocation_number }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-3 py-3">
                    <p class="small text-muted">Rejection is final for this revision — a new allocation revision can be created afterwards. No stock is reserved.</p>
                    <label for="rejectReason" class="form-label small fw-semibold">Reason <span class="text-danger">*</span></label>
                    <textarea name="reason" id="rejectReason" class="form-control" rows="3" maxlength="1000" required placeholder="Why is this allocation being rejected?"></textarea>
                    @error('reason')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="modal-footer border-top py-2 px-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger">Reject Allocation</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection
