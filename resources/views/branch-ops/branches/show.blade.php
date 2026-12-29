@extends('layouts.app')

@section('title', $branch->code.' — Branch Details')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('branches.index') }}" class="text-decoration-none text-muted">Branches</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $branch->code }}</li>
@endsection

@section('content')
<x-page-header :title="$branch->name" :description="$branch->code.' &middot; Branch'">
    <x-slot:actions>
        @can('branches.edit')
            <a href="{{ route('branches.edit', $branch) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        <a href="{{ route('warehouse.stock.index', ['warehouse_id' => $branch->id]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-box-seam me-1"></i> View Stock</a>
        <a href="{{ route('branches.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="scm-card p-3 p-md-4">
            <h6 class="fw-semibold mb-3">Branch Details</h6>
            <dl class="row mb-0 small">
                <dt class="col-sm-4 text-muted">Code</dt>
                <dd class="col-sm-8 fw-semibold">{{ $branch->code }}</dd>
                <dt class="col-sm-4 text-muted">Type</dt>
                <dd class="col-sm-8"><span class="scm-badge scm-badge-neutral">{{ $branch->type?->label() }}</span></dd>
                <dt class="col-sm-4 text-muted">Manager</dt>
                <dd class="col-sm-8">{{ $branch->manager?->name ?? 'Unassigned' }}</dd>
                <dt class="col-sm-4 text-muted">Contact Person</dt>
                <dd class="col-sm-8">{{ $branch->contact_person ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Contact Number</dt>
                <dd class="col-sm-8">{{ $branch->contact_number ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Email</dt>
                <dd class="col-sm-8">{{ $branch->email ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Address</dt>
                <dd class="col-sm-8">{{ $branch->address ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Status</dt>
                <dd class="col-sm-8 mb-0"><x-status-badge :active="$branch->is_active" /></dd>
            </dl>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="scm-card">
            <div class="scm-card-header">
                <h6 class="fw-semibold mb-0">Assigned Employees</h6>
                <span class="text-muted small">{{ $employees->count() }} user(s) with access to this branch</span>
            </div>

            @can('branches.edit')
                <div class="p-3 border-bottom">
                    <form method="POST" action="{{ route('branches.employees.store', $branch) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-8">
                            <label for="user_id" class="form-label small fw-medium mb-1">Assign Employee</label>
                            <select name="user_id" id="user_id" class="form-select form-select-sm" required>
                                <option value="">Select a user...</option>
                                @foreach ($assignableUsers as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-sm btn-primary w-100" @disabled($assignableUsers->isEmpty())>
                                <i class="bi bi-person-plus me-1"></i> Assign
                            </button>
                        </div>
                    </form>
                    <div class="text-muted small mt-2">Employees receive access according to their user access scope. Branch-scoped users only see branches assigned to them.</div>
                </div>
            @endcan

            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Username / Email</th>
                            <th>Access Scope</th>
                            <th>Roles</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($employees as $employee)
                            <tr>
                                <td class="fw-medium">{{ $employee->name }}</td>
                                <td class="small text-muted">{{ $employee->username ?: $employee->email }}</td>
                                <td><span class="scm-badge scm-badge-neutral">{{ $employee->access_scope?->label() ?? '—' }}</span></td>
                                <td class="small text-muted">{{ $employee->roles->pluck('name')->implode(', ') ?: '—' }}</td>
                                <td class="text-end">
                                    @can('branches.edit')
                                        @if ($branch->manager_id !== $employee->id)
                                            <form method="POST" action="{{ route('branches.employees.destroy', [$branch, $employee]) }}" class="d-inline"
                                                onsubmit="return confirm('Remove {{ $employee->name }} from {{ $branch->code }}?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-light border text-danger" title="Remove"><i class="bi bi-person-dash"></i></button>
                                            </form>
                                        @else
                                            <span class="text-muted small" title="Branch manager">Manager</span>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted small py-3">No employees assigned to this branch yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
