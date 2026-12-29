@extends('layouts.app')

@section('title', $dispute->dispute_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('stock-disputes.index') }}" class="text-muted text-decoration-none">Stock Disputes</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $dispute->dispute_number }}</li>
@endsection

@section('content')
@php
    $badge = match ($dispute->status->value) {
        'open' => 'primary', 'investigating' => 'warning', 'awaiting_response' => 'neutral',
        'resolved' => 'success', 'closed' => 'danger', default => 'neutral',
    };
    $priBadge = match ($dispute->priority->value) { 'urgent' => 'danger', 'high' => 'warning', 'low' => 'neutral', default => 'primary' };
    $line = $dispute->transferInItem;
    $ti = $dispute->transferIn;
    $terminal = $dispute->isTerminal();
@endphp
<x-page-header title="{{ $dispute->dispute_number }}" description="{{ $dispute->type->label() }} · {{ $dispute->warehouse->name ?? '—' }}">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ $badge }}">{{ $dispute->status->label() }}</span>
        <span class="scm-badge scm-badge-{{ $priBadge }}">{{ $dispute->priority->label() }} priority</span>
        @if (! $terminal && $canClose)
            <button type="button" class="btn btn-outline-danger btn-sm"
                data-confirm-action="{{ route('stock-disputes.close', $dispute) }}" data-confirm-method="POST"
                data-confirm-title="Close dispute" data-confirm-message="Close {{ $dispute->dispute_number }}? This is terminal."
                data-confirm-button="Close" data-confirm-class="btn-danger">Close</button>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        {{-- Discrepancy line --}}
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Discrepancy</h2></div>
            <div class="p-3">
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="small text-muted">Transfer In</div>
                        <a href="{{ route('transfer-in.show', $ti) }}" class="fw-semibold text-decoration-none">{{ $ti->ti_number ?? '—' }}</a>
                        <div class="small text-muted">{{ $ti?->warehouse->name ?? '' }} · {{ $ti?->ti_date?->format('d M Y') }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-muted">Warehouse transfer</div>
                        <div>{{ $dispute->warehouseTransfer->transfer_number ?? '—' }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-muted">Item</div>
                        <div>{{ $dispute->item->sku ?? '—' }} — {{ $dispute->item->name ?? '—' }}</div>
                        @if ($line?->received_item_id && $line->received_item_id !== $line->item_id)
                            <div class="small text-danger">Received as {{ $line->receivedItem?->sku ?? '?' }}</div>
                        @endif
                    </div>
                </div>
                @if ($line)
                    <div class="table-responsive mt-3">
                        <table class="table table-sm scm-table mb-0">
                            <thead><tr><th>Expected</th><th class="text-end">Physical</th><th class="text-end">Accepted</th><th class="text-end">Damaged</th><th class="text-end">Rejected</th><th class="text-end">Missing</th><th>Batch</th></tr></thead>
                            <tbody><tr>
                                <td class="text-end">{{ number_format((float) $line->expected_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->physical_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->accepted_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->damaged_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->rejected_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->missing_quantity, 4, '.', '') }}</td>
                                <td>{{ $line->batch_number ?? '—' }}{{ $line->expires_at ? ' · exp ' . $line->expires_at->format('d M Y') : '' }}</td>
                            </tr></tbody>
                        </table>
                    </div>
                @endif
                <div class="mt-3">
                    <div class="small text-muted">Claimed quantity</div>
                    <div class="fw-semibold">{{ number_format((float) $dispute->claimed_quantity, 4, '.', '') }}</div>
                    <div class="small text-muted mt-2">Description</div>
                    <div class="small">{{ $dispute->description }}</div>
                </div>
            </div>
        </div>

        {{-- Resolution --}}
        @if ($dispute->resolution_type)
            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Resolution</h2></div>
                <div class="p-3">
                    <div class="mb-2"><span class="scm-badge scm-badge-success">{{ $dispute->resolution_type->label() }}</span></div>
                    <div class="small">{{ $dispute->resolution_notes }}</div>
                    <div class="text-muted small mt-2">{{ $dispute->resolver->name ?? '—' }} · {{ $dispute->resolved_at?->format('d M Y H:i') }}</div>
                </div>
            </div>
        @endif

        {{-- Notes --}}
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Investigation notes</h2></div>
            <div class="p-3">
                @forelse ($dispute->notes as $note)
                    <div class="d-flex gap-2 mb-3">
                        <i class="bi bi-person-circle text-muted"></i>
                        <div>
                            <div class="small">{{ $note->note }}</div>
                            <div class="text-muted" style="font-size:.75rem">{{ $note->user->name ?? 'System' }} · {{ $note->created_at->format('d M Y H:i') }}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">No notes yet.</p>
                @endforelse
                @if (! $terminal && $canEdit)
                    <form method="POST" action="{{ route('stock-disputes.notes.store', $dispute) }}" class="mt-3">
                        @csrf
                        <div class="input-group">
                            <input type="text" name="note" class="form-control form-control-sm" placeholder="Add an investigation note…" required maxlength="5000">
                            <button class="btn btn-sm btn-outline-primary" type="submit">Add note</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        {{-- Attachments --}}
        <div class="mb-3">
            @include('branch-ops.partials.attachments', ['attachable' => $dispute, 'parentSlug' => 'stock-dispute', 'canUpload' => $canUpload && ! $terminal])
        </div>
    </div>

    <div class="col-lg-4">
        {{-- Details --}}
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Details</h2></div>
            <div class="p-3">
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Status</dt><dd class="col-7">{{ $dispute->status->label() }}</dd>
                    <dt class="col-5 text-muted">Priority</dt><dd class="col-7">{{ $dispute->priority->label() }}</dd>
                    <dt class="col-5 text-muted">Claimed by</dt><dd class="col-7">{{ $dispute->claimant->name ?? '—' }} · {{ $dispute->created_at->format('d M Y') }}</dd>
                    <dt class="col-5 text-muted">Assigned to</dt><dd class="col-7">{{ $dispute->assignee->name ?? 'Unassigned' }}</dd>
                </dl>
            </div>
        </div>

        {{-- Assignment --}}
        @if (! $terminal && $canAssign)
            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Assignment</h2></div>
                <form method="POST" action="{{ route('stock-disputes.assign', $dispute) }}" class="p-3">
                    @csrf
                    <select name="assigned_to" class="form-select form-select-sm mb-2">
                        <option value="">Unassigned</option>
                        @foreach ($assignees as $u)<option value="{{ $u->id }}" @selected($dispute->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach
                    </select>
                    <button class="btn btn-sm btn-outline-primary w-100" type="submit">Save assignment</button>
                </form>
            </div>
        @endif

        {{-- Priority --}}
        @if (! $terminal && $canEdit)
            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Priority</h2></div>
                <form method="POST" action="{{ route('stock-disputes.priority', $dispute) }}" class="p-3">
                    @csrf
                    <select name="priority" class="form-select form-select-sm mb-2">
                        @foreach ($priorities as $v => $l)<option value="{{ $v }}" @selected($dispute->priority->value === $v)>{{ $l }}</option>@endforeach
                    </select>
                    <button class="btn btn-sm btn-outline-primary w-100" type="submit">Update priority</button>
                </form>
            </div>
        @endif

        {{-- Status transitions --}}
        @if (! $terminal && $canEdit)
            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Investigation</h2></div>
                <form method="POST" action="{{ route('stock-disputes.status', $dispute) }}" class="p-3">
                    @csrf
                    <select name="status" class="form-select form-select-sm mb-2">
                        @foreach ($dispute->status->allowedTransitions() as $next)
                            @if (! in_array($next->value, ['resolved', 'closed'], true))
                                <option value="{{ $next->value }}">Move to {{ $next->label() }}</option>
                            @endif
                        @endforeach
                    </select>
                    <input type="text" name="note" class="form-control form-control-sm mb-2" placeholder="Optional note…" maxlength="5000">
                    <button class="btn btn-sm btn-outline-primary w-100" type="submit">Update status</button>
                </form>
            </div>
        @endif

        {{-- Resolve --}}
        @if (! $terminal && ! in_array($dispute->status->value, ['resolved'], true) && $canResolve)
            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Resolve</h2></div>
                <form method="POST" action="{{ route('stock-disputes.resolve', $dispute) }}" class="p-3">
                    @csrf
                    <select name="resolution_type" class="form-select form-select-sm mb-2" required>
                        <option value="">Resolution…</option>
                        @foreach ($resolutions as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                    <textarea name="resolution_notes" class="form-control form-control-sm mb-2" rows="3" required maxlength="5000" placeholder="Resolution notes (required)…"></textarea>
                    <button class="btn btn-sm btn-success w-100" type="submit">Resolve dispute</button>
                </form>
            </div>
        @endif

        {{-- Activity --}}
        <div class="scm-card">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Activity</h2></div>
            <div class="p-3">
                @forelse ($dispute->activityLogs as $log)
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
</div>
@endsection
