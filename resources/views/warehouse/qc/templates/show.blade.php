@extends('layouts.app')

@section('title', $template->name)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Warehouse Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('warehouse.qc.templates.index') }}" class="text-decoration-none">QC Templates</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $template->name }}</li>
@endsection

@section('content')
<x-page-header :title="$template->name" :description="$template->code">
    <x-slot:actions>
        <x-status-badge :active="$template->is_active" />
        @can('qc_templates.manage')
            <a href="{{ route('warehouse.qc.templates.edit', $template) }}" class="btn btn-outline-primary btn-sm">Edit</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row">
    <div class="col-lg-7">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Checklist</strong></div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead><tr><th>#</th><th>Question</th><th>Type</th><th>Required</th><th>Acceptance Criteria</th></tr></thead>
                    <tbody>
                        @forelse ($template->checklistItems as $i => $c)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $c->question }}@if($c->description)<div class="text-muted small">{{ $c->description }}</div>@endif</td>
                                <td>{{ $c->response_type->label() }}</td>
                                <td>{{ $c->is_required ? 'Yes' : 'No' }}</td>
                                <td>{{ $c->acceptance_criteria ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted text-center py-3">No checklist items.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="scm-card mb-3">
            <div class="card-header bg-light"><strong>Assignments</strong></div>
            <div class="card-body p-0">
                <table class="table scm-table mb-0">
                    <tbody>
                        <tr><th>Category</th><td>{{ $template->category->name ?? 'Any category' }}</td></tr>
                        <tr><th>Specific Items</th><td>{{ $template->itemAssignments->pluck('item.name')->join(', ') ?: 'None' }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        @if ($template->description)
            <div class="scm-card"><div class="card-body">{{ $template->description }}</div></div>
        @endif
    </div>
</div>
@endsection
