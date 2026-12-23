@extends('layouts.app')

@section('title', $item->sku.' — Item Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('items.index') }}" class="text-decoration-none text-muted">Items</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $item->sku }}</li>
@endsection

@section('content')
<x-page-header :title="$item->name" :description="'SKU: '.$item->sku.' &middot; '.$item->classification?->label()">
    <x-slot:actions>
        @can('par_targets.create')
            <a href="{{ route('par-targets.create', ['item_id' => $item->id]) }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-sliders me-1"></i> Set PAR Target
            </a>
        @endcan
        @can('items.edit')
            <a href="{{ route('items.edit', $item) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        <a href="{{ route('items.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="scm-card p-3 p-md-4 mb-3">
            <h6 class="fw-semibold mb-3">Master Specification</h6>
            <div class="row g-3">
                @if ($item->image_url)
                    <div class="col-auto">
                        <img src="{{ $item->image_url }}" alt="{{ $item->name }}" class="rounded border" style="width:96px;height:96px;object-fit:cover;">
                    </div>
                @endif
                <div class="col">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4 text-muted">SKU</dt>
                        <dd class="col-sm-8 fw-semibold">{{ $item->sku }}</dd>
                        <dt class="col-sm-4 text-muted">Category</dt>
                        <dd class="col-sm-8">{{ $item->category?->name ?? '—' }}</dd>
                        <dt class="col-sm-4 text-muted">Classification</dt>
                        <dd class="col-sm-8"><span class="scm-badge scm-badge-neutral">{{ $item->classification?->label() }}</span></dd>
                        <dt class="col-sm-4 text-muted">Unit of Measurement</dt>
                        <dd class="col-sm-8">{{ $item->unit?->name }} ({{ $item->unit?->abbreviation }})</dd>
                        <dt class="col-sm-4 text-muted">Barcode</dt>
                        <dd class="col-sm-8">{{ $item->barcode ?: '—' }}</dd>
                        <dt class="col-sm-4 text-muted">Status</dt>
                        <dd class="col-sm-8"><x-status-badge :active="$item->is_active" /></dd>
                        <dt class="col-sm-4 text-muted">Description</dt>
                        <dd class="col-sm-8 mb-0">{{ $item->description ?: '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="scm-card">
            <div class="scm-card-header">
                <h6 class="fw-semibold mb-0">Warehouse PAR Targets</h6>
            </div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Warehouse</th>
                            <th>PAR Target</th>
                            <th>Min</th>
                            <th>Reorder</th>
                            <th>Max</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($item->parTargets as $target)
                            <tr>
                                <td class="fw-medium">{{ $target->warehouse?->name }} <span class="text-muted small">({{ $target->warehouse?->code }})</span></td>
                                <td class="fw-semibold">{{ rtrim(rtrim((string) $target->par_target, '0'), '.') ?: '0' }}</td>
                                <td>{{ rtrim(rtrim((string) $target->min_quantity, '0'), '.') ?: '0' }}</td>
                                <td>{{ rtrim(rtrim((string) $target->reorder_threshold, '0'), '.') ?: '0' }}</td>
                                <td>{{ rtrim(rtrim((string) $target->max_quantity, '0'), '.') ?: '0' }}</td>
                                <td><x-status-badge :active="$target->is_active" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted small py-3">No PAR targets configured for this item yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="scm-card p-3 mb-3">
            <h6 class="fw-semibold mb-3">Default Thresholds</h6>
            <div class="d-flex justify-content-between py-1 border-bottom small">
                <span class="text-muted">Minimum Stock</span>
                <span class="fw-semibold">{{ rtrim(rtrim((string) $item->min_stock_level, '0'), '.') ?: '0' }} {{ $item->unit?->abbreviation }}</span>
            </div>
            <div class="d-flex justify-content-between py-1 border-bottom small">
                <span class="text-muted">Reorder Level</span>
                <span class="fw-semibold">{{ rtrim(rtrim((string) $item->reorder_level, '0'), '.') ?: '0' }} {{ $item->unit?->abbreviation }}</span>
            </div>
            <div class="d-flex justify-content-between py-1 small">
                <span class="text-muted">Maximum Stock</span>
                <span class="fw-semibold">{{ rtrim(rtrim((string) $item->max_stock_level, '0'), '.') ?: '0' }} {{ $item->unit?->abbreviation }}</span>
            </div>
        </div>

        <div class="scm-card p-3">
            <h6 class="fw-semibold mb-3">Item History</h6>
            <ul class="list-unstyled mb-0 small">
                @forelse ($item->activityLogs->take(8) as $log)
                    <li class="pb-2 mb-2 border-bottom">
                        <div class="fw-medium">{{ $log->description }}</div>
                        <div class="text-muted" style="font-size:0.74rem;">{{ $log->user?->name ?? 'System' }} &middot; {{ $log->created_at->diffForHumans() }}</div>
                    </li>
                @empty
                    <li class="text-muted">No recorded changes yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
