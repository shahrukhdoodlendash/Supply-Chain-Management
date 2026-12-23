@extends('layouts.app')

@section('title', 'Items')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item active" aria-current="page">Items</li>
@endsection

@section('content')
<x-page-header title="Items Catalog" description="Centralized master catalog of materials and products. Stock balances are tracked separately in inventory modules.">
    <x-slot:actions>
        <a href="{{ route('items.export') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-download me-1"></i> Export CSV
        </a>
        @can('items.create')
            <a href="{{ route('items.import-template') }}" class="btn btn-outline-secondary btn-sm" title="Download CSV import template">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Import Template
            </a>
            <a href="{{ route('items.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Item
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('items.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4 col-lg-3">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search SKU, name, barcode...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    @foreach ($categories as $id => $name)
                        <option value="{{ $id }}" @selected((string) $categoryId === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="classification" class="form-select form-select-sm">
                    <option value="">All Classifications</option>
                    @foreach ($classifications as $val => $label)
                        <option value="{{ $val }}" @selected($classification === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-lg-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if ($search !== '' || $categoryId || $classification || $status)
                    <a href="{{ route('items.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th>Classification</th>
                    <th>Unit</th>
                    <th>Min / Reorder / Max</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                @if ($item->image_url)
                                    <img src="{{ $item->image_url }}" alt="{{ $item->name }}" class="scm-item-thumb">
                                @else
                                    <span class="scm-item-thumb"><i class="bi bi-box"></i></span>
                                @endif
                                <div>
                                    <a href="{{ route('items.show', $item) }}" class="fw-semibold text-dark text-decoration-none">{{ $item->name }}</a>
                                    @if ($item->barcode)
                                        <div class="text-muted" style="font-size:0.74rem;"><i class="bi bi-upc-scan me-1"></i>{{ $item->barcode }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="fw-medium text-nowrap">{{ $item->sku }}</td>
                        <td class="small">{{ $item->category?->name ?? '—' }}</td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $item->classification?->label() }}</span></td>
                        <td class="small">{{ $item->unit?->abbreviation ?? '—' }}</td>
                        <td class="small text-muted text-nowrap">
                            {{ rtrim(rtrim((string) $item->min_stock_level, '0'), '.') ?: '0' }} /
                            {{ rtrim(rtrim((string) $item->reorder_level, '0'), '.') ?: '0' }} /
                            {{ rtrim(rtrim((string) $item->max_stock_level, '0'), '.') ?: '0' }}
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$item->is_active" :target="'item-'.$item->id" />
                                @can('items.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($item->is_active) data-toggle-status-url="{{ route('items.toggle-status', $item) }}" data-status-target="item-{{ $item->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('items.show', $item) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('items.edit')
                                <a href="{{ route('items.edit', $item) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('items.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('items.destroy', $item) }}"
                                    data-confirm-title="Delete Item"
                                    data-confirm-message="Are you sure you want to delete {{ $item->sku }} — {{ $item->name }}?"
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty-state icon="bi-box-seam" title="No items found" message="Start building your master catalog by adding items." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($items->hasPages())
        <div class="px-3 py-2 border-top">{{ $items->links() }}</div>
    @endif
</div>
@endsection
