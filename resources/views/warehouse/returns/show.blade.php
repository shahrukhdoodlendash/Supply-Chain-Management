@extends('layouts.app')

@section('title', 'Return '.$return->return_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.returns.index') }}" class="text-decoration-none">Supplier Returns</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $return->return_number }}</li>
@endsection

@section('content')
@php $st = $return->status->value; @endphp
<x-page-header :title="$return->return_number" :description="$return->supplier->name.' · '.$return->reason->label()">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ match($st) { 'completed' => 'success', 'rejected','cancelled' => 'danger', 'draft','submitted' => 'neutral', 'approved' => 'primary', default => 'warning' } }}">{{ $return->status->label() }}</span>

        @if ($return->status === \App\Enums\SupplierReturnStatus::Draft)
            @can('supplier_returns.create')
                <form method="POST" action="{{ route('warehouse.returns.submit', $return) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-primary btn-sm">Submit</button>
                </form>
                <form method="POST" action="{{ route('warehouse.returns.destroy', $return) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Delete this draft return?">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm">Delete</button>
                </form>
            @endcan
        @endif
        @if ($return->status === \App\Enums\SupplierReturnStatus::Submitted)
            @can('supplier_returns.approve')
                <form method="POST" action="{{ route('warehouse.returns.approve', $return) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Approve this return?">
                    @csrf
                    <button class="btn btn-success btn-sm">Approve</button>
                </form>
                <form method="POST" action="{{ route('warehouse.returns.reject', $return) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Reject this return?">
                    @csrf
                    <button class="btn btn-outline-danger btn-sm">Reject</button>
                </form>
            @endcan
        @endif
        @if ($return->status === \App\Enums\SupplierReturnStatus::Approved)
            @can('supplier_returns.dispatch')
                <form method="POST" action="{{ route('warehouse.returns.dispatch', $return) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Dispatch return? Stock will be removed from inventory.">
                    @csrf
                    <button class="btn btn-primary btn-sm">Dispatch</button>
                </form>
            @endcan
        @endif
        @if (in_array($st, ['dispatched'], true))
            @can('supplier_returns.complete')
                <form method="POST" action="{{ route('warehouse.returns.complete', $return) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Mark return as completed?">
                    @csrf
                    <button class="btn btn-success btn-sm">Complete</button>
                </form>
            @endcan
        @endif
        @if (! in_array($st, ['completed', 'rejected', 'cancelled'], true))
            @can('supplier_returns.create')
                <form method="POST" action="{{ route('warehouse.returns.cancel', $return) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Cancel this return?">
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
            <div class="card-header bg-light"><strong>Return Items</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Item</th><th>Unit</th><th>Batch</th><th>Bin</th><th class="text-end">Orig. Received</th><th class="text-end">Return Qty</th><th>Condition</th><th>Reason</th></tr></thead>
                    <tbody>
                        @foreach ($return->items as $line)
                            <tr>
                                <td><div class="fw-semibold">{{ $line->item->sku }}</div><div class="text-muted small">{{ $line->item->name }}</div></td>
                                <td>{{ $line->unit->abbreviation ?? '—' }}</td>
                                <td>{{ $line->batch->batch_number ?? '—' }}</td>
                                <td>{{ $line->bin?->fullCode() ?? '—' }}</td>
                                <td class="text-end">{{ $line->original_received_quantity !== null ? number_format((float) $line->original_received_quantity, 3) : '—' }}</td>
                                <td class="text-end fw-semibold">{{ number_format((float) $line->return_quantity, 3) }}</td>
                                <td>{{ $line->condition }}</td>
                                <td>{{ $line->reason ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="scm-card">
            <div class="card-header bg-light d-flex justify-content-between">
                <strong>Replacements</strong>
                @can('supplier_returns.complete')
                    @if (! in_array($st, ['draft', 'cancelled', 'rejected'], true))
                        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#replModal">+ Expect Replacement</button>
                    @endif
                @endcan
            </div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Item</th><th class="text-end">Qty</th><th>Supplier</th><th>Replacement GRN</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($return->replacements as $r)
                            <tr>
                                <td>{{ $r->item->sku ?? '—' }} — {{ $r->item->name ?? '' }}</td>
                                <td class="text-end">{{ number_format((float) $r->quantity, 3) }}</td>
                                <td>{{ $r->supplier->name ?? '—' }}</td>
                                <td>{{ $r->goodsReceipt->grn_number ?? '—' }}</td>
                                <td><span class="scm-badge scm-badge-neutral">{{ ucfirst($r->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">No replacements recorded. Replacements are received through a normal GRN + QC flow.</td></tr>
                        @endforelse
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
                        <tr><th>Supplier</th><td>{{ $return->supplier->name ?? '—' }}</td></tr>
                        <tr><th>GRN</th><td>{{ $return->goodsReceipt->grn_number ?? '—' }}</td></tr>
                        <tr><th>PO</th><td>{{ $return->purchaseOrder->po_number ?? '—' }}</td></tr>
                        <tr><th>Warehouse</th><td>{{ $return->warehouse->name ?? '—' }}</td></tr>
                        <tr><th>Return Date</th><td>{{ $return->return_date->format('d M Y') }}</td></tr>
                        <tr><th>Created By</th><td>{{ $return->creator->name ?? '—' }}</td></tr>
                        <tr><th>Approved By</th><td>{{ $return->approver->name ?? '—' }}</td></tr>
                        @if ($return->description)<tr><th>Description</th><td>{{ $return->description }}</td></tr>@endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="replModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('warehouse.returns.replacements.store', $return) }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Expect Replacement</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label">Replacement Item *</label>
                    <select name="item_id" class="form-select" required>
                        <option value="">— select —</option>
                        @foreach (\App\Models\Item::query()->active()->orderBy('sku')->limit(500)->get(['id','sku','name']) as $item)
                            <option value="{{ $item->id }}">{{ $item->sku }} — {{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label">Quantity *</label>
                    <input type="number" step="0.001" min="0.001" name="quantity" class="form-control" required>
                </div>
                <p class="text-muted small mt-2 mb-0">The replacement will still arrive through a normal GRN and QC process.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Record</button>
            </div>
        </form>
    </div>
</div>
@endsection
