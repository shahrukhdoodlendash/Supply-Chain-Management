@extends('layouts.app')

@section('title', 'Units of Measurement')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item active" aria-current="page">Units</li>
@endsection

@section('content')
<x-page-header title="Units of Measurement" description="Define standardized units used across the item catalog.">
    <x-slot:actions>
        @can('units.create')
            <a href="{{ route('units.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Unit
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('units.index') }}" class="row g-2 align-items-center">
            <div class="col-md-5 col-lg-4">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search unit name or abbreviation...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if ($search !== '' || $status)
                    <a href="{{ route('units.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Abbreviation</th>
                    <th>Unit Name</th>
                    <th>Base Unit / Conversion</th>
                    <th>Items Using</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($units as $unit)
                    <tr>
                        <td class="fw-semibold">{{ $unit->abbreviation }}</td>
                        <td>{{ $unit->name }}</td>
                        <td class="small text-muted">
                            @if ($unit->baseUnit)
                                1 {{ $unit->abbreviation }} = {{ rtrim(rtrim((string) $unit->conversion_factor, '0'), '.') }} {{ $unit->baseUnit->abbreviation }}
                            @else
                                Base unit
                            @endif
                        </td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $unit->items_count }}</span></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$unit->is_active" :target="'unit-'.$unit->id" />
                                @can('units.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($unit->is_active) data-toggle-status-url="{{ route('units.toggle-status', $unit) }}" data-status-target="unit-{{ $unit->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('units.show', $unit) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('units.edit')
                                <a href="{{ route('units.edit', $unit) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('units.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('units.destroy', $unit) }}"
                                    data-confirm-title="Delete Unit"
                                    data-confirm-message="Are you sure you want to delete {{ $unit->name }}?"
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-rulers" title="No units found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($units->hasPages())
        <div class="px-3 py-2 border-top">{{ $units->links() }}</div>
    @endif
</div>
@endsection
