<?php

namespace App\Http\Controllers\MasterSetup;

use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemParTarget;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ParTargetController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('par_targets.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $itemId = $request->input('item_id');
        $warehouseId = $request->input('warehouse_id');
        $status = $request->input('status');

        $parTargets = $this->scopeQueryToAccessibleWarehouses(ItemParTarget::query())
            ->with(['item.unit', 'warehouse'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('item', function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                })->orWhereHas('warehouse', function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($itemId, fn ($q) => $q->where('item_id', $itemId))
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $items = Item::query()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->sku} — {$i->name}"]);
        $warehouses = $this->scopeWarehouseOptionsQuery(Warehouse::query()->orderBy('name'))->get()->mapWithKeys(fn (Warehouse $w) => [$w->id => "{$w->code} — {$w->name}"]);

        return view('master-setup.par-targets.index', compact(
            'parTargets',
            'items',
            'warehouses',
            'search',
            'itemId',
            'warehouseId',
            'status'
        ));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('par_targets.create'), 403);

        return view('master-setup.par-targets.form', [
            'parTarget' => new ItemParTarget([
                'item_id' => $request->input('item_id'),
                'warehouse_id' => $request->input('warehouse_id'),
                'par_target' => 0,
                'min_quantity' => 0,
                'max_quantity' => 0,
                'reorder_threshold' => 0,
                'is_active' => true,
            ]),
            'items' => Item::query()->active()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->sku} — {$i->name}"]),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->get()->mapWithKeys(fn (Warehouse $w) => [$w->id => "{$w->code} — {$w->name}"]),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('par_targets.create'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $request->validate([
            'item_id' => ['required', Rule::exists('items', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'par_target' => ['required', 'numeric', 'min:0'],
            'min_quantity' => ['required', 'numeric', 'min:0'],
            'max_quantity' => ['required', 'numeric', 'min:0', 'gte:min_quantity'],
            'reorder_threshold' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);

        if ($validated['is_active'] && $this->hasActiveConflict((int) $validated['item_id'], (int) $validated['warehouse_id'])) {
            return back()
                ->withInput()
                ->withErrors(['warehouse_id' => 'An active PAR configuration already exists for this item and warehouse.']);
        }

        $validated['created_by'] = $request->user()->id;
        $validated['updated_by'] = $request->user()->id;

        $parTarget = ItemParTarget::create($validated);
        $parTarget->load(['item', 'warehouse']);

        $logger->log(
            'par_targets',
            'create',
            "Created PAR target for {$parTarget->item->sku} at {$parTarget->warehouse->code}.",
            $parTarget
        );

        return redirect()->route('par-targets.index')->with('success', 'PAR target configuration created successfully.');
    }

    public function show(Request $request, ItemParTarget $parTarget): View
    {
        abort_unless($request->user()->can('par_targets.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $parTarget->warehouse_id);

        $parTarget->load(['item.unit', 'item.category', 'warehouse', 'creator', 'updater']);

        return view('master-setup.par-targets.show', compact('parTarget'));
    }

    public function edit(Request $request, ItemParTarget $parTarget): View
    {
        abort_unless($request->user()->can('par_targets.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $parTarget->warehouse_id);

        $items = Item::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $parTarget->item_id))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Item $i) => [$i->id => "{$i->sku} — {$i->name}"]);

        $warehouses = $this->scopeWarehouseOptionsQuery(Warehouse::query())
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $parTarget->warehouse_id))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Warehouse $w) => [$w->id => "{$w->code} — {$w->name}"]);

        return view('master-setup.par-targets.form', compact('parTarget', 'items', 'warehouses'));
    }

    public function update(Request $request, ItemParTarget $parTarget, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('par_targets.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $parTarget->warehouse_id);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'par_target' => ['required', 'numeric', 'min:0'],
            'min_quantity' => ['required', 'numeric', 'min:0'],
            'max_quantity' => ['required', 'numeric', 'min:0', 'gte:min_quantity'],
            'reorder_threshold' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        if ($validated['is_active'] && $this->hasActiveConflict((int) $validated['item_id'], (int) $validated['warehouse_id'], $parTarget->id)) {
            return back()
                ->withInput()
                ->withErrors(['warehouse_id' => 'Another active PAR configuration already exists for this item and warehouse.']);
        }

        $validated['updated_by'] = $request->user()->id;

        $parTarget->update($validated);
        $parTarget->load(['item', 'warehouse']);

        $logger->log(
            'par_targets',
            'update',
            "Updated PAR target for {$parTarget->item->sku} at {$parTarget->warehouse->code}.",
            $parTarget
        );

        return redirect()->route('par-targets.index')->with('success', 'PAR target configuration updated successfully.');
    }

    public function toggleStatus(Request $request, ItemParTarget $parTarget, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('par_targets.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $parTarget->warehouse_id);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $parTarget->is_active;

        if ($newState && $this->hasActiveConflict($parTarget->item_id, $parTarget->warehouse_id, $parTarget->id)) {
            $message = 'Another active PAR configuration already exists for this item and warehouse.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }

        $parTarget->update(['is_active' => $newState, 'updated_by' => $request->user()->id]);
        $logger->log('par_targets', 'status_change', ($newState ? 'Activated' : 'Deactivated')." PAR target #{$parTarget->id}.", $parTarget);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', 'PAR target status updated.');
    }

    public function destroy(Request $request, ItemParTarget $parTarget, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('par_targets.delete'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $parTarget->warehouse_id);

        $id = $parTarget->id;
        $parTarget->delete();
        $logger->log('par_targets', 'delete', "Deleted PAR target #{$id}.");

        return redirect()->route('par-targets.index')->with('success', 'PAR target deleted successfully.');
    }

    private function hasActiveConflict(int $itemId, int $warehouseId, ?int $ignoreId = null): bool
    {
        return ItemParTarget::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->where('is_active', true)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
