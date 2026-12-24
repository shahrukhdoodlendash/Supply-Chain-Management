@extends('layouts.app')

@section('title', 'Barcode Lookup')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.barcodes.index') }}" class="text-decoration-none">Barcode Links</a></li>
    <li class="breadcrumb-item active" aria-current="page">Lookup</li>
@endsection

@section('content')
<x-page-header title="Barcode Lookup" description="Resolve a scanned barcode to its item, batch or location." />

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="scm-card">
            <div class="card-body">
                <div class="input-group input-group-lg mb-3">
                    <input type="text" id="barcode-input" class="form-control font-monospace" placeholder="Scan or type barcode and press Enter" autofocus>
                    <button class="btn btn-primary" id="lookup-btn">Lookup</button>
                </div>
                <div id="lookup-result"></div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const input = document.getElementById('barcode-input');
    const result = document.getElementById('lookup-result');
    async function lookup() {
        const code = input.value.trim();
        if (!code) return;
        result.innerHTML = '<div class="text-muted">Searching…</div>';
        const res = await fetch('{{ route('warehouse.barcodes.api.lookup') }}?code=' + encodeURIComponent(code), {headers: {'Accept': 'application/json'}});
        const data = await res.json();
        if (!data.found) {
            result.innerHTML = '<div class="alert alert-warning mb-0">No active barcode found for <code>'+code+'</code>.</div>';
            return;
        }
        let html = '<div class="alert alert-success"><strong>'+data.type_label+'</strong><br><code class="fs-5">'+code+'</code></div>';
        html += '<table class="table scm-table">';
        if (data.item) html += '<tr><th>Item</th><td>'+data.item.sku+' — '+data.item.name+'</td></tr>';
        if (data.batch) html += '<tr><th>Batch</th><td>'+data.batch.number+(data.batch.expires_at ? ' (exp '+data.batch.expires_at+')' : '')+'</td></tr>';
        if (data.warehouse) html += '<tr><th>Warehouse</th><td>'+data.warehouse+'</td></tr>';
        if (data.location) html += '<tr><th>Location</th><td>'+data.location+'</td></tr>';
        if (data.supplier) html += '<tr><th>Supplier</th><td>'+data.supplier+'</td></tr>';
        html += '</table>';
        result.innerHTML = html;
        input.select();
    }
    document.getElementById('lookup-btn').addEventListener('click', lookup);
    input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); lookup(); } });
    input.focus();
})();
</script>
@endsection
