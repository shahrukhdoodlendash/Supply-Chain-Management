@extends('layouts.app')

@section('title', 'Verify ' . $ti->ti_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('transfer-in.index') }}" class="text-muted text-decoration-none">Transfer In</a></li>
    <li class="breadcrumb-item"><a href="{{ route('transfer-in.show', $ti) }}" class="text-muted text-decoration-none">{{ $ti->ti_number }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">Verify</li>
@endsection

@section('content')
<x-page-header title="Verify {{ $ti->ti_number }}" description="Review the reconciliation before posting stock to {{ $ti->warehouse->name ?? 'the branch' }}.">
    <x-slot:actions>
        <span class="scm-badge scm-badge-primary">{{ $ti->status->label() }}</span>
        <a href="{{ route('transfer-in.show', $ti) }}" class="btn btn-outline-secondary btn-sm">Details</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card mb-3">
    <div class="p-3 border-bottom"><h2 class="h6 mb-0">Transfer In</h2></div>
    <div class="table-responsive">
        <table class="table scm-table mb-0">
            <tbody>
                <tr><th style="width:220px">TI number</th><td class="fw-semibold">{{ $ti->ti_number }}</td><th>TI date</th><td>{{ $ti->ti_date?->format('d M Y') }}</td></tr>
                <tr><th>Destination branch</th><td>{{ $ti->warehouse->name ?? '—' }}</td><th>Source</th><td>{{ $ti->sourceWarehouse->name ?? ($ti->isManual() ? 'Manual' : '—') }}</td></tr>
                <tr><th>Linked transfer</th><td>{{ $ti->transfer->transfer_number ?? '—' }}{{ $ti->transfer ? ' (' . $ti->transfer->status->label() . ')' : '' }}</td><th>Invoice ref</th><td>{{ $ti->invoice_number ?? '—' }}</td></tr>
                <tr><th>Created by</th><td>{{ $ti->creator->name ?? '—' }} · {{ $ti->created_at->format('d M Y H:i') }}</td><th>Submitted by</th><td>{{ $ti->submitter->name ?? '—' }}{{ $ti->submitted_at ? ' · ' . $ti->submitted_at->format('d M Y H:i') : '' }}</td></tr>
                <tr><th>Notes / reason</th><td colspan="3">{{ $ti->notes ?? '—' }}</td></tr>
            </tbody>
        </table>
    </div>
</div>

<form method="POST" action="{{ route('transfer-in.verify', $ti) }}" id="verifyForm">
    @csrf

    <div class="scm-card mb-3">
        <div class="p-3 border-bottom"><h2 class="h6 mb-0">Receiving lines</h2></div>
        <div class="table-responsive">
            <table class="table scm-table mb-0">
                <thead>
                    <tr>
                        <th>Item</th><th>Batch / expiry</th><th class="text-end">Expected</th>
                        <th class="text-end">Physical</th><th class="text-end">Accepted</th>
                        <th class="text-end">Damaged</th><th class="text-end">Rejected</th>
                        <th class="text-end">Missing</th><th>Bin</th><th>Discrepancy</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ti->items as $line)
                        @php
                            $expired = $line->expires_at && $line->expires_at->lt(now()->startOfDay());
                            $incorrectItem = $line->received_item_id && $line->received_item_id !== $line->item_id;
                            $overReceived = $line->warehouseTransferItem
                                && (float) $line->physical_quantity > $line->warehouseTransferItem->inTransitQuantity() + 0.0001;
                        @endphp
                        <tr class="{{ $expired || $incorrectItem ? 'table-warning' : '' }}">
                            <td>
                                <div class="fw-semibold">{{ $line->item->sku ?? '—' }} — {{ $line->item->name ?? '—' }}</div>
                                <small class="text-muted">{{ $line->unit->abbreviation ?? $line->unit->name ?? '—' }}</small>
                                @if ($incorrectItem)
                                    <div class="small text-danger"><i class="bi bi-exclamation-triangle"></i> Received as {{ $line->receivedItem->sku ?? '?' }} — requires verify override</div>
                                @endif
                                @if ($line->warehouseTransferItem?->batch?->batch_number && $line->batch_number !== $line->warehouseTransferItem->batch->batch_number)
                                    <div class="small text-warning">Batch differs from transfer ({{ $line->warehouseTransferItem->batch->batch_number }})</div>
                                @endif
                            </td>
                            <td>
                                {{ $line->batch_number ?? '—' }}
                                @if ($line->expires_at)
                                    <br><small class="{{ $expired ? 'text-danger fw-semibold' : 'text-muted' }}">exp {{ $line->expires_at->format('d M Y') }}{{ $expired ? ' (expired)' : '' }}</small>
                                @endif
                                @if ($line->manufactured_at)<br><small class="text-muted">mfg {{ $line->manufactured_at->format('d M Y') }}</small>@endif
                            </td>
                            <td class="text-end">{{ number_format((float) $line->expected_quantity, 4, '.', '') }}</td>
                            <td class="text-end">{{ number_format((float) $line->physical_quantity, 4, '.', '') }}</td>
                            <td class="text-end text-success fw-semibold">{{ number_format((float) $line->accepted_quantity, 4, '.', '') }}</td>
                            <td class="text-end">{{ number_format((float) $line->damaged_quantity, 4, '.', '') }}</td>
                            <td class="text-end">{{ number_format((float) $line->rejected_quantity, 4, '.', '') }}</td>
                            <td class="text-end">{{ number_format((float) $line->missing_quantity, 4, '.', '') }}</td>
                            <td>{{ $line->bin?->fullCode() ?? 'Unlocated' }}</td>
                            <td class="small">{{ $line->discrepancy_note ?? '—' }}</td>
                        </tr>
                        @if ($overReceived)
                            <tr class="table-light">
                                <td colspan="10" class="py-2">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i> Over-receipt on line {{ $loop->iteration }}</span>
                                        @if ($canOverReceive)
                                            <input type="text" name="over_receive_reasons[{{ $line->id }}]" class="form-control form-control-sm" style="max-width:420px" placeholder="Mandatory over-receipt reason…" required>
                                        @else
                                            <span class="text-danger small">Over-receipt requires the <code>transfer_in.over_receive</code> permission.</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endif
                        @if ($expired && (float) $line->accepted_quantity > 0)
                            <tr class="table-light">
                                <td colspan="10" class="py-2">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="badge bg-danger text-white"><i class="bi bi-exclamation-triangle"></i> Expired batch on line {{ $loop->iteration }}</span>
                                        @if ($canReceiveExpired)
                                            <input type="text" name="expiry_exception_reasons[{{ $line->id }}]" class="form-control form-control-sm" style="max-width:420px" placeholder="Mandatory expiry exception reason…" required>
                                        @else
                                            <span class="text-danger small">Expired receipt requires the <code>transfer_in.receive_expired</code> permission.</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
                @php
                    $totals = $ti->items->reduce(fn ($c, $l) => [
                        'expected' => $c['expected'] + (float) $l->expected_quantity,
                        'physical' => $c['physical'] + (float) $l->physical_quantity,
                        'accepted' => $c['accepted'] + (float) $l->accepted_quantity,
                        'damaged' => $c['damaged'] + (float) $l->damaged_quantity,
                        'rejected' => $c['rejected'] + (float) $l->rejected_quantity,
                        'missing' => $c['missing'] + (float) $l->missing_quantity,
                    ], ['expected' => 0, 'physical' => 0, 'accepted' => 0, 'damaged' => 0, 'rejected' => 0, 'missing' => 0]);
                @endphp
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="2">Totals ({{ $ti->items->count() }} lines)</td>
                        <td class="text-end">{{ number_format($totals['expected'], 4, '.', '') }}</td>
                        <td class="text-end">{{ number_format($totals['physical'], 4, '.', '') }}</td>
                        <td class="text-end text-success">{{ number_format($totals['accepted'], 4, '.', '') }}</td>
                        <td class="text-end">{{ number_format($totals['damaged'], 4, '.', '') }}</td>
                        <td class="text-end">{{ number_format($totals['rejected'], 4, '.', '') }}</td>
                        <td class="text-end">{{ number_format($totals['missing'], 4, '.', '') }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    @if ($expiredCount = $ti->items->filter(fn ($l) => $l->expires_at && $l->expires_at->lt(now()->startOfDay()))->count())
        <div class="alert alert-warning small">
            <i class="bi bi-exclamation-triangle"></i>
            {{ $expiredCount }} line(s) contain expired batches. Acceptance is blocked unless the verifier holds <code>transfer_in.receive_expired</code> and provides an expiry exception reason.
            {{ $canReceiveExpired ? '' : 'You do not have the receive_expired permission.' }}
        </div>
    @endif
    @if ($ti->items->contains(fn ($l) => $l->received_item_id && $l->received_item_id !== $l->item_id))
        <div class="alert alert-warning small">
            <i class="bi bi-exclamation-triangle"></i>
            Incorrect-item discrepancies are recorded. Verification requires <code>transfer_in.verify_override</code>.
            {{ $canOverride ? '' : 'You do not have the override permission.' }}
        </div>
    @endif

    <div class="d-flex justify-content-between">
        <a href="{{ route('transfer-in.show', $ti) }}" class="btn btn-outline-secondary">Back</a>
        <div>
            <button type="button" class="btn btn-outline-danger me-2" data-confirm-action="{{ route('transfer-in.cancel', $ti) }}" data-confirm-method="POST" data-confirm-title="Cancel TI" data-confirm-message="Cancel {{ $ti->ti_number }}? This cannot be undone." data-confirm-button="Cancel TI" data-confirm-class="btn-danger">Cancel TI</button>
            <button type="submit" class="btn btn-success" id="verifyBtn">Verify &amp; post stock</button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.getElementById('verifyBtn').addEventListener('click', function (e) {
    e.preventDefault();
    const accepted = @json($totals['accepted'] ?? 0);
    const lines = {{ $ti->items->count() }};
    if (!window.confirm(`Verify ${lines} line(s) and post ${Number(accepted).toLocaleString()} accepted units to {{ $ti->warehouse->name ?? 'the branch' }}?`)) {
        return;
    }
    document.getElementById('verifyForm').submit();
});
</script>
@endpush
