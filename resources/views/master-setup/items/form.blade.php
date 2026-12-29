@extends('layouts.app')

@section('title', $item->exists ? 'Edit Item' : 'Add Item')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('items.index') }}" class="text-decoration-none text-muted">Items</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $item->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$item->exists ? 'Edit Item: '.$item->sku : 'Add Item'" description="Configure SKU attributes, unit conversions, hierarchy, and replenishment limits." />

<div class="scm-card p-3 p-md-4">
    <form method="POST" action="{{ $item->exists ? route('items.update', $item) : route('items.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($item->exists) @method('PUT') @endif

        {{-- Basic Information --}}
        <h6 class="fw-semibold mb-3">Item Core Attributes</h6>
        <p class="text-muted small mb-3">Define standard identification, category, unit, and lifecycle status.</p>
        <div class="row mb-4">
            <div class="col-md-4">
                <x-form-input name="sku" label="SKU Code" :value="$item->sku" help="Auto-generated or customize manually." required />
            </div>
            <div class="col-md-8">
                <x-form-input name="name" label="Item Name" :value="$item->name" required />
            </div>
            <div class="col-md-4">
                <x-form-select name="category_id" label="Item Category" :options="$categories" :value="$item->category_id" required placeholder="Select category" />
            </div>
            <div class="col-md-4">
                <x-form-select name="unit_id" label="Base Unit of Measure" :options="$stockUnits" :value="$item->unit_id" required placeholder="Select base unit" />
            </div>
            <div class="col-md-4">
                <x-form-select name="classification" label="Item Classification" :options="$classifications" :value="$item->classification?->value ?? $item->classification" required placeholder="" />
            </div>
            <div class="col-md-4">
                <x-form-input name="barcode" label="Barcode / EAN / UPC" :value="$item->barcode" placeholder="Scannable barcode string" />
            </div>
            <div class="col-md-4">
                <x-form-input name="brand" label="Brand" :value="$item->brand" placeholder="Brand name" />
            </div>
            @if ($item->exists)
            <div class="col-md-4">
                <div class="mb-3">
                    <label for="lifecycle_status" class="form-label">Lifecycle Status</label>
                    <select name="lifecycle_status" id="lifecycle_status" class="form-select">
                        <option value="active" @selected(old('lifecycle_status', $item->lifecycle_status ?? 'active') === 'active')>Active</option>
                        <option value="inactive" @selected(old('lifecycle_status', $item->lifecycle_status ?? 'active') === 'inactive')>Inactive</option>
                        <option value="discontinued" @selected(old('lifecycle_status', $item->lifecycle_status ?? 'active') === 'discontinued')>Discontinued</option>
                    </select>
                </div>
            </div>
            @endif
            <div class="col-md-8">
                <div class="mb-3">
                    <label for="image" class="form-label">Item Image (Optional)</label>
                    <input type="file" name="image" id="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
                    @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="col-12">
                <div class="mb-3">
                    <label for="description" class="form-label">Item Description</label>
                    <textarea name="description" id="description" rows="2" class="form-control @error('description') is-invalid @enderror">{{ old('description', $item->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- Hierarchy & Stock Relationship --}}
        <hr class="my-4">
        <h6 class="fw-semibold mb-3">Hierarchy & Stock Relationship</h6>
        <p class="text-muted small mb-3">Use a parent item for a product family, then add brand/pack variants or a separate packaging SKU below it.</p>
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="mb-3">
                    <label for="item_role" class="form-label">Item Role</label>
                    <select name="item_role" id="item_role" class="form-select">
                        <option value="standalone" @selected(old('item_role', $item->item_role ?? 'standalone') === 'standalone')>Standalone stock SKU</option>
                        <option value="parent" @selected(old('item_role', $item->item_role ?? 'standalone') === 'parent')">Parent / product family</option>
                        <option value="variant" @selected(old('item_role', $item->item_role ?? 'standalone') === 'variant')">Brand or pack variant</option>
                        <option value="packaging" @selected(old('item_role', $item->item_role ?? 'standalone') === 'packaging')">Separate packaging SKU</option>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <x-form-select name="parent_item_id" label="Parent Item" :options="$parentItems" :value="$item->parent_item_id" placeholder="No parent" />
            </div>
            <div class="col-md-4">
                <x-form-input name="parent_unit_factor" label="Parent units represented by one SKU unit" type="number" step="0.000001" min="0.000001" :value="$item->parent_unit_factor ?? 1" help="e.g. 1 carton of 24 = 24 parent units." />
            </div>
            <div class="col-md-4">
                <x-form-select name="packaging_content_item_id" label="SKU Contents when packaging is opened" :options="$stockItems" :value="$item->packaging_content_item_id" placeholder="Select content SKU" />
            </div>
            <div class="col-md-4">
                <x-form-input name="pack_break_quantity" label="Content quantity per packaging SKU" type="number" step="0.000001" min="0.000001" :value="$item->pack_break_quantity" help="Units added when one pack breaks." />
            </div>
        </div>

        {{-- Brand, Packaging & Physical Specs --}}
        <hr class="my-4">
        <h6 class="fw-semibold mb-3">Brand, Packaging & Dimensions</h6>
        <p class="text-muted small mb-3">Specify physical attributes, tare weights, barcodes, and quality control requirements.</p>
        <div class="row mb-4">
            <div class="col-md-4">
                <x-form-input name="pack_size_quantity" label="Pack Size Quantity" type="number" step="0.001" min="0.001" :value="$item->pack_size_quantity" />
            </div>
            <div class="col-md-4">
                <x-form-select name="pack_size_unit_id" label="Pack Size Unit" :options="$units" :value="$item->pack_size_unit_id" placeholder="No pack unit" />
            </div>
            <div class="col-md-4">
                <x-form-input name="net_weight" label="Net Weight" type="number" step="0.001" min="0" :value="$item->net_weight" />
            </div>
            <div class="col-md-4">
                <x-form-input name="gross_weight" label="Gross Weight" type="number" step="0.001" min="0" :value="$item->gross_weight" />
            </div>
            <div class="col-md-4">
                <x-form-select name="weight_unit_id" label="Weight Unit" :options="$weightUnits" :value="$item->weight_unit_id" placeholder="Select weight unit" />
            </div>
        </div>

        {{-- Purchase Unit Conversion --}}
        <hr class="my-4">
        <h6 class="fw-semibold mb-3">Purchase Unit Conversion</h6>
        <p class="text-muted small mb-3">Leave purchase unit blank when orders and inventory use the exact same unit.</p>
        <div class="row mb-4">
            <div class="col-md-4">
                <x-form-select name="purchase_unit_id" label="Purchase Order Unit" :options="$units" :value="$item->purchase_unit_id" placeholder="Same as base unit" />
            </div>
            <div class="col-md-4">
                <x-form-input name="purchase_conversion_factor" label="Base units per purchase unit" type="number" step="0.000001" min="0.000001" :value="$item->purchase_conversion_factor" help="e.g. 1 carton = 24 base bottles." />
            </div>
        </div>

        {{-- Sales Price --}}
        <hr class="my-4">
        <h6 class="fw-semibold mb-3">Sales Price</h6>
        <p class="text-muted small mb-3">Used as the starting price on individual pre-orders. Staff can adjust the price for each order.</p>
        <div class="row mb-4">
            <div class="col-md-4">
                <x-form-input name="default_sale_price" label="Default sale price" type="number" step="0.0001" min="0" :value="$item->default_sale_price" placeholder="0.0000" />
            </div>
        </div>

        {{-- Planning Thresholds --}}
        <hr class="my-4">
        <h6 class="fw-semibold mb-3">Planning Thresholds</h6>
        <div class="row mb-4">
            <div class="col-md-4">
                <x-form-input name="min_stock_level" label="Minimum Stock Level" type="number" step="0.001" min="0" :value="$item->min_stock_level" required />
            </div>
            <div class="col-md-4">
                <x-form-input name="reorder_level" label="Reorder Level" type="number" step="0.001" min="0" :value="$item->reorder_level" required />
            </div>
            <div class="col-md-4">
                <x-form-input name="max_stock_level" label="Maximum Stock Level" type="number" step="0.001" min="0" :value="$item->max_stock_level" required />
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $item->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $item->exists ? 'Update Item' : 'Create Item' }}</button>
            <a href="{{ route('items.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
