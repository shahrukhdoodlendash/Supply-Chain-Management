@extends('layouts.app')

@section('title', 'Replenishment Suggestions')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item active" aria-current="page">Replenishment Suggestions</li>
@endsection

@section('content')
<x-page-header title="Replenishment Suggestions" description="Items falling below PAR targets, computed from warehouse-level planning data. Stock figures show 'Unavailable' until the inventory module is live.">
    <x-slot:actions>
        @can('replenishment.generate')
            <form method="POST" action="{{ route('procurement.replenishment.refresh') }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-repeat me-1"></i> Refresh Suggestions
                </button>
            </form>
        @endcan
        @can('purchase_orders.create')
            <button type="submit" form="draft-po-form" class="btn btn-primary btn-sm" id="draft-po-btn" disabled>
                <i class="bi bi-cart-plus me-1"></i> Create Draft PO
            </button>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('procurement.replenishment.index') }}" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control form-control-sm" placeholder="Search item name or SKU...">
            </div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected((string) $filters['warehouseId'] === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    @foreach ($categories as $id => $name)
                        <option value="{{ $id }}" @selected((string) $filters['categoryId'] === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All Items</option>
                    @foreach ($items as $id => $label)
                        <option value="{{ $id }}" @selected((string) $filters['itemId'] === (string) $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="priority" class="form-select form-select-sm">
                    <option value="">Priority</option>
                    @foreach ($priorities as $val => $label)
                        <option value="{{ $val }}" @selected($filters['priority'] === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="status" class="form-select form-select-sm">
                    <option value="">Status</option>
                    @foreach ($statuses as $val => $label)
                        <option value="{{ $val }}" @selected($filters['status'] === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <select name="supplier_id" class="form-select form-select-sm">
                    <option value="">Supplier</option>
                    @foreach ($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected((string) $filters['supplierId'] === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if (collect($filters)->filter()->isNotEmpty())
                    <a href="{{ route('procurement.replenishment.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <form id="draft-po-form" method="POST" action="{{ route('procurement.replenishment.draft-po') }}">
        @csrf
        <div class="table-responsive">
            <table class="table scm-table align-middle">
                <thead>
                    <tr>
                        <th style="width:2.5rem;">
                            <input type="checkbox" class="form-check-input" id="select-all-suggestions" title="Select all pending">
                        </th>
                        <th>Item</th>
                        <th>Warehouse</th>
                        <th class="text-end">On Hand</th>
                        <th class="text-end">PAR / Min / Reorder</th>
                        <th class="text-end">Suggested Qty</th>
                        <th>Priority</th>
                        <th>Supplier / Team</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($suggestions as $suggestion)
                        <tr>
                            <td>
                                @if ($suggestion->status->value === 'pending')
                                    <input type="checkbox" name="suggestion_ids[]" value="{{ $suggestion->id }}" class="form-check-input suggestion-check" @disabled(! $suggestion->preferred_supplier_id) title="{{ $suggestion->preferred_supplier_id ? '' : 'Assign a preferred supplier first' }}">
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $suggestion->item->name }}</div>
                                <div class="text-muted" style="font-size:0.74rem;">{{ $suggestion->item->sku }} · {{ $suggestion->item->category?->name }} · {{ $suggestion->item->unit?->abbreviation }}</div>
                            </td>
                            <td class="small">{{ $suggestion->warehouse->name }}</td>
                            <td class="text-end small text-nowrap">
                                @if ($suggestion->on_hand_quantity === null)
                                    <span class="text-muted" title="Inventory data unavailable">—</span>
                                @else
                                    {{ rtrim(rtrim((string) $suggestion->on_hand_quantity, '0'), '.') }}
                                @endif
                            </td>
                            <td class="text-end small text-muted text-nowrap">
                                {{ rtrim(rtrim((string) ($suggestion->par_target ?? 0), '0'), '.') ?: '0' }} /
                                {{ rtrim(rtrim((string) ($suggestion->min_quantity ?? 0), '0'), '.') ?: '0' }} /
                                {{ rtrim(rtrim((string) ($suggestion->reorder_threshold ?? 0), '0'), '.') ?: '0' }}
                            </td>
                            <td class="text-end fw-semibold">
                                @if ($suggestion->suggested_quantity === null)
                                    <span class="text-muted">—</span>
                                @else
                                    {{ rtrim(rtrim((string) ($suggestion->adjusted_quantity ?? $suggestion->suggested_quantity), '0'), '.') }}
                                    @if ($suggestion->adjusted_quantity !== null)
                                        <div class="text-muted fw-normal" style="font-size:0.7rem;">of {{ rtrim(rtrim((string) $suggestion->suggested_quantity, '0'), '.') }}</div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @if ($suggestion->priority)
                                    @php($priorityClass = ['critical' => 'danger', 'high' => 'warning', 'normal' => 'primary', 'low' => 'neutral'][$suggestion->priority->value] ?? 'neutral')
                                    <span class="scm-badge scm-badge-{{ $priorityClass }}">{{ $suggestion->priority->label() }}</span>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td class="small">
                                {{ $suggestion->preferredSupplier->name ?? '—' }}
                                @if ($suggestion->procurementTeam)
                                    <div class="text-muted" style="font-size:0.72rem;">{{ $suggestion->procurementTeam->name }}</div>
                                @endif
                            </td>
                            <td>
                                @php($statusClass = ['pending' => 'primary', 'converted' => 'success', 'dismissed' => 'neutral'][$suggestion->status->value] ?? 'neutral')
                                <span class="scm-badge scm-badge-{{ $statusClass }}">{{ $suggestion->status->label() }}</span>
                                @if ($suggestion->purchaseOrder)
                                    <div class="text-muted" style="font-size:0.72rem;"><a href="{{ route('procurement.purchase-orders.show', $suggestion->purchaseOrder) }}">{{ $suggestion->purchaseOrder->po_number }}</a></div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($suggestion->status->value === 'pending')
                                    @can('replenishment.edit')
                                        <button type="button" class="btn btn-sm btn-light border" title="Adjust"
                                            data-bs-toggle="modal" data-bs-target="#adjust-modal-{{ $suggestion->id }}"><i class="bi bi-sliders"></i></button>
                                    @endcan
                                    @can('replenishment.dismiss')
                                        <button type="button" class="btn btn-sm btn-light border text-danger" title="Dismiss"
                                            data-bs-toggle="modal" data-bs-target="#dismiss-modal-{{ $suggestion->id }}"><i class="bi bi-x-lg"></i></button>
                                    @endcan
                                @elseif ($suggestion->status->value === 'dismissed')
                                    @can('replenishment.dismiss')
                                        <form method="POST" action="{{ route('procurement.replenishment.restore', $suggestion) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-light border" title="Restore"><i class="bi bi-arrow-counterclockwise"></i></button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>

                        {{-- Adjust modal --}}
                        @if ($suggestion->status->value === 'pending')
                            <div class="modal fade" id="adjust-modal-{{ $suggestion->id }}" tabindex="-1">
                                <div class="modal-dialog">
                                    <form method="POST" action="{{ route('procurement.replenishment.update', $suggestion) }}" class="modal-content">
                                        @csrf @method('PATCH')
                                        <div class="modal-header">
                                            <h6 class="modal-title">Adjust Suggestion — {{ $suggestion->item->sku }}</h6>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <x-form-input name="suggested_quantity" label="Suggested Quantity" type="number" step="0.001" min="0" :value="$suggestion->adjusted_quantity ?? $suggestion->suggested_quantity" :help="'Computed suggestion: '.($suggestion->suggested_quantity ?? 'n/a')" />
                                            <x-form-select name="preferred_supplier_id" label="Preferred Supplier" :options="$suppliers" :value="$suggestion->preferred_supplier_id" placeholder="No supplier" />
                                            <x-form-select name="procurement_team_id" label="Procurement Team" :options="\App\Models\ProcurementTeam::query()->active()->orderBy('name')->pluck('name', 'id')" :value="$suggestion->procurement_team_id" placeholder="Auto-assign" />
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            {{-- Dismiss modal --}}
                            <div class="modal fade" id="dismiss-modal-{{ $suggestion->id }}" tabindex="-1">
                                <div class="modal-dialog">
                                    <form method="POST" action="{{ route('procurement.replenishment.dismiss', $suggestion) }}" class="modal-content">
                                        @csrf
                                        <div class="modal-header">
                                            <h6 class="modal-title">Dismiss Suggestion — {{ $suggestion->item->sku }}</h6>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label for="dismiss_reason_{{ $suggestion->id }}" class="form-label">Reason <span class="text-danger">*</span></label>
                                                <textarea name="dismiss_reason" id="dismiss_reason_{{ $suggestion->id }}" rows="3" class="form-control" required placeholder="e.g. Covered by existing open PO"></textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-sm btn-danger">Dismiss</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @endif
                    @empty
                        <tr>
                            <td colspan="10">
                                <x-empty-state icon="bi-box-seam" title="No replenishment suggestions" message="Generate suggestions from PAR targets, or adjust your filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
    @if ($suggestions->hasPages())
        <div class="px-3 py-2 border-top">{{ $suggestions->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('select-all-suggestions');
    const checks = document.querySelectorAll('.suggestion-check');
    const draftBtn = document.getElementById('draft-po-btn');

    function refreshDraftBtn() {
        if (draftBtn) {
            draftBtn.disabled = !document.querySelector('.suggestion-check:checked');
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checks.forEach(function (c) { c.checked = selectAll.checked; });
            refreshDraftBtn();
        });
    }
    checks.forEach(function (c) { c.addEventListener('change', refreshDraftBtn); });
    refreshDraftBtn();
});
</script>
@endpush
