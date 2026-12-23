@extends('layouts.app')

@section('title', 'Cities')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item active" aria-current="page">Cities</li>
@endsection

@section('content')
<x-page-header title="Cities" description="Maintain standardized city master records for warehouses, branches, and vendors.">
    <x-slot:actions>
        @can('cities.create')
            <a href="{{ route('cities.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add City
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('cities.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4 col-lg-3">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search code, city, state, country...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="country" class="form-select form-select-sm">
                    <option value="">All Countries</option>
                    @foreach ($countries as $countryName)
                        <option value="{{ $countryName }}" @selected($country === $countryName)>{{ $countryName }}</option>
                    @endforeach
                </select>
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
                @if ($search !== '' || $country !== '' || $status)
                    <a href="{{ route('cities.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>City Name</th>
                    <th>State / Province</th>
                    <th>Country</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cities as $city)
                    <tr>
                        <td class="fw-semibold">{{ $city->code ?: '—' }}</td>
                        <td>
                            <a href="{{ route('cities.show', $city) }}" class="text-dark fw-medium text-decoration-none">{{ $city->name }}</a>
                        </td>
                        <td class="small text-muted">{{ $city->state_province ?: '—' }}</td>
                        <td class="small">{{ $city->country }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$city->is_active" :target="'city-'.$city->id" />
                                @can('cities.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            role="switch"
                                            @checked($city->is_active)
                                            data-toggle-status-url="{{ route('cities.toggle-status', $city) }}"
                                            data-status-target="city-{{ $city->id }}"
                                            title="Toggle active status"
                                        >
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('cities.show', $city) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('cities.edit')
                                <a href="{{ route('cities.edit', $city) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('cities.delete')
                                <button
                                    type="button"
                                    class="btn btn-sm btn-light border text-danger"
                                    title="Delete"
                                    data-confirm-action="{{ route('cities.destroy', $city) }}"
                                    data-confirm-title="Delete City"
                                    data-confirm-message="Are you sure you want to delete {{ $city->name }}?"
                                    data-confirm-button="Delete"
                                ><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6"><x-empty-state icon="bi-geo-alt" title="No cities found" /></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($cities->hasPages())
        <div class="px-3 py-2 border-top">{{ $cities->links() }}</div>
    @endif
</div>
@endsection
