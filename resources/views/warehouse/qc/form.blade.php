@extends('layouts.app')

@section('title', 'QC Inspection')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.qc.index') }}" class="text-decoration-none">QC Queue</a></li>
    <li class="breadcrumb-item active" aria-current="page">Inspect</li>
@endsection

@section('content')
@php $grn = $receiptItem->goodsReceipt; @endphp
<x-page-header title="Quality Inspection" :description="$grn->grn_number.' · '.$receiptItem->item->sku.' — '.$receiptItem->item->name">
    <x-slot:actions>
        <span class="scm-badge scm-badge-warning">Pending QC: {{ number_format($pending, 3) }}</span>
    </x-slot:actions>
</x-page-header>

@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

@if ($batchExpired)
    <div class="alert alert-danger">
        <strong>Expired batch:</strong> {{ $batch->batch_number }} expired on {{ $batch->expires_at->format('d M Y') }}.
        Expired stock cannot be accepted — set Accepted to 0 and record the quantity as Rejected or Quarantined.
    </div>
@endif

<form method="POST" action="{{ route('warehouse.qc.store', $receiptItem) }}">
    @csrf
    <div class="row">
        <div class="col-lg-7">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Inspection Quantities</strong></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <x-form-input name="inspection_date" label="Inspection Date" type="date" :value="now()->toDateString()" required />
                        </div>
                        <div class="col-md-6">
                            <x-form-input name="inspected_quantity" label="Quantity Inspected" type="number" step="0.001" min="0.001" :value="old('inspected_quantity', $pending)" required />
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <x-form-input name="accepted_quantity" label="Accepted" type="number" step="0.001" min="0" :value="old('accepted_quantity')" />
                        </div>
                        <div class="col-md-4">
                            <x-form-input name="rejected_quantity" label="Rejected" type="number" step="0.001" min="0" :value="old('rejected_quantity')" />
                        </div>
                        <div class="col-md-4">
                            <x-form-input name="quarantined_quantity" label="Quarantined" type="number" step="0.001" min="0" :value="old('quarantined_quantity')" />
                        </div>
                    </div>
                    <p class="text-muted small mb-0">Accepted + Rejected + Quarantined must equal Inspected. Accepted stock becomes eligible for putaway; rejected stock is written off; quarantined stock remains on hold.</p>
                </div>
            </div>

            @if ($template && $template->checklistItems->isNotEmpty())
                <div class="scm-card mb-3">
                    <div class="card-header bg-light d-flex justify-content-between">
                        <strong>Checklist — {{ $template->name }}</strong>
                        <span class="text-muted small">Snapshot will be stored with this inspection</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table scm-table">
                            <thead><tr><th style="width:40px;">#</th><th>Question</th><th>Type</th><th>Response</th></tr></thead>
                            <tbody>
                                @foreach ($template->checklistItems as $i => $check)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>
                                            {{ $check->question }}
                                            @if ($check->description)<div class="text-muted small">{{ $check->description }}</div>@endif
                                            @if ($check->acceptance_criteria)<div class="text-muted small fst-italic">Criteria: {{ $check->acceptance_criteria }}</div>@endif
                                        </td>
                                        <td><span class="scm-badge scm-badge-neutral">{{ $check->response_type->label() }}</span></td>
                                        <td>
                                            @php $rt = $check->response_type->value; @endphp
                                            @if (in_array($rt, ['pass_fail', 'yes_no'], true))
                                                <select name="responses[{{ $check->id }}]" class="form-select form-select-sm" style="max-width:160px;">
                                                    <option value="">—</option>
                                                    <option value="pass" @selected(old("responses.$check->id") === 'pass')>Pass</option>
                                                    <option value="fail" @selected(old("responses.$check->id") === 'fail')>Fail</option>
                                                </select>
                                            @elseif ($rt === 'numeric')
                                                <input type="number" step="any" name="responses[{{ $check->id }}]" class="form-control form-control-sm" style="max-width:160px;" value="{{ old("responses.$check->id") }}">
                                            @elseif ($rt === 'multiple_choice')
                                                <input type="text" name="responses[{{ $check->id }}]" class="form-control form-control-sm" style="max-width:200px;" value="{{ old("responses.$check->id") }}" placeholder="Enter choice">
                                            @else
                                                <input type="text" name="responses[{{ $check->id }}]" class="form-control form-control-sm" style="max-width:200px;" value="{{ old("responses.$check->id") }}">
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="scm-card mb-3">
                <div class="card-header bg-light"><strong>Context</strong></div>
                <div class="card-body p-0">
                    <table class="table scm-table mb-0">
                        <tbody>
                            <tr><th>GRN</th><td>{{ $grn->grn_number }}</td></tr>
                            <tr><th>Supplier</th><td>{{ $grn->supplier->name ?? '—' }}</td></tr>
                            <tr><th>Warehouse</th><td>{{ $grn->warehouse->name ?? '—' }}</td></tr>
                            <tr><th>Received Qty</th><td>{{ number_format((float) $receiptItem->received_quantity, 3) }}</td></tr>
                            <tr><th>Batch</th><td>{{ $receiptItem->batch_number ?? $receiptItem->batch?->batch_number ?? '—' }}</td></tr>
                            <tr><th>Expiry</th><td>{{ $receiptItem->expires_at?->format('d M Y') ?? '—' }}</td></tr>
                            <tr><th>Template</th><td>{{ $template?->name ?? 'None resolved' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="scm-card">
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" rows="3" class="form-control">{{ old('remarks') }}</textarea>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Record Inspection</button>
                        <a href="{{ route('warehouse.qc.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
