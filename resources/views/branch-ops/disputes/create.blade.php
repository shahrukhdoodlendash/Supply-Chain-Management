@extends('layouts.app')

@section('title', 'Raise Dispute')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('stock-disputes.index') }}" class="text-muted text-decoration-none">Stock Disputes</a></li>
    <li class="breadcrumb-item active" aria-current="page">Raise Dispute</li>
@endsection

@section('content')
<x-page-header title="Raise Stock Dispute" description="Open an investigation on a verified TI discrepancy.">
    <x-slot:actions>
        <a href="{{ route('transfer-in.index') }}" class="btn btn-outline-secondary btn-sm">Transfer Ins</a>
    </x-slot:actions>
</x-page-header>

@if ($line)
    <div class="scm-card mb-3">
        <div class="p-3 border-bottom"><h2 class="h6 mb-0">TI line</h2></div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="small text-muted">Transfer In</div>
                    <div class="fw-semibold">{{ $line->transferIn->ti_number ?? '—' }}</div>
                    <div class="small text-muted">{{ $line->transferIn->warehouse->name ?? '' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="small text-muted">Expected item</div>
                    <div>{{ $line->item->sku ?? '—' }} — {{ $line->item->name ?? '—' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="small text-muted">Received item</div>
                    <div>{{ $line->receivedItem ? $line->receivedItem->sku . ' — ' . $line->receivedItem->name : '—' }}</div>
                </div>
            </div>
            <div class="mt-2">
                <span class="small text-muted">Discrepancy candidates on this line:</span>
                @forelse ($candidates as $c)
                    @php $dup = isset($existingTypes[$c['type']]); @endphp
                    <a href="{{ route('stock-disputes.create', ['transfer_in_item_id' => $line->id, 'type' => $c['type']]) }}"
                       class="btn btn-sm {{ $prefillType === $c['type'] ? 'btn-primary' : 'btn-outline-primary' }} ms-1 {{ $dup ? 'disabled' : '' }}">
                        {{ $c['label'] }} ({{ number_format($c['quantity'], 4, '.', '') }}){{ $dup ? ' — disputed' : '' }}
                    </a>
                @empty
                    <span class="text-muted small">No discrepancies on this line.</span>
                @endforelse
            </div>
        </div>
    </div>
@endif

<div class="scm-card" style="max-width:760px">
    <div class="p-3 border-bottom"><h2 class="h6 mb-0">Dispute details</h2></div>
    <form method="POST" action="{{ route('stock-disputes.store') }}" class="p-3">
        @csrf
        <input type="hidden" name="transfer_in_item_id" value="{{ $line?->id }}">

        <div class="mb-3">
            <label class="form-label">Discrepancy type <span class="text-danger">*</span></label>
            <select name="type" class="form-select" required>
                <option value="">Select type…</option>
                @foreach ($types as $v => $l)
                    <option value="{{ $v }}" @selected($prefillType === $v)>{{ $l }}</option>
                @endforeach
            </select>
            @error('type')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label class="form-label">Claimed quantity</label>
            <input type="number" name="claimed_quantity" step="0.0001" min="0" class="form-control" style="max-width:200px"
                   placeholder="Defaults to line discrepancy">
            <div class="form-text">Leave blank to claim the full discrepancy quantity recorded on the TI line.</div>
        </div>

        <div class="mb-3">
            <label class="form-label">Priority</label>
            <select name="priority" class="form-select" style="max-width:200px">
                @foreach ($priorities as $v => $l)<option value="{{ $v }}" @selected($v === 'normal')>{{ $l }}</option>@endforeach
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Description / explanation <span class="text-danger">*</span></label>
            <textarea name="description" class="form-control" rows="4" required maxlength="5000"
                      placeholder="Describe the discrepancy, when it was noticed, and any context for the investigation."></textarea>
            @error('description')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('transfer-in.show', $line?->transfer_in_id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Open dispute</button>
        </div>
    </form>
</div>
@endsection
