@extends('layouts.app')

@section('title', 'New Stock Count')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.counts.index') }}" class="text-decoration-none">Cycle Counts</a></li>
    <li class="breadcrumb-item active" aria-current="page">New Count</li>
@endsection

@section('content')
<x-page-header title="New Stock Count" description="The count sheet is generated from current stock balances matching the selected scope." />

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ route('warehouse.counts.store') }}">
    @csrf
    <div class="row">
        <div class="col-lg-7">
            <div class="scm-card">
                <div class="card-header bg-light"><strong>Count Scope</strong></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <label class="form-label">Warehouse *</label>
                            <select name="warehouse_id" id="wh" class="form-select" required>
                                <option value="">— select —</option>
                                @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected($selectedWarehouse == $id)>{{ $name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Count Type *</label>
                            <select name="count_type" class="form-select">
                                @foreach ($countTypes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Zone (optional)</label>
                            <select name="warehouse_zone_id" class="form-select">
                                <option value="">— whole warehouse —</option>
                                @foreach ($zones as $z)<option value="{{ $z->id }}">{{ $z->code }} — {{ $z->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Bin (optional)</label>
                            <select name="warehouse_bin_id" class="form-select">
                                <option value="">— all bins —</option>
                                @foreach ($bins as $b)<option value="{{ $b->id }}">{{ $b->fullCode() }} — {{ $b->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Item (optional — count one item only)</label>
                            <select name="item_id" class="form-select">
                                <option value="">— all items —</option>
                                @foreach ($items as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Scheduled Date</label>
                            <input type="date" name="scheduled_date" class="form-control">
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" class="form-control"></textarea>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="scm-card">
                <div class="card-body">
                    <p class="text-muted small">The system quantity on each line is captured from the stock ledger at creation time. Physical counts are entered later and never overwrite balances directly — variances become adjustment requests.</p>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary">Create Count</button>
                        <a href="{{ route('warehouse.counts.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
