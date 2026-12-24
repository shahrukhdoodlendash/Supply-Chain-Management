@extends('layouts.app')

@section('title', 'Adjustment '.$adjustment->adjustment_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.adjustments.index') }}" class="text-decoration-none">Adjustments</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $adjustment->adjustment_number }}</li>
@endsection

@section('content')
@php
    $st = $adjustment->status->value;
    $badge = match($st) { 'pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', default => 'neutral' };
    $isPending = $st === 'pending';
@endphp
<x-page-header :title="$adjustment->adjustment_number" :description="$adjustment->reason->label().' · '.$adjustment->warehouse->name">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ $badge }}">{{ $adjustment->status->label() }}</span>
        @if ($isPending)
            @can('adjustments.approve')
                @if ((int) $adjustment->requested_by !== (int) auth()->id())
                    <form method="POST" action="{{ route('warehouse.adjustments.approve', $adjustment) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Approve and post this adjustment to the stock ledger?">
                        @csrf
                        <button class="btn btn-success btn-sm">Approve &amp; Post</button>
                    </form>
                    <form method="POST" action="{{ route('warehouse.adjustments.reject', $adjustment) }}" class="d-inline" data-confirm-action data-confirm-method="POST" data-confirm-message="Reject this adjustment?">
                        @csrf
                        <button class="btn btn-outline-danger btn-sm">Reject</button>
                    </form>
                @else
                    <span class="text-muted small align-self-center">You requested this adjustment — another approver is required.</span>
                @endif
            @endcan
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row">
    <div class="col-lg-8">
        <div class="scm-card">
            <div class="card-header bg-light"><strong>Adjustment Lines</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Item</th><th>Bin</th><th>Batch</th><th class="text-end">System</th><th class="text-end">Adjusted</th><th class="text-end">Variance</th></tr></thead>
                    <tbody>
                        @foreach ($adjustment->items as $line)
                            @php $v = (float) $line->variance; @endphp
                            <tr>
                                <td><div class="fw-semibold">{{ $line->item->sku }}</div><div class="text-muted small">{{ $line->item->name }}</div></td>
                                <td>{{ $line->bin?->fullCode() ?? '—' }}</td>
                                <td>{{ $line->batch->batch_number ?? '—' }}</td>
                                <td class="text-end">{{ number_format((float) $line->system_quantity, 3) }}</td>
                                <td class="text-end">{{ number_format((float) $line->adjusted_quantity, 3) }}</td>
                                <td class="text-end fw-semibold {{ $v > 0 ? 'text-success' : ($v < 0 ? 'text-danger' : '') }}">{{ $v > 0 ? '+' : '' }}{{ number_format($v, 3) }}</td>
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
                        <tr><th>Warehouse</th><td>{{ $adjustment->warehouse->name ?? '—' }}</td></tr>
                        <tr><th>Requested By</th><td>{{ $adjustment->requester->name ?? '—' }}<br><span class="text-muted small">{{ $adjustment->created_at->format('d M Y H:i') }}</span></td></tr>
                        <tr><th>Approved By</th><td>{{ $adjustment->approver->name ?? '—' }}{{ $adjustment->approved_at ? ' · '.$adjustment->approved_at->format('d M Y H:i') : '' }}</td></tr>
                        @if ($adjustment->notes)<tr><th>Notes</th><td>{{ $adjustment->notes }}</td></tr>@endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
