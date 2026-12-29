@extends('layouts.app')

@section('title', 'Transfer In')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Transfer In</li>
@endsection

@section('content')
<x-page-header title="Transfer In" description="Receive stock into branch warehouses with quantity reconciliation.">
    <x-slot:actions>
        @can('transfer_in.create')
            <a href="{{ route('transfer-in.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New TI</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="TI number..."></div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">Branch: all</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(($filters['warehouse_id'] ?? '') == $b->id)>{{ $b->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="source_warehouse_id" class="form-select form-select-sm">
                    <option value="">Source: all</option>
                    @foreach ($sources as $id => $name)<option value="{{ $id }}" @selected(($filters['source_warehouse_id'] ?? '') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1"><input type="text" name="transfer_ref" value="{{ $filters['transfer_ref'] ?? '' }}" class="form-control form-control-sm" placeholder="Transfer #"></div>
            <div class="col-md-1">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="type" class="form-select form-select-sm">
                    <option value="">Linked + manual</option>
                    <option value="linked" @selected(($filters['type'] ?? '') === 'linked')>Transfer-linked</option>
                    <option value="manual" @selected(($filters['type'] ?? '') === 'manual')>Manual</option>
                </select>
            </div>
            <div class="col-md-1"><input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm" title="From date"></div>
            <div class="col-md-1"><input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm" title="To date"></div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="{{ route('transfer-in.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>TI #</th><th>Branch</th><th>Source</th><th>Transfer</th><th>TI Date</th><th class="text-end">Lines</th><th>Status</th><th>Created By</th><th>Verified</th><th class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($tis as $ti)
                    <tr>
                        <td class="fw-semibold">{{ $ti->ti_number }}</td>
                        <td>{{ $ti->warehouse->name ?? '—' }}</td>
                        <td>{{ $ti->sourceWarehouse->name ?? ($ti->isManual() ? 'Manual' : '—') }}</td>
                        <td>{{ $ti->transfer->transfer_number ?? '—' }}</td>
                        <td>{{ $ti->ti_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ $ti->items_count }}</td>
                        <td><span class="scm-badge scm-badge-{{ match($ti->status->value) { 'verified' => 'success', 'cancelled' => 'danger', 'submitted' => 'primary', default => 'neutral' } }}">{{ $ti->status->label() }}</span></td>
                        <td>{{ $ti->creator->name ?? '—' }}<br><small class="text-muted">{{ $ti->created_at->format('d M Y') }}</small></td>
                        <td>
                            @if ($ti->verified_at)
                                {{ $ti->verifier->name ?? '—' }}<br><small class="text-muted">{{ $ti->verified_at->format('d M Y H:i') }}</small>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('transfer-in.show', $ti) }}" class="btn btn-outline-secondary btn-sm">View</a>
                            @if ($ti->isEditable() && auth()->user()->can('transfer_in.receive'))
                                <a href="{{ route('transfer-in.edit', $ti) }}" class="btn btn-outline-primary btn-sm">Receive</a>
                            @endif
                            @if ($ti->status->value === 'submitted' && auth()->user()->can('transfer_in.verify'))
                                <a href="{{ route('transfer-in.verify-form', $ti) }}" class="btn btn-outline-success btn-sm">Verify</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10"><x-empty-state icon="bi-box-seam" title="No transfer-ins found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($tis->hasPages())<div class="p-3">{{ $tis->links() }}</div>@endif
</div>
@endsection
