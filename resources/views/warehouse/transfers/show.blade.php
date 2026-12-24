@extends('layouts.app')

@section('title', 'Transfer '.$transfer->transfer_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.transfers.index') }}" class="text-decoration-none">Transfers</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $transfer->transfer_number }}</li>
@endsection

@section('content')
@php $st = $transfer->status->value; @endphp
<x-page-header :title="$transfer->transfer_number" :description="$transfer->sourceWarehouse->name.' → '.$transfer->destinationWarehouse->name">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ match($st) { 'received' => 'success', 'cancelled' => 'danger', 'draft','submitted','approved' => 'neutral', 'dispatched','in_transit','partially_received' => 'primary', default => 'warning' } }}">{{ $transfer->status->label() }}</span>

        @if ($transfer->status === \App\Enums\TransferStatus::Draft)
            @can('transfers.create')
                <a href="{{ route('warehouse.transfers.edit', $transfer) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                <form method="POST" action="{{ route('warehouse.transfers.submit', $transfer) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-primary btn-sm">Submit</button>
                </form>
                <form method="POST" action="{{ route('warehouse.transfers.destroy', $transfer) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Delete this draft transfer?">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm">Delete</button>
                </form>
            @endcan
        @endif

        @if ($transfer->status === \App\Enums\TransferStatus::Submitted)
            @can('transfers.approve')
                <form method="POST" action="{{ route('warehouse.transfers.approve', $transfer) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Approve this transfer?">
                    @csrf
                    <button class="btn btn-success btn-sm">Approve</button>
                </form>
            @endcan
        @endif

        @if (in_array($transfer->status, [\App\Enums\TransferStatus::Approved, \App\Enums\TransferStatus::Dispatched, \App\Enums\TransferStatus::InTransit], true))
            @if ($transfer->status === \App\Enums\TransferStatus::Approved)
                @can('transfers.dispatch')
                    <form method="POST" action="{{ route('warehouse.transfers.dispatch', $transfer) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Dispatch transfer? Source stock will move to in-transit.">
                        @csrf
                        <button class="btn btn-primary btn-sm">Dispatch</button>
                    </form>
                @endcan
            @endif
            @can('transfers.receive')
                <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#receiveModal">Receive</button>
            @endcan
        @endif

        @if (! in_array($st, ['received', 'cancelled'], true))
            @can('transfers.create')
                <form method="POST" action="{{ route('warehouse.transfers.cancel', $transfer) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Cancel this transfer?">
                    @csrf
                    <button class="btn btn-outline-danger btn-sm">Cancel</button>
                </form>
            @endcan
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row">
    <div class="col-lg-8">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Items</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Item</th><th>Unit</th><th>Batch</th><th>Source Bin</th><th class="text-end">Requested</th><th class="text-end">Available</th><th class="text-end">Dispatched</th><th class="text-end">Received</th><th class="text-end">Short</th><th class="text-end">Damaged</th><th class="text-end">In Transit</th></tr></thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td><div class="fw-semibold">{{ $line->item->sku }}</div><div class="text-muted small">{{ $line->item->name }}</div></td>
                                <td>{{ $line->unit->abbreviation ?? '—' }}</td>
                                <td>{{ $line->batch->batch_number ?? '—' }}</td>
                                <td>{{ $line->sourceBin?->fullCode() ?? '—' }}</td>
                                <td class="text-end">{{ number_format((float) $line->requested_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) ($line->available_at_source ?? 0), 3) }}</td>
                                <td class="text-end">{{ number_format((float) $line->dispatched_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $line->received_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $line->shortage_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $line->damaged_quantity, 3) }}</td>
                                <td class="text-end fw-semibold">{{ number_format($line->inTransitQuantity(), 3) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="scm-card">
            <div class="card-header bg-light"><strong>Details</strong></div>
            <div class="card-body p-0">
                <table class="table scm-table mb-0">
                    <tbody>
                        <tr><th>Transfer #</th><td>{{ $transfer->transfer_number }}</td></tr>
                        <tr><th>Date</th><td>{{ $transfer->transfer_date->format('d M Y') }}</td></tr>
                        <tr><th>Expected</th><td>{{ $transfer->expected_arrival_date?->format('d M Y') ?? '—' }}</td></tr>
                        <tr><th>Reason</th><td>{{ $transfer->reason ?? '—' }}</td></tr>
                        <tr><th>Requested By</th><td>{{ $transfer->requester->name ?? '—' }}</td></tr>
                        <tr><th>Approved By</th><td>{{ $transfer->approver->name ?? '—' }}</td></tr>
                        <tr><th>Dispatched By</th><td>{{ $transfer->dispatcher->name ?? '—' }}</td></tr>
                        <tr><th>Received By</th><td>{{ $transfer->receiver->name ?? '—' }}</td></tr>
                        @if ($transfer->notes)<tr><th>Notes</th><td>{{ $transfer->notes }}</td></tr>@endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if (in_array($transfer->status, [\App\Enums\TransferStatus::InTransit, \App\Enums\TransferStatus::PartiallyReceived, \App\Enums\TransferStatus::Dispatched], true))
<div class="modal fade" id="receiveModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('warehouse.transfers.receive', $transfer) }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Receive Transfer {{ $transfer->transfer_number }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table scm-table">
                        <thead><tr><th>Item</th><th class="text-end">In Transit</th><th class="text-end" style="width:120px;">Received</th><th class="text-end" style="width:120px;">Shortage</th><th class="text-end" style="width:120px;">Damaged</th></tr></thead>
                        <tbody>
                            @foreach ($lines as $line)
                                <tr>
                                    <td>{{ $line->item->sku }} — {{ $line->item->name }}<input type="hidden" name="receipts[{{ $line->id }}][received]" value="{{ $line->inTransitQuantity() }}"></td>
                                    <td class="text-end">{{ number_format($line->inTransitQuantity(), 3) }}</td>
                                    <td><input type="number" step="0.001" min="0" max="{{ $line->inTransitQuantity() }}" name="receipts[{{ $line->id }}][received]" class="form-control form-control-sm text-end" value="{{ number_format($line->inTransitQuantity(), 3, '.', '') }}"></td>
                                    <td><input type="number" step="0.001" min="0" name="receipts[{{ $line->id }}][shortage]" class="form-control form-control-sm text-end" value="0"></td>
                                    <td><input type="number" step="0.001" min="0" name="receipts[{{ $line->id }}][damaged]" class="form-control form-control-sm text-end" value="0"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <label class="form-label mt-2">Destination Bin ID (optional)</label>
                <input type="number" name="destination_bin_id" class="form-control" placeholder="Leave empty for unlocated stock">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success">Record Receipt</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
