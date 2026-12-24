@extends('layouts.app')

@section('title', 'Zones, Racks & Bins')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Zones, Racks & Bins</li>
@endsection

@section('content')
<x-page-header title="Zones, Racks & Bins" description="Hierarchical storage locations: Warehouse → Zone → Rack → Bin.">
    <x-slot:actions>
        @can('locations.manage')
            <a href="{{ route('warehouse.locations.zones.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Zone
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card mb-3">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('warehouse.locations.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected($warehouseId === $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>
</div>

@forelse ($zones as $zone)
    <div class="scm-card mb-3">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <div>
                <span class="fw-semibold">{{ $zone->code }} — {{ $zone->name }}</span>
                @unless ($zone->is_active)
                    <span class="scm-badge scm-badge-danger ms-2">Inactive</span>
                @endunless
                @if ($zone->description)
                    <div class="text-muted small">{{ $zone->description }}</div>
                @endif
            </div>
            <div class="d-flex gap-2">
                @can('locations.manage')
                    <a href="{{ route('warehouse.locations.racks.create', $zone) }}" class="btn btn-outline-primary btn-sm">+ Rack</a>
                    <a href="{{ route('warehouse.locations.zones.edit', $zone) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                @endcan
            </div>
        </div>
        <div class="table-responsive">
            <table class="table scm-table mb-0">
                <thead>
                    <tr>
                        <th>Rack</th>
                        <th>Bins</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($zone->racks as $rack)
                        <tr>
                            <td>
                                <span class="fw-semibold">{{ $rack->code }}</span> — {{ $rack->name }}
                                @unless ($rack->is_active)
                                    <span class="scm-badge scm-badge-danger ms-1">Inactive</span>
                                @endunless
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach ($rack->bins as $bin)
                                        <span class="badge bg-light text-dark border {{ $bin->is_active ? '' : 'text-muted text-decoration-line-through' }}"
                                              title="{{ $bin->bin_type->label() }}{{ $bin->capacity ? ' · Cap: '.$bin->capacity : '' }}">
                                            {{ $bin->code }}@if($bin->name !== $bin->code) ({{ $bin->name }})@endif
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                @if ($rack->is_active)
                                    <span class="scm-badge scm-badge-success">Active</span>
                                @else
                                    <span class="scm-badge scm-badge-danger">Inactive</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @can('locations.manage')
                                    <a href="{{ route('warehouse.locations.bins.create', $rack) }}" class="btn btn-outline-primary btn-sm">+ Bin</a>
                                    <a href="{{ route('warehouse.locations.racks.edit', $rack) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                    <form method="POST" action="{{ route('warehouse.locations.racks.destroy', $rack) }}" class="d-inline" data-confirm-action data-confirm-method="DELETE" data-confirm-message="Delete rack {{ $rack->code }}?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-outline-danger btn-sm">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-muted text-center py-3">No racks in this zone.</td></tr>
                    @endforelse
                    @foreach ($zone->bins->where('warehouse_rack_id', null) as $bin)
                        <tr>
                            <td colspan="2" class="text-muted">Unracked bin: <strong>{{ $bin->code }}</strong> — {{ $bin->name }}</td>
                            <td><span class="scm-badge scm-badge-{{ $bin->is_active ? 'success' : 'danger' }}">{{ $bin->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="text-end">
                                @can('locations.manage')
                                    <a href="{{ route('warehouse.locations.bins.edit', $bin) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@empty
    <div class="scm-card">
        <x-empty-state icon="bi-diagram-3" title="No zones yet" message="Create your first zone to start organizing storage locations." />
    </div>
@endforelse
@endsection
