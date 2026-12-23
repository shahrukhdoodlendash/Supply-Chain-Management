@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">Dashboard</li>
@endsection

@section('content')
<x-page-header
    title="Dashboard"
    description="Overview of your supply chain master setup and system configuration."
/>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="scm-kpi-card">
            <div class="d-flex align-items-center justify-content-between">
                <span class="scm-kpi-icon"><i class="bi bi-box-seam"></i></span>
                @can('items.view')
                    <a href="{{ route('items.index') }}" class="text-muted small text-decoration-none"><i class="bi bi-arrow-up-right"></i></a>
                @endcan
            </div>
            <div class="scm-kpi-value">{{ number_format($stats['total_items']) }}</div>
            <div class="scm-kpi-label">Total Items</div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl-2">
        <div class="scm-kpi-card">
            <div class="d-flex align-items-center justify-content-between">
                <span class="scm-kpi-icon"><i class="bi bi-buildings"></i></span>
                @can('warehouses.view')
                    <a href="{{ route('warehouses.index') }}" class="text-muted small text-decoration-none"><i class="bi bi-arrow-up-right"></i></a>
                @endcan
            </div>
            <div class="scm-kpi-value">{{ number_format($stats['active_warehouses']) }}</div>
            <div class="scm-kpi-label">Active Warehouses</div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl-2">
        <div class="scm-kpi-card">
            <div class="d-flex align-items-center justify-content-between">
                <span class="scm-kpi-icon"><i class="bi bi-currency-exchange"></i></span>
                @can('currencies.view')
                    <a href="{{ route('currencies.index') }}" class="text-muted small text-decoration-none"><i class="bi bi-arrow-up-right"></i></a>
                @endcan
            </div>
            <div class="scm-kpi-value">{{ number_format($stats['total_currencies']) }}</div>
            <div class="scm-kpi-label">Total Currencies</div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl-2">
        <div class="scm-kpi-card">
            <div class="d-flex align-items-center justify-content-between">
                <span class="scm-kpi-icon"><i class="bi bi-rulers"></i></span>
                @can('units.view')
                    <a href="{{ route('units.index') }}" class="text-muted small text-decoration-none"><i class="bi bi-arrow-up-right"></i></a>
                @endcan
            </div>
            <div class="scm-kpi-value">{{ number_format($stats['total_units']) }}</div>
            <div class="scm-kpi-label">Total Units</div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl-2">
        <div class="scm-kpi-card">
            <div class="d-flex align-items-center justify-content-between">
                <span class="scm-kpi-icon"><i class="bi bi-people"></i></span>
                @can('users.view')
                    <a href="{{ route('users.index') }}" class="text-muted small text-decoration-none"><i class="bi bi-arrow-up-right"></i></a>
                @endcan
            </div>
            <div class="scm-kpi-value">{{ number_format($stats['total_users']) }}</div>
            <div class="scm-kpi-label">Total Users</div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl-2">
        <div class="scm-kpi-card">
            <div class="d-flex align-items-center justify-content-between">
                <span class="scm-kpi-icon"><i class="bi bi-sliders"></i></span>
                @can('par_targets.view')
                    <a href="{{ route('par-targets.index') }}" class="text-muted small text-decoration-none"><i class="bi bi-arrow-up-right"></i></a>
                @endcan
            </div>
            <div class="scm-kpi-value">{{ number_format($stats['active_par_configs']) }}</div>
            <div class="scm-kpi-label">Active PAR Configs</div>
        </div>
    </div>
</div>

<div class="scm-card">
    <div class="scm-card-header">
        <h6 class="fw-semibold mb-0">Recent Activity</h6>
        <span class="text-muted small">Latest 10 system events</span>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Module</th>
                    <th>Action</th>
                    <th>Description</th>
                    <th>User</th>
                    <th>When</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentActivities as $activity)
                    <tr>
                        <td><span class="scm-badge scm-badge-neutral text-capitalize">{{ str_replace('_', ' ', $activity->module) }}</span></td>
                        <td class="small text-muted text-capitalize">{{ str_replace('_', ' ', $activity->action) }}</td>
                        <td class="small">{{ $activity->description }}</td>
                        <td class="small">{{ $activity->user?->name ?? 'System' }}</td>
                        <td class="small text-muted text-nowrap">{{ $activity->created_at->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <x-empty-state
                                icon="bi-activity"
                                title="No recent activity yet"
                                message="Actions taken in Master Setup and System Settings will appear here."
                            />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
