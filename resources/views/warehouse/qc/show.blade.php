@extends('layouts.app')

@section('title', 'Inspection '.$inspection->inspection_number)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.qc.index') }}" class="text-decoration-none">QC Queue</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $inspection->inspection_number }}</li>
@endsection

@section('content')
@php
    $badge = match($inspection->result->value) { 'passed' => 'success', 'failed' => 'danger', 'quarantined' => 'warning', 'partially_passed' => 'primary', default => 'neutral' };
@endphp
<x-page-header :title="'Inspection '.$inspection->inspection_number" :description="$inspection->item->sku.' — '.$inspection->item->name">
    <x-slot:actions>
        <span class="scm-badge scm-badge-{{ $badge }}">{{ $inspection->result->label() }}</span>
    </x-slot:actions>
</x-page-header>

<div class="row">
    <div class="col-lg-7">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Quantities</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>Inspected</th><th class="text-success">Accepted</th><th class="text-danger">Rejected</th><th class="text-warning">Quarantined</th></tr></thead>
                    <tbody>
                        <tr>
                            <td class="fw-semibold">{{ number_format((float) $inspection->inspected_quantity, 3) }}</td>
                            <td class="text-success fw-semibold">{{ number_format((float) $inspection->accepted_quantity, 3) }}</td>
                            <td class="text-danger fw-semibold">{{ number_format((float) $inspection->rejected_quantity, 3) }}</td>
                            <td class="text-warning fw-semibold">{{ number_format((float) $inspection->quarantined_quantity, 3) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        @if ($inspection->template_snapshot)
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Checklist Snapshot</strong> <span class="text-muted small">({{ $inspection->template?->name ?? 'template' }})</span></div>
                <div class="table-responsive">
                    <table class="table scm-table">
                        <thead><tr><th>#</th><th>Question</th><th>Response</th></tr></thead>
                        <tbody>
                            @foreach ($inspection->template_snapshot as $i => $q)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>{{ $q['question'] }}</td>
                                    <td>{{ $inspection->responses[$q['id']] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($inspection->remarks)
            <div class="scm-card">
                <div class="card-header bg-light"><strong>Remarks</strong></div>
                <div class="card-body">{{ $inspection->remarks }}</div>
            </div>
        @endif
    </div>

    <div class="col-lg-5">
        <div class="scm-card">
            <div class="card-header bg-light"><strong>Details</strong></div>
            <div class="card-body p-0">
                <table class="table scm-table mb-0">
                    <tbody>
                        <tr><th>GRN</th><td><a href="{{ route('warehouse.grn.show', $inspection->goods_receipt_id) }}">{{ $inspection->goodsReceipt->grn_number ?? '—' }}</a></td></tr>
                        <tr><th>Supplier</th><td>{{ $inspection->goodsReceipt->supplier->name ?? '—' }}</td></tr>
                        <tr><th>Warehouse</th><td>{{ $inspection->warehouse->name ?? '—' }}</td></tr>
                        <tr><th>Inspection Date</th><td>{{ $inspection->inspection_date->format('d M Y') }}</td></tr>
                        <tr><th>Inspector</th><td>{{ $inspection->inspector->name ?? '—' }}</td></tr>
                        <tr><th>Recorded</th><td>{{ $inspection->created_at->format('d M Y H:i') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
