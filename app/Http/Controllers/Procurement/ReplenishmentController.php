<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\PurchaseOrderStatus;
use App\Enums\ReplenishmentPriority;
use App\Enums\ReplenishmentStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\ReplenishmentSuggestion;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use App\Services\PoNumberGeneratorService;
use App\Services\PurchaseOrderService;
use App\Services\ReplenishmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReplenishmentController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('replenishment.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $warehouseId = $request->input('warehouse_id');
        $categoryId = $request->input('category_id');
        $itemId = $request->input('item_id');
        $priority = $request->input('priority');
        $status = $request->input('status');
        $supplierId = $request->input('supplier_id');

        $suggestions = $this->scopeQueryToAccessibleWarehouses(ReplenishmentSuggestion::query())
            ->with(['item.category', 'item.unit', 'warehouse', 'preferredSupplier', 'procurementTeam', 'purchaseOrder'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('item', function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($categoryId, fn ($q) => $q->whereHas('item', fn ($s) => $s->where('category_id', $categoryId)))
            ->when($itemId, fn ($q) => $q->where('item_id', $itemId))
            ->when($priority, fn ($q) => $q->where('priority', $priority))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($supplierId, fn ($q) => $q->where('preferred_supplier_id', $supplierId))
            ->orderByRaw("FIELD(priority, 'critical', 'high', 'normal', 'low')")
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('procurement.replenishment.index', [
            'suggestions' => $suggestions,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'categories' => ItemCategory::query()->active()->orderBy('name')->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('name')->limit(500)->get(['id', 'name', 'sku'])->mapWithKeys(fn (Item $i) => [$i->id => "{$i->name} ({$i->sku})"]),
            'suppliers' => Supplier::query()->active()->orderBy('name')->pluck('name', 'id'),
            'priorities' => ReplenishmentPriority::options(),
            'statuses' => ReplenishmentStatus::options(),
            'filters' => compact('search', 'warehouseId', 'categoryId', 'itemId', 'priority', 'status', 'supplierId'),
        ]);
    }

    public function refresh(Request $request, ReplenishmentService $service, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('replenishment.generate'), 403);

        $result = $service->refresh();
        $logger->log('replenishment', 'generate', 'Refreshed replenishment suggestions.', null, $result);

        return back()->with('success', "Suggestions refreshed: {$result['created']} created, {$result['updated']} updated, {$result['skipped']} skipped (already processed).");
    }

    public function update(Request $request, ReplenishmentSuggestion $suggestion, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('replenishment.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $suggestion->warehouse_id);
        abort_unless($suggestion->status === ReplenishmentStatus::Pending, 422, 'Only pending suggestions can be edited.');

        $validated = $request->validate([
            'suggested_quantity' => ['nullable', 'numeric', 'min:0'],
            'preferred_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'procurement_team_id' => ['nullable', 'exists:procurement_teams,id'],
        ]);

        $validated['adjusted_quantity'] = $validated['suggested_quantity'] ?? null;
        unset($validated['suggested_quantity']);

        $suggestion->update($validated);
        $logger->log('replenishment', 'edit', "Adjusted suggestion for item {$suggestion->item->sku}.", $suggestion);

        return back()->with('success', 'Suggestion updated.');
    }

    public function dismiss(Request $request, ReplenishmentSuggestion $suggestion, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('replenishment.dismiss'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $suggestion->warehouse_id);
        abort_unless($suggestion->status === ReplenishmentStatus::Pending, 422, 'Only pending suggestions can be dismissed.');

        $validated = $request->validate([
            'dismiss_reason' => ['required', 'string', 'max:500'],
        ]);

        $suggestion->update([
            'status' => ReplenishmentStatus::Dismissed,
            'dismiss_reason' => $validated['dismiss_reason'],
            'dismissed_by' => $request->user()->id,
            'dismissed_at' => now(),
        ]);
        $logger->log('replenishment', 'dismiss', "Dismissed suggestion for item {$suggestion->item->sku}.", $suggestion);

        return back()->with('success', 'Suggestion dismissed.');
    }

    public function restore(Request $request, ReplenishmentSuggestion $suggestion, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('replenishment.dismiss'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $suggestion->warehouse_id);
        abort_unless($suggestion->status === ReplenishmentStatus::Dismissed, 422, 'Only dismissed suggestions can be restored.');

        $suggestion->update([
            'status' => ReplenishmentStatus::Pending,
            'dismiss_reason' => null,
            'dismissed_by' => null,
            'dismissed_at' => null,
        ]);
        $logger->log('replenishment', 'restore', "Restored suggestion for item {$suggestion->item->sku}.", $suggestion);

        return back()->with('success', 'Suggestion restored to pending.');
    }

    /**
     * Convert selected pending suggestions into a new draft purchase order.
     */
    public function createDraftPo(Request $request, PoNumberGeneratorService $numbers, PurchaseOrderService $poService, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('purchase_orders.create'), 403);

        $validated = $request->validate([
            'suggestion_ids' => ['required', 'array', 'min:1'],
            'suggestion_ids.*' => ['integer', 'exists:replenishment_suggestions,id'],
        ]);

        $suggestions = ReplenishmentSuggestion::query()
            ->whereIn('id', $validated['suggestion_ids'])
            ->where('status', ReplenishmentStatus::Pending)
            ->with(['item', 'warehouse'])
            ->get()
            ->filter(fn (ReplenishmentSuggestion $s) => $request->user()->canAccessWarehouse((int) $s->warehouse_id))
            ->values();

        if ($suggestions->isEmpty()) {
            return back()->with('error', 'No pending suggestions selected.');
        }

        // Group by warehouse + supplier: one draft PO per combination.
        $groups = $suggestions->groupBy(fn (ReplenishmentSuggestion $s) => $s->warehouse_id.'|'.($s->preferred_supplier_id ?? 0));

        $created = 0;

        foreach ($groups as $group) {
            $first = $group->first();
            $supplierId = $first->preferred_supplier_id;

            if (! $supplierId) {
                continue;
            }

            $lines = $group->map(fn (ReplenishmentSuggestion $s) => [
                'item_id' => $s->item_id,
                'unit_id' => $s->item->unit_id,
                'quantity' => (float) ($s->adjusted_quantity ?? $s->suggested_quantity ?? 0),
                'unit_price' => 0,
            ])->filter(fn ($l) => $l['quantity'] > 0)->values()->all();

            if ($lines === []) {
                continue;
            }

            $po = DB::transaction(function () use ($first, $supplierId, $lines, $numbers, $poService, $request): PurchaseOrder {
                $order = new PurchaseOrder;
                $order->po_number = $numbers->generate();
                $order->supplier_id = $supplierId;
                $order->warehouse_id = $first->warehouse_id;
                $order->procurement_team_id = $first->procurement_team_id;
                $order->order_date = now()->toDateString();
                $order->status = PurchaseOrderStatus::Draft;
                $order->created_by = $request->user()->id;
                $order->updated_by = $request->user()->id;

                return $poService->save($order, [], $lines);
            });

            ReplenishmentSuggestion::query()
                ->whereIn('id', $group->pluck('id'))
                ->update([
                    'status' => ReplenishmentStatus::Converted->value,
                    'purchase_order_id' => $po->id,
                ]);

            $created++;
            $logger->log('purchase_orders', 'create', "Created draft {$po->po_number} from replenishment suggestions.", $po);
        }

        if ($created === 0) {
            return back()->with('error', 'No draft purchase orders were created. Assign a preferred supplier to the selected suggestions first.');
        }

        return redirect()->route('procurement.purchase-orders.drafts')->with('success', "Created {$created} draft purchase order(s) from suggestions.");
    }
}
