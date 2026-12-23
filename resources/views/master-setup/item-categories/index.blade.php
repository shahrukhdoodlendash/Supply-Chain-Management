@extends('layouts.app')

@section('title', 'Item Categories')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item active" aria-current="page">Item Categories</li>
@endsection

@section('content')
<x-page-header title="Item Categories" description="Organize catalog items into a flexible category hierarchy.">
    <x-slot:actions>
        @can('item_categories.create')
            <a href="{{ route('item-categories.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Category
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('item-categories.index') }}" class="row g-2 align-items-center">
            <div class="col-md-5 col-lg-4">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search code or category name...">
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
                    <a href="{{ route('item-categories.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Parent Category</th>
                    <th>Items</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td class="fw-semibold">{{ $category->code }}</td>
                        <td>{{ $category->name }}</td>
                        <td class="text-muted small">{{ $category->parent?->name ?? 'Top-level' }}</td>
                        <td><span class="scm-badge scm-badge-neutral">{{ $category->items_count }}</span></td>
                        <td><x-status-badge :active="$category->is_active" /></td>
                        <td class="text-end text-nowrap">
                            @can('item_categories.edit')
                                <a href="{{ route('item-categories.edit', $category) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('item_categories.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('item-categories.destroy', $category) }}"
                                    data-confirm-title="Delete Category"
                                    data-confirm-message="Are you sure you want to delete {{ $category->name }}?"
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-folder2-open" title="No categories found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($categories->hasPages())
        <div class="px-3 py-2 border-top">{{ $categories->links() }}</div>
    @endif
</div>
@endsection
