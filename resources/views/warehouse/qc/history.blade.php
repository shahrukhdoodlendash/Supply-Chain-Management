@extends('layouts.app')

@section('title', 'QC History')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.qc.index') }}" class="text-decoration-none">QC Queue</a></li>
    <li class="breadcrumb-item active" aria-current="page">History</li>
@endsection

@section('content')
@php $grn = $receiptItem->goodsReceipt; @endphp
<x-page-header :title="$receiptItem->item->sku.' — '.$receiptItem->item->name" :description="'QC history for GRN '.$grn->grn_number">
    <x-slot:actions>
        <span class="scm-badge scm-badge-warning">Pending: {{ number_format($pending, 3) }}</span>
        <span class="scm-badge scm-badge-success">Putaway eligible: {{ number_format($putawayEligible, 3) }}</span>
        <span class="scm-badge scm-badge-danger">Quarantined: {{ number_format($quarantined, 3) }}</span>
        @can('qc.inspect')
            @if ($pending > 0)
                <a href="{{ route('warehouse.qc.create', $receiptItem) }}" class="btn btn-primary btn-sm">New Inspection</a>
            @endif
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Inspection #</th>
                    <th>Date</th>
                    <th>Inspector</th>
                    <th class="text-end">Inspected</th>
                    <th class="text-end">Accepted</th>
                    <th class="text-end">Rejected</th>
                    <th class="text-end">Quarantined</th>
                    <th>Result</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($receiptItem->inspections as $inspection)
                    <tr>
                        <td class="fw-semibold">{{ $inspection->inspection_number }}</td>
                        <td>{{ $inspection->inspection_date->format('d M Y') }}</td>
                        <td>{{ $inspection->inspector->name ?? '—' }}</td>
                        <td class="text-end">{{ number_format((float) $inspection->inspected_quantity, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $inspection->accepted_quantity, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $inspection->rejected_quantity, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $inspection->quarantined_quantity, 3) }}</td>
                        <td><span class="scm-badge scm-badge-{{ match($inspection->result->value) { 'passed' => 'success', 'failed' => 'danger', 'quarantined' => 'warning', 'partially_passed' => 'primary', default => 'neutral' } }}">{{ $inspection->result->label() }}</span></td>
                        <td class="text-end"><a href="{{ route('warehouse.qc.show', $inspection) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="bi-clipboard2-check" title="No inspections yet" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
