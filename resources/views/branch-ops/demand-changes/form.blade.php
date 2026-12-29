@extends('layouts.app')

@section('title', 'New Change Request')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('branch-demands.index') }}" class="text-muted text-decoration-none">Branch Demands</a></li>
    <li class="breadcrumb-item"><a href="{{ route('demand-changes.index') }}" class="text-muted text-decoration-none">Amendment / Cancellation</a></li>
    <li class="breadcrumb-item active" aria-current="page">New Request</li>
@endsection

@section('content')
<x-page-header title="New Change Request" description="Submit an amendment or cancellation request for a submitted branch demand. Reservations are reconciled only after SCM / Warehouse Manager approval." />

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('demand-changes.create') }}" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small mb-1">Demand</label>
                <select name="demand_id" id="demand-picker" class="form-select form-select-sm" required>
                    <option value="">— Select a submitted demand —</option>
                    @foreach ($demands as $d)
                        <option value="{{ $d->id }}" @selected($demand && $d->id === $demand->id)>{{ $d->demand_number }} — {{ $d->warehouse?->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Request Type</label>
                <select name="type" id="type-picker" class="form-select form-select-sm">
                    <option value="amendment" @selected($type === \App\Enums\ChangeRequestType::Amendment)>Amendment</option>
                    <option value="cancellation" @selected($type === \App\Enums\ChangeRequestType::Cancellation)>Cancellation</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-primary">Load</button>
            </div>
        </form>
    </div>

    @if ($demand)
        <div class="p-3 border-bottom bg-light">
            <div class="row small">
                <div class="col-md-3"><span class="text-muted">Demand:</span> <strong>{{ $demand->demand_number }}</strong></div>
                <div class="col-md-3"><span class="text-muted">Branch:</span> {{ $demand->warehouse?->name }}</div>
                <div class="col-md-3"><span class="text-muted">Period:</span> {{ $demand->period }}</div>
                <div class="col-md-3"><span class="text-muted">Status:</span> {{ $demand->status->label() }}</div>
            </div>
        </div>

        <form method="POST" action="{{ route('demand-changes.store') }}" id="change-request-form">
            @csrf
            <input type="hidden" name="branch_demand_id" value="{{ $demand->id }}">
            <input type="hidden" name="type" id="type-input" value="{{ $type->value }}">

            <div class="p-3" id="amendment-section" @if ($type === \App\Enums\ChangeRequestType::Cancellation) style="display:none" @endif>
                <h6 class="mb-2">Proposed Demand Lines</h6>
                <p class="small text-muted">Edit quantities, units, items, dates or notes. Remove a row to delete that line; use "Add Line" for new items. Quantity increases leave the unallocated remainder for the normal allocation workflow — no stock is reserved automatically.</p>

                <div class="table-responsive">
                    <table class="table scm-table align-middle" id="lines-table">
                        <thead>
                            <tr>
                                <th style="width:32%">Item</th>
                                <th style="width:14%">Unit</th>
                                <th style="width:12%">Qty</th>
                                <th style="width:16%">Required Date</th>
                                <th>Notes</th>
                                <th style="width:5%"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($demand->items as $line)
                                <tr class="demand-line-row">
                                    <td>
                                        <input type="hidden" name="lines[{{ $loop->index }}][id]" value="{{ $line->id }}">
                                        <select name="lines[{{ $loop->index }}][item_id]" class="form-select form-select-sm item-select" required>
                                            @foreach ($items as $item)
                                                <option value="{{ $item->id }}" @selected($item->id === $line->item_id)>{{ $item->sku }} — {{ $item->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="lines[{{ $loop->index }}][unit_id]" class="form-select form-select-sm unit-select">
                                            @foreach ($units as $unit)
                                                <option value="{{ $unit->id }}" @selected($unit->id === $line->unit_id)>{{ $unit->abbreviation }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="number" name="lines[{{ $loop->index }}][requested_quantity]" class="form-control form-control-sm" step="0.0001" min="0.0001" value="{{ rtrim(rtrim(number_format((float) $line->requested_quantity, 4, '.', ''), '0'), '.') }}" required></td>
                                    <td><input type="date" name="lines[{{ $loop->index }}][required_date]" class="form-control form-control-sm" value="{{ $line->required_date?->toDateString() }}"></td>
                                    <td><input type="text" name="lines[{{ $loop->index }}][notes]" class="form-control form-control-sm" value="{{ $line->notes }}" maxlength="500"></td>
                                    <td><button type="button" class="btn btn-sm btn-light border text-danger remove-line" title="Remove line"><i class="bi bi-trash"></i></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <button type="button" class="btn btn-sm btn-outline-primary" id="add-line"><i class="bi bi-plus-lg me-1"></i> Add Line</button>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Period</label>
                        <input type="text" name="header[period]" class="form-control form-control-sm" value="{{ $demand->period }}" maxlength="50">
                    </div>
                    <div class="col-md-9">
                        <label class="form-label small mb-1">Demand Notes</label>
                        <input type="text" name="header[notes]" class="form-control form-control-sm" value="{{ $demand->notes }}" maxlength="2000">
                    </div>
                </div>
            </div>

            <div class="p-3" id="cancellation-section" @if ($type !== \App\Enums\ChangeRequestType::Cancellation) style="display:none" @endif>
                <div class="alert alert-warning small">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Cancelling <strong>{{ $demand->demand_number }}</strong> releases every outstanding stock reservation and cancels the demand permanently. This is blocked if any picking or dispatch activity has started.
                </div>
            </div>

            <div class="p-3 border-top">
                <label class="form-label small mb-1">Reason <span class="text-danger">*</span></label>
                <textarea name="reason" class="form-control" rows="3" required maxlength="1000" placeholder="Explain why this change is needed..."></textarea>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <a href="{{ route('demand-changes.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-sm btn-primary" id="submit-btn">Submit Request</button>
                </div>
            </div>
        </form>
    @else
        <div class="p-4">
            <x-empty-state icon="bi-pencil-square" title="Select a demand" message="Choose a submitted demand above to request an amendment or cancellation." />
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const typePicker = document.getElementById('type-picker');
    const typeInput = document.getElementById('type-input');
    const demandPicker = document.getElementById('demand-picker');

    if (typePicker && typeInput) {
        typePicker.addEventListener('change', function () {
            const params = new URLSearchParams(window.location.search);
            params.set('type', this.value);
            if (params.get('demand_id')) {
                window.location.search = params.toString();
            } else {
                typeInput.value = this.value;
            }
        });
    }

    if (demandPicker) {
        demandPicker.addEventListener('change', function () {
            if (!this.value) return;
            const params = new URLSearchParams(window.location.search);
            params.set('demand_id', this.value);
            window.location.search = params.toString();
        });
    }

    const tbody = document.querySelector('#lines-table tbody');
    const addBtn = document.getElementById('add-line');
    let nextIndex = {{ $demand ? $demand->items->count() : 0 }};

    function reindex() {
        tbody.querySelectorAll('tr').forEach((row, i) => {
            row.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']');
            });
        });
    }

    if (addBtn && tbody) {
        const itemOptions = @json($items->map(fn ($i) => ['id' => $i->id, 'label' => $i->sku.' — '.$i->name]));
        const unitOptions = @json($units->map(fn ($u) => ['id' => $u->id, 'label' => $u->abbreviation]));

        addBtn.addEventListener('click', function () {
            const tr = document.createElement('tr');
            tr.className = 'demand-line-row';
            tr.innerHTML =
                '<td><input type="hidden" name="lines[' + nextIndex + '][id]" value=""><select name="lines[' + nextIndex + '][item_id]" class="form-select form-select-sm item-select" required>' +
                itemOptions.map(o => '<option value="' + o.id + '">' + o.label + '</option>').join('') +
                '</select></td>' +
                '<td><select name="lines[' + nextIndex + '][unit_id]" class="form-select form-select-sm unit-select">' +
                unitOptions.map(o => '<option value="' + o.id + '">' + o.label + '</option>').join('') +
                '</select></td>' +
                '<td><input type="number" name="lines[' + nextIndex + '][requested_quantity]" class="form-control form-control-sm" step="0.0001" min="0.0001" value="1" required></td>' +
                '<td><input type="date" name="lines[' + nextIndex + '][required_date]" class="form-control form-control-sm"></td>' +
                '<td><input type="text" name="lines[' + nextIndex + '][notes]" class="form-control form-control-sm" maxlength="500"></td>' +
                '<td><button type="button" class="btn btn-sm btn-light border text-danger remove-line" title="Remove line"><i class="bi bi-trash"></i></button></td>';
            tbody.appendChild(tr);
            nextIndex++;
            reindex();
        });
    }

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-line');
        if (btn && tbody) {
            btn.closest('tr').remove();
            reindex();
        }
    });
})();
</script>
@endpush
