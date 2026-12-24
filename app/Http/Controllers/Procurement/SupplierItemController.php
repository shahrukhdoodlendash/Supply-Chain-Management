<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierItemController extends Controller
{
    public function store(Request $request, Supplier $supplier, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_sourcing.manage'), 403);
        abort_unless($supplier->is_active, 422, 'Sourcing can only be managed for active suppliers.');

        $validated = $this->validateSourcing($request);
        $validated['supplier_id'] = $supplier->id;
        $validated['is_preferred'] = $request->boolean('is_preferred');
        $validated['status'] = $validated['status'] ?? 'active';
        $validated['created_by'] = $request->user()->id;

        $supplierItem = SupplierItem::create($validated + ['status' => 'active']);
        $logger->log('supplier_sourcing', 'create', "Added sourcing for item {$supplierItem->item->sku} under supplier {$supplier->code}.", $supplierItem);

        return back()->with('success', 'Supplier sourcing record created.');
    }

    public function update(Request $request, Supplier $supplier, SupplierItem $supplierItem, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_sourcing.manage'), 403);
        abort_unless($supplierItem->supplier_id === $supplier->id, 404);

        $validated = $this->validateSourcing($request, $supplierItem);
        $validated['is_preferred'] = $request->boolean('is_preferred');

        // Preserve price history: when the price changes, archive the previous value.
        if (array_key_exists('unit_price', $validated)
            && $supplierItem->unit_price !== null
            && (float) $validated['unit_price'] !== (float) $supplierItem->unit_price) {
            $supplierItem->priceHistory()->create([
                'unit_price' => $supplierItem->unit_price,
                'currency_id' => $supplierItem->currency_id,
                'effective_from' => $supplierItem->effective_from,
                'notes' => 'Superseded by price update',
                'created_by' => $request->user()->id,
            ]);
        }

        $supplierItem->update($validated);
        $logger->log('supplier_sourcing', 'update', "Updated sourcing record #{$supplierItem->id} for supplier {$supplier->code}.", $supplierItem);

        return back()->with('success', 'Sourcing record updated.');
    }

    public function destroy(Request $request, Supplier $supplier, SupplierItem $supplierItem, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_sourcing.manage'), 403);
        abort_unless($supplierItem->supplier_id === $supplier->id, 404);

        $supplierItem->delete();
        $logger->log('supplier_sourcing', 'delete', "Removed sourcing record #{$supplierItem->id} for supplier {$supplier->code}.", $supplierItem);

        return back()->with('success', 'Sourcing record removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSourcing(Request $request, ?SupplierItem $supplierItem = null): array
    {
        return $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'supplier_item_code' => ['nullable', 'string', 'max:100'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'min_order_quantity' => ['nullable', 'numeric', 'min:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'is_preferred' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
