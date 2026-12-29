@extends('layouts.app')

@section('title', 'Demand Templates')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item active" aria-current="page">Demand Templates</li>
@endsection

@section('content')
<x-page-header title="Demand Templates" description="Reusable organization-wide demand presets that branches can apply when raising demands.">
    <x-slot:actions>
        @can('demand_templates.create')
            <a href="{{ route('demand-templates.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> New Template
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('demand-templates.index') }}" class="row g-2 align-items-center">
            <div class="col-md-5 col-lg-4">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search name or description...">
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
                    <a href="{{ route('demand-templates.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Description</th>
                    <th class="text-center">Items</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($templates as $template)
                    <tr>
                        <td class="fw-semibold">{{ $template->name }}</td>
                        <td class="small text-muted">{{ \Illuminate\Support\Str::limit($template->description, 80) ?: '—' }}</td>
                        <td class="text-center">{{ $template->items_count }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$template->is_active" :target="'tpl-'.$template->id" />
                                @can('demand_templates.edit')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" @checked($template->is_active) data-toggle-status-url="{{ route('demand-templates.toggle-status', $template) }}" data-status-target="tpl-{{ $template->id }}">
                                    </div>
                                @endcan
                            </div>
                        </td>
                        <td class="small text-muted">{{ $template->created_at?->format('d M Y') }}</td>
                        <td class="text-end text-nowrap">
                            @can('demand_templates.edit')
                                <a href="{{ route('demand-templates.edit', $template) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('demand_templates.delete')
                                <button type="button" class="btn btn-sm btn-light border text-danger" title="Delete"
                                    data-confirm-action="{{ route('demand-templates.destroy', $template) }}"
                                    data-confirm-title="Delete Demand Template"
                                    data-confirm-message="Delete template &quot;{{ $template->name }}&quot;? Existing demands created from it are preserved."
                                    data-confirm-button="Delete"><i class="bi bi-trash"></i></button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-file-earmark-text" title="No demand templates" message="Create a template to prefill recurring branch demands." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($templates->hasPages())
        <div class="px-3 py-2 border-top">{{ $templates->links() }}</div>
    @endif
</div>
@endsection
