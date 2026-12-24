@extends('layouts.app')

@section('title', 'Print Labels')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Print Labels</li>
@endsection

@section('content')
<x-page-header title="Print Labels" description="Generate printable item, batch and location labels with scannable barcodes." />

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="scm-card">
            <div class="card-body p-4">
                @if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif
                <form method="POST" action="{{ route('warehouse.labels.print') }}" target="_blank">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="label-type" class="form-label">Label Type <span class="text-danger">*</span></label>
                            <select name="label_type" id="label-type" class="form-select" required>
                                @foreach ($types as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Size <span class="text-danger">*</span></label>
                            <select name="label_size" class="form-select">
                                @foreach ($sizes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Quantity <span class="text-danger">*</span></label>
                            <input type="number" name="quantity" class="form-control" value="1" min="1" max="200" required>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-6" data-for="item">
                            <label class="form-label">Item <span class="text-danger">*</span></label>
                            <select name="item_id" class="form-select">
                                <option value="">— select —</option>
                                @foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->sku }} — {{ $item->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6" data-for="batch">
                            <label class="form-label">Batch <span class="text-danger">*</span></label>
                            <select name="inventory_batch_id" class="form-select">
                                <option value="">— select —</option>
                                @foreach ($batches as $b)<option value="{{ $b->id }}">{{ $b->batch_number }} — {{ $b->item->sku }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6" data-for="bin">
                            <label class="form-label">Bin <span class="text-danger">*</span></label>
                            <select name="warehouse_bin_id" class="form-select">
                                <option value="">— select —</option>
                                @foreach ($bins as $b)<option value="{{ $b->id }}">{{ $b->warehouse->name ?? '' }} / {{ $b->fullCode() }} — {{ $b->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6" data-for="rack">
                            <label class="form-label">Rack <span class="text-danger">*</span></label>
                            <select name="rack_id" class="form-select">
                                <option value="">— select —</option>
                                @foreach ($bins->pluck('rack')->filter()->unique('id') as $rack)
                                    <option value="{{ $rack->id }}">{{ $rack->warehouse->name ?? '' }} / {{ $rack->zone->code ?? '' }} / {{ $rack->code }} — {{ $rack->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6" data-for="location">
                            <label class="form-label">Warehouse <span class="text-danger">*</span></label>
                            <select name="warehouse_id" class="form-select">
                                <option value="">— select —</option>
                                @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->code }} — {{ $w->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <p class="form-text mb-0" id="label-hint">The selected record's name, code and barcode will appear on each label.</p>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button class="btn btn-primary"><i class="bi bi-printer me-1"></i> Open Print Preview</button>
                        <span class="text-muted small align-self-center">Opens a printable sheet in a new tab.</span>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const typeSel = document.getElementById('label-type');
    const hints = {
        item: 'Item labels show the item name, SKU and its primary barcode.',
        batch: 'Batch labels show the item, batch number and expiry date where available.',
        bin: 'Bin labels show the full location code (warehouse / zone / rack / bin).',
        rack: 'Rack labels show the rack code within its zone and warehouse.',
        location: 'Warehouse labels show the warehouse name, code and type.'
    };
    const hint = document.getElementById('label-hint');
    function toggle() {
        const t = typeSel.value;
        document.querySelectorAll('[data-for]').forEach(el => {
            const show = el.dataset.for === t;
            el.style.display = show ? '' : 'none';
            el.querySelectorAll('select').forEach(s => { s.disabled = !show; });
        });
        hint.textContent = hints[t] || '';
    }
    typeSel.addEventListener('change', toggle);
    toggle();
})();
</script>
@endsection
