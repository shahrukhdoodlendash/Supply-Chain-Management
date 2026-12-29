@extends('layouts.app')

@section('title', 'Stock Disputes')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Stock Disputes</li>
@endsection

@section('content')
<x-page-header title="Stock Disputes" description="Investigate discrepancies found during branch receiving.">
    <x-slot:actions>
        <a href="{{ route('transfer-in.index') }}" class="btn btn-outline-secondary btn-sm">Transfer Ins</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Dispute #..."></div>
            <div class="col-md-2"><input type="text" name="transfer_ref" value="{{ $filters['transfer_ref'] ?? '' }}" class="form-control form-control-sm" placeholder="TI number..."></div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">Branch: all</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(($filters['warehouse_id'] ?? '') == $b->id)>{{ $b->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="type" class="form-select form-select-sm">
                    <option value="">All types</option>
                    @foreach ($types as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="priority" class="form-select form-select-sm">
                    <option value="">All priorities</option>
                    @foreach ($priorities as $v => $l)<option value="{{ $v }}" @selected(($filters['priority'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="assigned_to" class="form-select form-select-sm">
                    <option value="">Anyone</option>
                    @foreach ($assignees as $u)<option value="{{ $u->id }}" @selected(($filters['assigned_to'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1"><input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm" title="From"></div>
            <div class="col-md-1"><input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm" title="To"></div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('stock-disputes.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Dispute #</th><th>Type</th><th>TI</th><th>Branch</th><th>Item</th><th class="text-end">Qty</th><th>Priority</th><th>Status</th><th>Assigned</th><th>Opened</th><th class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($disputes as $d)
                    <tr>
                        <td class="fw-semibold">{{ $d->dispute_number }}</td>
                        <td>{{ $d->type->label() }}</td>
                        <td><a href="{{ route('transfer-in.show', $d->transfer_in_id) }}" class="text-decoration-none">{{ $d->transferIn->ti_number ?? '—' }}</a></td>
                        <td>{{ $d->warehouse->name ?? '—' }}</td>
                        <td>{{ $d->item->sku ?? '—' }}<br><small class="text-muted">{{ $d->item->name ?? '' }}</small></td>
                        <td class="text-end">{{ number_format((float) $d->claimed_quantity, 4, '.', '') }}</td>
                        <td><span class="scm-badge scm-badge-{{ match($d->priority->value) { 'urgent' => 'danger', 'high' => 'warning', 'low' => 'neutral', default => 'primary' } }}">{{ $d->priority->label() }}</span></td>
                        <td><span class="scm-badge scm-badge-{{ match($d->status->value) { 'open' => 'primary', 'investigating' => 'warning', 'awaiting_response' => 'neutral', 'resolved' => 'success', 'closed' => 'danger', default => 'neutral' } }}">{{ $d->status->label() }}</span></td>
                        <td>{{ $d->assignee->name ?? '—' }}</td>
                        <td>{{ $d->created_at->format('d M Y') }}<br><small class="text-muted">{{ $d->claimant->name ?? '—' }}</small></td>
                        <td class="text-end"><a href="{{ route('stock-disputes.show', $d) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="11"><x-empty-state icon="bi-exclamation-diamond" title="No disputes found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($disputes->hasPages())<div class="p-3">{{ $disputes->links() }}</div>@endif
</div>
@endsection
