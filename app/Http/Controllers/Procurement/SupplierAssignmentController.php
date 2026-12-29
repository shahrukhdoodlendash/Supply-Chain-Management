<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierWarehouseCategory;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierAssignmentController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function store(Request $request, Supplier $supplier, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_assignments.manage'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);
        abort_unless($supplier->is_active, 422, 'Inactive suppliers cannot receive new assignments.');

        $validated = $request->validate([
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'item_category_id' => ['nullable', 'exists:item_categories,id'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (blank($validated['warehouse_id'] ?? null) && blank($validated['item_category_id'] ?? null)) {
            return back()->with('error', 'Select at least a warehouse or an item category for the assignment.');
        }

        $duplicate = SupplierWarehouseCategory::query()
            ->where('supplier_id', $supplier->id)
            ->where('warehouse_id', $validated['warehouse_id'] ?? null)
            ->where('item_category_id', $validated['item_category_id'] ?? null)
            ->exists();

        if ($duplicate) {
            return back()->with('error', 'An identical assignment already exists for this supplier.');
        }

        $assignment = $supplier->assignments()->create($validated + ['status' => 'active']);
        $logger->log('supplier_assignments', 'create', "Assigned supplier {$supplier->code} to warehouse/category scope.", $assignment);

        return back()->with('success', 'Supplier assignment created.');
    }

    public function update(Request $request, Supplier $supplier, SupplierWarehouseCategory $assignment, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_assignments.manage'), 403);
        abort_unless($assignment->supplier_id === $supplier->id, 404);
        $this->abortUnlessWarehouseAccess($request, $assignment->warehouse_id === null ? null : (int) $assignment->warehouse_id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $assignment->update($validated);
        $logger->log('supplier_assignments', 'update', "Updated supplier assignment #{$assignment->id}.", $assignment);

        return back()->with('success', 'Assignment updated.');
    }

    public function destroy(Request $request, Supplier $supplier, SupplierWarehouseCategory $assignment, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_assignments.manage'), 403);
        abort_unless($assignment->supplier_id === $supplier->id, 404);
        $this->abortUnlessWarehouseAccess($request, $assignment->warehouse_id === null ? null : (int) $assignment->warehouse_id);

        $assignment->delete();
        $logger->log('supplier_assignments', 'delete', "Removed supplier assignment #{$assignment->id}.", $assignment);

        return back()->with('success', 'Assignment removed.');
    }
}
