@extends('layouts.app')

@section('title', 'Putaway')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Putaway</li>
@endsection

@section('content')
<x-page-header title="Putaway" description="Place QC-accepted stock into storage locations.">
    <x-slot:actions>
        <a href="{{ route('warehouse.putaway.history') }}" class="btn btn-outline-secondary btn-sm">Putaway History</a>
    </x-slot:actions>
</x-page-header>

<div class="scm-card mb-3">
    <div class="card-body p-3">
        <form method="GET" action="{{ route('warehouse.putaway.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected($warehouseId == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>
</div>

<div class="scm-card">
    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>GRN</th>
                    <th>Item</th>
                    <th>Warehouse</th>
                    <th class="text-end">Accepted</th>
                    <th class="text-end">Putaway Done</th>
                    <th class="text-end">Remaining</th>
                    <th style="min-width:340px;">Assign Bin &amp; Quantity</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php $ri = $row['receipt_item']; $remaining = max(0, $row['eligible'] - $row['putaway']); @endphp
                    <tr>
                        <td class="fw-semibold">{{ $row['grn']->grn_number }}</td>
                        <td>
                            <div class="fw-semibold">{{ $ri->item->sku }}</div>
                            <div class="text-muted small">{{ $ri->item->name }}</div>
                        </td>
                        <td>{{ $row['grn']->warehouse->name ?? '—' }}</td>
                        <td class="text-end">{{ number_format((float) $row['eligible'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['putaway'], 3) }}</td>
                        <td class="text-end fw-semibold text-primary">{{ number_format($remaining, 3) }}</td>
                        <td>
                            @can('putaway.execute')
                            <form method="POST" action="{{ route('warehouse.putaway.store', $ri) }}" class="d-flex gap-2 align-items-center putaway-form" data-warehouse="{{ $row['grn']->warehouse_id }}">
                                @csrf
                                <select name="warehouse_bin_id" class="form-select form-select-sm" style="max-width:230px;" required disabled>
                                    <option value="">— select bin —</option>
                                </select>
                                <input type="number" name="quantity" step="0.001" min="0.001" max="{{ $remaining }}" class="form-control form-control-sm" style="max-width:110px;" value="{{ number_format($remaining, 3, '.', '') }}" required>
                                <button class="btn btn-primary btn-sm">Put Away</button>
                            </form>
                            @else
                                <span class="text-muted small">No permission</span>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="bi-boxes" title="Putaway queue is clear" message="No QC-accepted stock is waiting for putaway." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    const cache = {};
    document.querySelectorAll('.putaway-form').forEach(function (form) {
        const select = form.querySelector('select[name="warehouse_bin_id"]');
        const wh = form.dataset.warehouse;
        function loadBins() {
            if (!wh) return;
            if (!cache[wh]) {
                cache[wh] = fetch('{{ url('warehouse/putaway/api/warehouses') }}/' + wh + '/bins', {headers: {'Accept': 'application/json'}})
                    .then(r => r.json());
            }
            cache[wh].then(function (bins) {
                select.innerHTML = '<option value="">— select bin —</option>';
                bins.forEach(function (b) {
                    const opt = document.createElement('option');
                    opt.value = b.id; opt.textContent = b.label;
                    select.appendChild(opt);
                });
                select.disabled = false;
            });
        }
        loadBins();
    });
})();
</script>
@endsection
