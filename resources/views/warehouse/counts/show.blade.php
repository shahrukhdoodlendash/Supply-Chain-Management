@extends('layouts.app')

@section('title', 'Count '.$count->count_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.counts.index') }}" class="text-decoration-none">Cycle Counts</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $count->count_number }}</li>
@endsection

@section('content')
@php
    $open = $count->status === 'open';
    $hasVariance = $count->items->contains(fn ($i) => $i->variance !== null && abs((float) $i->variance) > 0.0001);
@endphp
<x-page-header :title="$count->count_number" :description="$count->count_type->label().' · '.$count->warehouse->name">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ $open ? 'warning' : 'success' }}">{{ ucfirst($count->status) }}</span>
        @if ($open)
            @can('cycle_counts.verify')
                <form method="POST" action="{{ route('warehouse.counts.verify', $count) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Complete count {{ $count->count_number }}?">
                    @csrf
                    <button class="btn btn-success btn-sm">Complete Count</button>
                </form>
            @endcan
            @can('adjustments.create')
                @if ($hasVariance)
                    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#adjModal">Create Adjustment</button>
                @endif
            @endcan
            @can('cycle_counts.create')
                <form method="POST" action="{{ route('warehouse.counts.destroy', $count) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Delete this count?">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm">Delete</button>
                </form>
            @endcan
        @endif
    </x-slot:actions>
</x-page-header>

<div class="scm-card mb-3">
    <div class="card-body p-0">
        <table class="table scm-table mb-0">
            <tbody>
                <tr><th style="width:200px;">Warehouse</th><td>{{ $count->warehouse->name ?? '—' }}</td>
                <tr><th>Scope</th><td>{{ $count->bin?->fullCode() ?? ($count->zone?->name ?? 'Whole warehouse') }}{{ $count->item ? ' / '.$count->item->sku : '' }}</td></tr>
                <tr><th>Scheduled</th><td>{{ $count->scheduled_date?->format('d M Y') ?? '—' }}</td></tr>
                <tr><th>Created By</th><td>{{ $count->creator->name ?? '—' }} on {{ $count->created_at->format('d M Y H:i') }}</td></tr>
                @if ($count->notes)<tr><th>Notes</th><td>{{ $count->notes }}</td></tr>@endif
            </tbody>
        </table>
    </div>
</div>

<div class="scm-card">
    <div class="card-header bg-light d-flex justify-content-between">
        <strong>Count Sheet ({{ $count->items->count() }} lines)</strong>
        @if ($open && $count->items->isNotEmpty())
            <span class="text-muted small">Enter physical quantities, then save.</span>
        @endif
    </div>
    <form method="POST" action="{{ route('warehouse.counts.update', $count) }}">
        @csrf @method('PUT')
        <div class="table-responsive">
            <table class="table scm-table">
                <thead>
                    <tr>
                        <th>Item</th><th>Location</th><th>Batch</th>
                        <th class="text-end">System Qty</th>
                        <th class="text-end" style="width:130px;">Physical Qty</th>
                        <th class="text-end">Variance</th>
                        <th>Reason</th><th>Counted By</th><th>Verified</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($count->items as $line)
                        @php $var = $line->variance !== null ? (float) $line->variance : null; @endphp
                        <tr class="{{ $var !== null && abs($var) > 0.0001 ? 'table-warning' : '' }}">
                            <td><div class="fw-semibold">{{ $line->item->sku }}</div><div class="text-muted small">{{ $line->item->name }}</div></td>
                            <td>{{ $line->bin?->fullCode() ?? 'Unlocated' }}</td>
                            <td>{{ $line->batch->batch_number ?? '—' }}</td>
                            <td class="text-end">{{ number_format((float) $line->system_quantity, 3) }}</td>
                            <td>
                                @if ($open)
                                    <input type="number" step="0.001" min="0" name="counts[{{ $line->id }}][physical_quantity]" class="form-control form-control-sm text-end" value="{{ $line->physical_quantity }}">
                                @else
                                    {{ $line->physical_quantity !== null ? number_format((float) $line->physical_quantity, 3) : '—' }}
                                @endif
                            </td>
                            <td class="text-end fw-semibold {{ $var !== null && abs($var) > 0.0001 ? ($var > 0 ? 'text-success' : 'text-danger') : '' }}">
                                {{ $var !== null ? ($var > 0 ? '+' : '').number_format($var, 3) : '—' }}
                            </td>
                            <td>
                                @if ($open)
                                    <input type="text" name="counts[{{ $line->id }}][reason]" class="form-control form-control-sm" value="{{ $line->reason }}" placeholder="Reason">
                                @else {{ $line->reason ?? '—' }} @endif
                            </td>
                            <td>{{ $line->counter->name ?? '—' }}</td>
                            <td>
                                @if ($open && $count->items->contains(fn($i) => $i->id === $line->id && $i->physical_quantity !== null))
                                    <!-- verification happens at completion -->
                                    —
                                @else
                                    {{ $line->verifier->name ?? '—' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-empty-state icon="bi-clipboard-check" title="Empty count sheet" message="No stock balances matched this count scope." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($open && $count->items->isNotEmpty())
            <div class="p-3 border-top"><button class="btn btn-primary btn-sm">Save Physical Counts</button></div>
        @endif
    </form>
</div>

@if ($open)
<div class="modal fade" id="adjModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('warehouse.counts.adjustment', $count) }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Create Adjustment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="text-muted small">An adjustment request will be created from all count variances and must be approved before stock is corrected.</p>
                <div class="mb-2">
                    <label class="form-label">Reason *</label>
                    <select name="reason" class="form-select" required>
                        @foreach (\App\Enums\AdjustmentReason::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="2" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Create Adjustment</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
