@extends('layouts.app')

@section('title', 'Items & PAR Targets')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item active" aria-current="page">Items &amp; PAR Targets</li>
@endsection

@section('content')
<x-page-header title="Items &amp; PAR Targets" description="Define Periodic Automatic Replenishment targets per item and warehouse. These are planning targets, not actual stock balances.">
    <x-slot:actions>
        @can('par_targets.create')
            <a href="{{ route('par-targets.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add PAR Target
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('par-targets.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4 col-lg-3">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search item or warehouse...">
            </div>
            <div class="col-md-3 col-lg-3">
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All Items</option>
                    @foreach ($items as $id => $label)
                        <option value="{{ $id }}" @selected((string) $itemId === (string) $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    @foreach ($warehouses as $id => $label)
                        <option value="{{ $id }}" @selected((string) $warehouseId === (string) $id)>{{ $label }}</option>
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
                @if ($search !== '' || $itemId || $warehouseId || $status)
                    <a href="{{ route('par-targets.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Warehouse</th>
                    <th>PAR Target</th>
                    <th>Min</th>
                    <th>Reorder</th>
                    <th>Max</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($parTargets as $target)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $target->item?->name }}</div>
                            <div class="text-muted small">{{ $target->item?->sku }}</div>
                        </td>
                        <td>
                            <div class="fw-medium">{{ $target->warehouse?->name }}</div>
                            <div class="text-muted small">{{ $target->warehouse?->code }}</div>
                        </td>
                        <td class="fw-semibold">{{ rtrim(rtrim((string) $target->par_target, '0'), '.') ?: '0' }} <span class="text-muted small fw-normal">{{ $target->item?->unit?->abbreviation }}</span></td>
                        <td class="small">{{ rtrim(rtrim((string) $target->min_quantity, '0'), '.') ?: '0' }}</td>
                        <td class="small">{{ rtrim(rtrim((string) $target->reorder_threshold, '0'), '.') ?: '0' }}</td>
                        <td class="small">{{ rtrim(rtrim((string) $target->max_quantity, '0'), '.') ?: '0' }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$target->is_active" :target="'par-'.$target->id" />
                                @can('par_targets.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($target->is_active) data-toggle-status-url="{{ route('par-targets.toggle-status', $target) }}" data-status-target="par-{{ $target->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('par-targets.show', $target) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('par_targets.edit')
                                <a href="{{ route('par-targets.edit', $target) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('par_targets.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('par-targets.destroy', $target) }}"
                                    data-confirm-title="Delete PAR Target"
                                    data-confirm-message="Are you sure you want to delete this PAR target configuration?"
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty-state icon="bi-sliders" title="No PAR targets configured" message="Create a PAR configuration to link items with warehouse replenishment targets." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($parTargets->hasPages())
        <div class="px-3 py-2 border-top">{{ $parTargets->links() }}</div>
    @endif
</div>
@endsection
