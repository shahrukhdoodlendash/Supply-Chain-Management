@extends('layouts.app')

@section('title', $ti->ti_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('transfer-in.index') }}" class="text-muted text-decoration-none">Transfer In</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $ti->ti_number }}</li>
@endsection

@section('content')
@php
    $badge = match ($ti->status->value) { 'verified' => 'success', 'cancelled' => 'danger', 'submitted' => 'primary', default => 'neutral' };
@endphp
<x-page-header title="{{ $ti->ti_number }}" description="{{ $ti->warehouse->name ?? '—' }}{{ $ti->transfer ? ' · Transfer ' . $ti->transfer->transfer_number : ' · Manual receipt' }}">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ $badge }}">{{ $ti->status->label() }}</span>
        @if ($ti->isEditable() && auth()->user()->can('transfer_in.receive'))
            <a href="{{ route('transfer-in.edit', $ti) }}" class="btn btn-primary btn-sm">Receive</a>
        @endif
        @if ($ti->status->value === 'submitted' && auth()->user()->can('transfer_in.verify'))
            <a href="{{ route('transfer-in.verify-form', $ti) }}" class="btn btn-success btn-sm">Verify</a>
        @endif
        @if (in_array($ti->status->value, ['draft', 'submitted']) && auth()->user()->can('transfer_in.cancel'))
            <button type="button" class="btn btn-outline-danger btn-sm"
                data-confirm-action="{{ route('transfer-in.cancel', $ti) }}" data-confirm-method="POST"
                data-confirm-title="Cancel TI" data-confirm-message="Cancel {{ $ti->ti_number }}? This cannot be undone."
                data-confirm-button="Cancel TI" data-confirm-class="btn-danger">Cancel</button>
        @endif
        @if ($ti->isEditable() && auth()->user()->can('transfer_in.create'))
            <button type="button" class="btn btn-outline-danger btn-sm"
                data-confirm-action="{{ route('transfer-in.destroy', $ti) }}" data-confirm-method="DELETE"
                data-confirm-title="Delete draft" data-confirm-message="Delete draft {{ $ti->ti_number }} and all its lines?"
                data-confirm-button="Delete" data-confirm-class="btn-danger">Delete draft</button>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Receiving lines</h2></div>
            <div class="table-responsive">
                <table class="table scm-table mb-0">
                    <thead>
                        <tr>
                            <th>Item</th><th>Batch / expiry</th><th class="text-end">Expected</th>
                            <th class="text-end">Physical</th><th class="text-end">Accepted</th>
                            <th class="text-end">Damaged</th><th class="text-end">Rejected</th>
                            <th class="text-end">Missing</th><th>Bin</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($ti->items as $line)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $line->item->sku ?? '—' }} — {{ $line->item->name ?? '—' }}</div>
                                    <small class="text-muted">{{ $line->unit->abbreviation ?? $line->unit->name ?? '—' }}</small>
                                    @if ($line->received_item_id && $line->received_item_id !== $line->item_id)
                                        <div class="small text-danger">Received as {{ $line->receivedItem->sku ?? '?' }}</div>
                                    @endif
                                    @if ($line->over_received)
                                        <div class="small text-warning"><i class="bi bi-exclamation-triangle"></i> Over-received{{ $line->over_receive_reason ? ': ' . $line->over_receive_reason : '' }}</div>
                                    @endif
                                </td>
                                <td>
                                    {{ $line->batch_number ?? '—' }}
                                    @if ($line->expires_at)<br><small class="text-muted">exp {{ $line->expires_at->format('d M Y') }}{{ $line->expires_at->isPast() ? ' (expired)' : '' }}</small>@endif
                                    @if ($line->manufactured_at)<br><small class="text-muted">mfg {{ $line->manufactured_at->format('d M Y') }}</small>@endif
                                </td>
                                <td class="text-end">{{ $line->expected_quantity !== null ? number_format((float) $line->expected_quantity, 4, '.', '') : '—' }}</td>
                                <td class="text-end">{{ number_format((float) $line->physical_quantity, 4, '.', '') }}</td>
                                <td class="text-end text-success fw-semibold">{{ number_format((float) $line->accepted_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->damaged_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->rejected_quantity, 4, '.', '') }}</td>
                                <td class="text-end">{{ number_format((float) $line->missing_quantity, 4, '.', '') }}</td>
                                <td>{{ $line->bin?->fullCode() ?? 'Unlocated' }}{{ $line->discrepancy_note ? '<br><small class="text-muted">' . $line->discrepancy_note . '</small>' : '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9"><x-empty-state icon="bi-box-seam" title="No receiving lines" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{-- Dispute candidates (verified TIs only) --}}
        @if ($ti->status->value === 'verified' && ! empty($disputeCandidates))
            <div class="scm-card mb-3">
                <div class="p-3 border-bottom"><h2 class="h6 mb-0">Discrepancy candidates</h2></div>
                <div class="p-3">
                    <p class="text-muted small">These lines recorded discrepancies at verification. Raise a stock dispute to open an investigation — disputes never change stock.</p>
                    @foreach ($ti->items as $line)
                        @if (isset($disputeCandidates[$line->id]))
                            <div class="border rounded p-2 mb-2">
                                <div class="small fw-semibold">{{ $line->item->sku ?? '—' }} — {{ $line->item->name ?? '—' }}</div>
                                <div class="d-flex flex-wrap gap-2 mt-1">
                                    @foreach ($disputeCandidates[$line->id]['candidates'] as $c)
                                        @php $already = isset($disputeCandidates[$line->id]['existing'][$c['type']]); @endphp
                                        @if ($canDispute && ! $already)
                                            <a href="{{ route('stock-disputes.create', ['transfer_in_item_id' => $line->id, 'type' => $c['type']]) }}" class="btn btn-outline-warning btn-sm">
                                                <i class="bi bi-exclamation-diamond"></i> {{ $c['label'] }} ({{ number_format($c['quantity'], 4, '.', '') }})
                                            </a>
                                        @else
                                            <span class="btn btn-outline-secondary btn-sm disabled">{{ $c['label'] }} ({{ number_format($c['quantity'], 4, '.', '') }}){{ $already ? ' — disputed' : '' }}</span>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="scm-card mb-3">
            <div class="p-3 border-bottom"><h2 class="h6 mb-0">Details</h2></div>
            <div class="p-3">
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">TI date</dt><dd class="col-7">{{ $ti->ti_date?->format('d M Y') ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Destination</dt><dd class="col-7">{{ $ti->warehouse->name ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Source</dt><dd class="col-7">{{ $ti->sourceWarehouse->name ?? ($ti->isManual() ? 'Manual' : '—') }}</dd>
                    <dt class="col-5 text-muted">Transfer</dt><dd class="col-7">{{ $ti->transfer->transfer_number ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Invoice ref</dt><dd class="col-7">{{ $ti->invoice_number ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Created</dt><dd class="col-7">{{ $ti->creator->name ?? '—' }} · {{ $ti->created_at->format('d M Y H:i') }}</dd>
                    <dt class="col-5 text-muted">Submitted</dt><dd class="col-7">{{ $ti->submitter->name ?? '—' }}{{ $ti->submitted_at ? ' · ' . $ti->submitted_at->format('d M Y H:i') : '' }}</dd>
                    <dt class="col-5 text-muted">Verified</dt><dd class="col-7">{{ $ti->verifier->name ?? '—' }}{{ $ti->verified_at ? ' · ' . $ti->verified_at->format('d M Y H:i') : '' }}</dd>
                    <dt class="col-5 text-muted">Cancelled</dt><dd class="col-7">{{ $ti->canceller->name ?? '—' }}{{ $ti->cancelled_at ? ' · ' . $ti->cancelled_at->format('d M Y H:i') : '' }}</dd>
                    <dt class="col-5 text-muted">Notes</dt><dd class="col-7">{{ $ti->notes ?? '—' }}</dd>
                </dl>
            </div>
        </div>

        <div class="mb-3">
            @include('branch-ops.partials.attachments', ['attachable' => $ti, 'parentSlug' => 'transfer-in', 'canUpload' => $canUploadAttachment ?? false])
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
</div>
@endsection
