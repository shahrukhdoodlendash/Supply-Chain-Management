@extends('layouts.app')

@section('title', 'QC Checklist Templates')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item active" aria-current="page">QC Checklist Templates</li>
@endsection

@section('content')
<x-page-header title="QC Checklist Templates" description="Reusable inspection criteria assigned to categories or items.">
    <x-slot:actions>
        @can('qc_templates.manage')
            <a href="{{ route('warehouse.qc.templates.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Template</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-md-4"><input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search code or name..."></div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Filter</button></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table scm-table">
            <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Items</th><th>Checklist</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($templates as $t)
                    <tr>
                        <td class="fw-semibold">{{ $t->code }}</td>
                        <td>{{ $t->name }}</td>
                        <td>{{ $t->category->name ?? 'Any' }}</td>
                        <td>{{ $t->itemAssignments->count() ?: '—' }}</td>
                        <td>{{ $t->checklist_items_count }} criteria</td>
                        <td><x-status-badge :active="$t->is_active" /></td>
                        <td class="text-end">
                            <a href="{{ route('warehouse.qc.templates.show', $t) }}" class="btn btn-outline-secondary btn-sm">View</a>
                            @can('qc_templates.manage')
                                <a href="{{ route('warehouse.qc.templates.edit', $t) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="bi-clipboard2-list" title="No templates" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($templates->hasPages())<div class="p-3">{{ $templates->links() }}</div>@endif
</div>
@endsection
