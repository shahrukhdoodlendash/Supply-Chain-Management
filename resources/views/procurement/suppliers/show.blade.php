@extends('layouts.app')

@section('title', 'Supplier: '.$supplier->name)

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.suppliers.index') }}" class="text-decoration-none text-muted">Suppliers</a></li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.suppliers.index') }}" class="text-decoration-none text-muted">Supplier Master</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $supplier->name }}</li>
@endsection

@section('content')
<x-page-header :title="$supplier->name" :description="$supplier->code.' · '.$supplier->type->label()">
    <x-slot:actions>
        @can('suppliers.edit')
            <a href="{{ route('procurement.suppliers.edit', $supplier) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        @endcan
        @can('purchase_orders.create')
            <a href="{{ route('procurement.purchase-orders.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-cart-plus me-1"></i> New PO</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-info" type="button">General Information</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-assignments" type="button">Warehouse &amp; Category Assignment</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sourcing" type="button">Sourced Items</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-pos" type="button">Purchase Orders</button></li>
</ul>

<div class="tab-content">
    {{-- General Information --}}
    <div class="tab-pane fade show active" id="tab-info">
        <div class="scm-card p-3">
            <div class="row">
                <div class="col-md-6">
                    <h6 class="fw-semibold mb-3">Company Details</h6>
                    <dl class="row small">
                        <dt class="col-sm-5 text-muted">Supplier Code</dt><dd class="col-sm-7">{{ $supplier->code }}</dd>
                        <dt class="col-sm-5 text-muted">Name</dt><dd class="col-sm-7">{{ $supplier->name }}</dd>
                        <dt class="col-sm-5 text-muted">Legal Name</dt><dd class="col-sm-7">{{ $supplier->legal_name ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Type</dt><dd class="col-sm-7">{{ $supplier->type->label() }}</dd>
                        <dt class="col-sm-5 text-muted">Status</dt>
                        <dd class="col-sm-7"><x-status-badge :active="$supplier->is_active" /></dd>
                        @if ($supplier->description)
                            <dt class="col-sm-5 text-muted">Description</dt><dd class="col-sm-7">{{ $supplier->description }}</dd>
                        @endif
                    </dl>
                </div>
                <div class="col-md-6">
                    <h6 class="fw-semibold mb-3">Contact &amp; Registration</h6>
                    <dl class="row small">
                        <dt class="col-sm-5 text-muted">Contact Person</dt><dd class="col-sm-7">{{ $supplier->contact_person ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Email</dt><dd class="col-sm-7">{{ $supplier->email ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Phone</dt><dd class="col-sm-7">{{ $supplier->phone ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Alt. Phone</dt><dd class="col-sm-7">{{ $supplier->alt_phone ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Website</dt><dd class="col-sm-7">{{ $supplier->website ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Tax Number</dt><dd class="col-sm-7">{{ $supplier->tax_number ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Reg. Number</dt><dd class="col-sm-7">{{ $supplier->business_registration_number ?? '—' }}</dd>
                    </dl>
                </div>
                <div class="col-md-6">
                    <h6 class="fw-semibold mb-3">Location</h6>
                    <dl class="row small">
                        <dt class="col-sm-5 text-muted">Address</dt><dd class="col-sm-7">{{ $supplier->address ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">City</dt><dd class="col-sm-7">{{ $supplier->city?->name ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Country</dt><dd class="col-sm-7">{{ $supplier->country ?? '—' }}</dd>
                    </dl>
                </div>
                <div class="col-md-6">
                    <h6 class="fw-semibold mb-3">Commercial Terms</h6>
                    <dl class="row small">
                        <dt class="col-sm-5 text-muted">Currency</dt><dd class="col-sm-7">{{ $supplier->currency?->code ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Payment Terms</dt><dd class="col-sm-7">{{ $supplier->payment_terms ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Credit Period</dt><dd class="col-sm-7">{{ $supplier->credit_period_days ? $supplier->credit_period_days.' days' : '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Created</dt><dd class="col-sm-7">{{ $supplier->created_at?->format('d M Y') }} · {{ $supplier->creator->name ?? '—' }}</dd>
                        <dt class="col-sm-5 text-muted">Updated</dt><dd class="col-sm-7">{{ $supplier->updated_at?->format('d M Y') }} · {{ $supplier->updater->name ?? '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    {{-- Assignments --}}
    <div class="tab-pane fade" id="tab-assignments">
        <div class="scm-card">
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                <div>
                    <h6 class="fw-semibold mb-0">Warehouse &amp; Category Assignments</h6>
                    <p class="text-muted small mb-0">Defines where this supplier is eligible to supply. Leave warehouse or category blank to apply broadly.</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Warehouse</th>
                            <th>Item Category</th>
                            <th>Effective</th>
                            <th>Status</th>
                            <th>Notes</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($supplier->assignments as $assignment)
                            <tr>
                                <td class="small fw-medium">{{ $assignment->warehouse->name ?? 'All warehouses' }}</td>
                                <td class="small">{{ $assignment->category->name ?? 'All categories' }}</td>
                                <td class="small text-muted text-nowrap">
                                    {{ $assignment->effective_from?->format('d M Y') ?? '—' }} → {{ $assignment->effective_until?->format('d M Y') ?? 'Open' }}
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('procurement.suppliers.assignments.update', [$supplier, $assignment]) }}" class="d-flex align-items-center gap-2">
                                        @csrf @method('PATCH')
                                        <select name="status" class="form-select form-select-sm" style="width:auto;" @disabled(! auth()->user()->can('supplier_assignments.manage'))>
                                            <option value="active" @selected($assignment->status === 'active')>Active</option>
                                            <option value="inactive" @selected($assignment->status === 'inactive')>Inactive</option>
                                        </select>
                                        @can('supplier_assignments.manage')
                                            <button type="submit" class="btn btn-sm btn-light border">Save</button>
                                        @endcan
                                    </form>
                                </td>
                                <td class="small text-muted">{{ $assignment->notes ?? '—' }}</td>
                                <td class="text-end">
                                    @can('supplier_assignments.manage')
                                        <form method="POST" action="{{ route('procurement.suppliers.assignments.destroy', [$supplier, $assignment]) }}" class="d-inline"
                                            data-confirm-action="{{ route('procurement.suppliers.assignments.destroy', [$supplier, $assignment]) }}"
                                            data-confirm-title="Remove Assignment"
                                            data-confirm-message="Remove this supplier assignment?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty-state icon="bi-diagram-3" title="No assignments" message="Assign this supplier to warehouses and categories." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @can('supplier_assignments.manage')
                @if ($supplier->is_active)
                    <div class="p-3 border-top">
                        <h6 class="fw-semibold mb-2" style="font-size:0.8rem;">Add Assignment</h6>
                        <form method="POST" action="{{ route('procurement.suppliers.assignments.store', $supplier) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Warehouse</label>
                                <select name="warehouse_id" class="form-select form-select-sm">
                                    <option value="">All warehouses</option>
                                    @foreach (\App\Models\Warehouse::query()->active()->orderBy('name')->pluck('name', 'id') as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Item Category</label>
                                <select name="item_category_id" class="form-select form-select-sm">
                                    <option value="">All categories</option>
                                    @foreach (\App\Models\ItemCategory::query()->active()->orderBy('name')->pluck('name', 'id') as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Effective From</label>
                                <input type="date" name="effective_from" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Effective Until</label>
                                <input type="date" name="effective_until" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-sm btn-primary w-100">Add</button>
                            </div>
                            <div class="col-12">
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Notes (optional)">
                            </div>
                        </form>
                    </div>
                @else
                    <div class="p-3 border-top text-muted small">Activate this supplier to manage assignments.</div>
                @endif
            @endcan
        </div>
    </div>

    {{-- Sourced Items --}}
    <div class="tab-pane fade" id="tab-sourcing">
        <div class="scm-card">
            <div class="p-3 border-bottom">
                <h6 class="fw-semibold mb-0">Supplier Item Sourcing</h6>
                <p class="text-muted small mb-0">Items this supplier can provide, with pricing, lead times, and MOQs.</p>
            </div>

            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Supplier Code</th>
                            <th class="text-end">Unit Price</th>
                            <th class="text-end">MOQ</th>
                            <th class="text-end">Lead Time</th>
                            <th>Preferred</th>
                            <th>Effective</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($supplier->supplierItems as $sourcing)
                            <tr>
                                <td>
                                    <div class="fw-semibold small">{{ $sourcing->item->name }}</div>
                                    <div class="text-muted" style="font-size:0.72rem;">{{ $sourcing->item->sku }} · {{ $sourcing->item->unit?->abbreviation }}</div>
                                </td>
                                <td class="small">{{ $sourcing->supplier_item_code ?? '—' }}</td>
                                <td class="text-end small text-nowrap">
                                    @if ($sourcing->unit_price !== null)
                                        {{ number_format((float) $sourcing->unit_price, 4) }} {{ $sourcing->currency?->code ?? '' }}
                                    @else — @endif
                                </td>
                                <td class="text-end small">{{ $sourcing->min_order_quantity ?? '—' }}</td>
                                <td class="text-end small">{{ $sourcing->lead_time_days ? $sourcing->lead_time_days.'d' : '—' }}</td>
                                <td>@if ($sourcing->is_preferred) <span class="scm-badge scm-badge-primary">Preferred</span> @else <span class="text-muted">—</span> @endif</td>
                                <td class="small text-muted text-nowrap">
                                    {{ $sourcing->effective_from?->format('d M Y') ?? '—' }} → {{ $sourcing->effective_until?->format('d M Y') ?? 'Open' }}
                                </td>
                                <td><span class="scm-badge scm-badge-{{ $sourcing->status === 'active' ? 'success' : 'neutral' }}">{{ ucfirst($sourcing->status) }}</span></td>
                                <td class="text-end">
                                    @can('supplier_sourcing.manage')
                                        <button type="button" class="btn btn-sm btn-light border" title="Edit"
                                            data-bs-toggle="modal" data-bs-target="#sourcing-modal-{{ $sourcing->id }}"><i class="bi bi-pencil"></i></button>
                                        <form method="POST" action="{{ route('procurement.suppliers.items.destroy', [$supplier, $sourcing]) }}" class="d-inline"
                                            data-confirm-action="{{ route('procurement.suppliers.items.destroy', [$supplier, $sourcing]) }}"
                                            data-confirm-title="Remove Sourcing"
                                            data-confirm-message="Remove this sourcing record? Price history is retained.">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>

                            @can('supplier_sourcing.manage')
                                <div class="modal fade" id="sourcing-modal-{{ $sourcing->id }}" tabindex="-1">
                                    <div class="modal-dialog modal-lg">
                                        <form method="POST" action="{{ route('procurement.suppliers.items.update', [$supplier, $sourcing]) }}" class="modal-content">
                                            @csrf @method('PATCH')
                                            <div class="modal-header">
                                                <h6 class="modal-title">Edit Sourcing — {{ $sourcing->item->sku }}</h6>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <x-form-input name="supplier_item_code" label="Supplier Item Code" :value="$sourcing->supplier_item_code" />
                                                        <x-form-input name="unit_price" label="Unit Price" type="number" step="0.0001" min="0" :value="$sourcing->unit_price" />
                                                        <x-form-select name="currency_id" label="Currency" :options="\App\Models\Currency::query()->active()->orderBy('code')->pluck('code', 'id')" :value="$sourcing->currency_id" placeholder="Select currency" />
                                                    </div>
                                                    <div class="col-md-6">
                                                        <x-form-input name="min_order_quantity" label="Minimum Order Quantity" type="number" step="0.001" min="0" :value="$sourcing->min_order_quantity" />
                                                        <x-form-input name="lead_time_days" label="Lead Time (days)" type="number" min="0" max="3650" :value="$sourcing->lead_time_days" />
                                                        <x-form-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="$sourcing->status" placeholder="" />
                                                    </div>
                                                    <div class="col-md-6">
                                                        <x-form-input name="effective_from" label="Effective From" type="date" :value="$sourcing->effective_from?->format('Y-m-d')" />
                                                    </div>
                                                    <div class="col-md-6">
                                                        <x-form-input name="effective_until" label="Effective Until" type="date" :value="$sourcing->effective_until?->format('Y-m-d')" />
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-check form-switch mb-2">
                                                            <input class="form-check-input" type="checkbox" name="is_preferred" id="pref_{{ $sourcing->id }}" value="1" @checked($sourcing->is_preferred)>
                                                            <label class="form-check-label small" for="pref_{{ $sourcing->id }}">Preferred supplier for this item</label>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label small">Notes</label>
                                                            <input type="text" name="notes" class="form-control form-control-sm" value="{{ $sourcing->notes }}">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endcan
                        @empty
                            <tr><td colspan="9"><x-empty-state icon="bi-box-seam" title="No sourced items" message="Add items this supplier can provide." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @can('supplier_sourcing.manage')
                @if ($supplier->is_active)
                    <div class="p-3 border-top">
                        <h6 class="fw-semibold mb-2" style="font-size:0.8rem;">Add Sourced Item</h6>
                        <form method="POST" action="{{ route('procurement.suppliers.items.store', $supplier) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Item</label>
                                <select name="item_id" class="form-select form-select-sm" required>
                                    <option value="">Select item</option>
                                    @foreach (\App\Models\Item::query()->active()->orderBy('name')->limit(500)->get(['id', 'name', 'sku']) as $item)
                                        <option value="{{ $item->id }}">{{ $item->name }} ({{ $item->sku }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Supplier Item Code</label>
                                <input type="text" name="supplier_item_code" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Unit Price</label>
                                <input type="number" name="unit_price" step="0.0001" min="0" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">MOQ</label>
                                <input type="number" name="min_order_quantity" step="0.001" min="0" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-1">
                                <label class="form-label small mb-1">Lead (d)</label>
                                <input type="number" name="lead_time_days" min="0" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-1">
                                <label class="form-label small mb-1">Currency</label>
                                <select name="currency_id" class="form-select form-select-sm">
                                    <option value="">—</option>
                                    @foreach (\App\Models\Currency::query()->active()->orderBy('code')->pluck('code', 'id') as $id => $code)
                                        <option value="{{ $id }}">{{ $code }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-1 d-flex align-items-end gap-2">
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input" type="checkbox" name="is_preferred" id="new_pref" value="1">
                                    <label class="form-check-label small" for="new_pref">Pref</label>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary">Add</button>
                            </div>
                        </form>
                    </div>
                @else
                    <div class="p-3 border-top text-muted small">Activate this supplier to manage sourcing.</div>
                @endif
            @endcan
        </div>
    </div>

    {{-- Purchase Orders --}}
    <div class="tab-pane fade" id="tab-pos">
        <div class="scm-card">
            <div class="p-3 border-bottom">
                <h6 class="fw-semibold mb-0">Purchase Order History</h6>
            </div>
            <div class="table-responsive">
                <table class="table scm-table">
                    <thead>
                        <tr>
                            <th>PO Number</th>
                            <th>Warehouse</th>
                            <th>Order Date</th>
                            <th>Expected</th>
                            <th class="text-end">Grand Total</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($supplier->purchaseOrders as $po)
                            <tr>
                                <td class="fw-medium">{{ $po->po_number }}</td>
                                <td class="small">{{ $po->warehouse->name ?? '—' }}</td>
                                <td class="small">{{ $po->order_date?->format('d M Y') }}</td>
                                <td class="small">{{ $po->expected_delivery_date?->format('d M Y') ?? '—' }}</td>
                                <td class="text-end small text-nowrap">{{ number_format((float) $po->grand_total, 2) }} {{ $po->currency?->code ?? '' }}</td>
                                <td><span class="scm-badge scm-badge-{{ $po->status->value === 'draft' ? 'neutral' : 'primary' }}">{{ $po->status->label() }}</span></td>
                                <td class="text-end">
                                    <a href="{{ route('procurement.purchase-orders.show', $po) }}" class="btn btn-sm btn-light border"><i class="bi bi-eye"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><x-empty-state icon="bi-receipt" title="No purchase orders" message="Purchase orders for this supplier will appear here." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
