<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\BarcodeType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BarcodeController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('barcode.manage'), 403);

        $search = trim((string) $request->input('search', ''));
        $type = $request->input('type');

        $accessibleIds = $this->accessibleWarehouseIds();

        $barcodes = ItemBarcode::query()
            ->with(['item', 'batch', 'warehouse', 'bin', 'supplier'])
            ->when($accessibleIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('warehouse_id')->orWhereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds)))
            ->when($search !== '', fn ($q) => $q->where('barcode', 'like', "%{$search}%"))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('warehouse.barcodes.index', [
            'barcodes' => $barcodes,
            'types' => BarcodeType::options(),
            'search' => $search,
            'type' => $type,
            'status' => $request->input('status'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('barcode.manage'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:120'],
            'type' => ['required', 'string', 'in:'.implode(',', array_column(BarcodeType::cases(), 'value'))],
            'item_id' => ['nullable', 'exists:items,id'],
            'inventory_batch_id' => ['nullable', 'exists:inventory_batches,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'warehouse_bin_id' => ['nullable', 'exists:warehouse_bins,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
        ]);

        $type = BarcodeType::from($validated['type']);

        // Uniqueness rules: non-supplier barcodes unique per type;
        // supplier barcodes unique per (barcode, supplier).
        $duplicate = ItemBarcode::query()
            ->where('barcode', $validated['barcode'])
            ->where('type', $type->value)
            ->when($type === BarcodeType::Supplier, fn ($q) => $q->where('supplier_id', $validated['supplier_id'] ?? 0))
            ->exists();

        if ($duplicate) {
            return back()->withErrors(['barcode' => 'This barcode is already registered for the selected type.'])->withInput();
        }

        if (! empty($validated['warehouse_bin_id'])) {
            $binWarehouseId = WarehouseBin::query()->whereKey($validated['warehouse_bin_id'])->value('warehouse_id');
            $this->abortUnlessWarehouseAccess($request, $binWarehouseId === null ? null : (int) $binWarehouseId);
        }

        $barcode = ItemBarcode::create($validated + ['is_active' => true]);
        $logger->log('barcodes', 'create', "Registered {$type->label()} {$barcode->barcode}.", $barcode);

        return redirect()->route('warehouse.barcodes.index')->with('success', 'Barcode registered.');
    }

    public function update(Request $request, ItemBarcode $barcode): RedirectResponse
    {
        abort_unless($request->user()->can('barcode.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, $barcode->warehouse_id === null ? null : (int) $barcode->warehouse_id);

        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $barcode->update($validated);

        return back()->with('success', 'Barcode status updated.');
    }

    public function destroy(Request $request, ItemBarcode $barcode, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('barcode.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, $barcode->warehouse_id === null ? null : (int) $barcode->warehouse_id);

        $barcode->delete();
        $logger->log('barcodes', 'delete', "Removed barcode {$barcode->barcode}.", $barcode);

        return redirect()->route('warehouse.barcodes.index')->with('success', 'Barcode removed.');
    }

    /**
     * Scanner-friendly lookup: resolves a barcode to its target.
     */
    public function lookup(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('barcode.manage') || $user->canAny(['transfer_in.create', 'transfer_in.receive']), 403);

        $request->validate(['code' => ['required', 'string', 'max:120']]);

        $barcode = ItemBarcode::query()
            ->active()
            ->with(['item.unit', 'batch', 'warehouse', 'bin.rack.zone', 'supplier'])
            ->where('barcode', $request->input('code'))
            ->first();

        if (! $barcode) {
            return response()->json(['found' => false], 404);
        }

        if (! $request->user()->canAccessWarehouse($barcode->warehouse_id === null ? null : (int) $barcode->warehouse_id)) {
            return response()->json(['found' => false], 404);
        }

        return response()->json([
            'found' => true,
            'type' => $barcode->type->value,
            'type_label' => $barcode->type->label(),
            'item' => $barcode->item ? [
                'id' => $barcode->item->id,
                'sku' => $barcode->item->sku,
                'name' => $barcode->item->name,
                'unit_id' => $barcode->item->unit_id,
                'unit' => $barcode->item->unit?->abbreviation,
                'is_active' => (bool) $barcode->item->is_active,
            ] : null,
            'batch' => $barcode->batch ? ['id' => $barcode->batch->id, 'number' => $barcode->batch->batch_number, 'expires_at' => $barcode->batch->expires_at?->toDateString(), 'manufactured_at' => $barcode->batch->manufactured_at?->toDateString()] : null,
            'warehouse' => $barcode->warehouse?->name,
            'location' => $barcode->bin?->fullCode(),
            'supplier' => $barcode->supplier?->name,
        ]);
    }

    /**
     * Lookup page (search form + result card).
     */
    public function search(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('barcode.manage'), 403);

        if ($request->expectsJson() || $request->filled('code')) {
            return $this->lookup($request);
        }

        return view('warehouse.barcodes.lookup');
    }

    public function createFormData(): JsonResponse
    {
        abort_unless(request()->user()->can('barcode.manage'), 403);

        $accessibleIds = $this->accessibleWarehouseIds();

        return response()->json([
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->get(['id', 'sku', 'name']),
            'batches' => InventoryBatch::query()
                ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
                ->latest()->limit(300)->get(['id', 'batch_number', 'item_id']),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->get(['id', 'name']),
            'bins' => WarehouseBin::query()->with('rack.zone')
                ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
                ->get()->map(fn ($b) => ['id' => $b->id, 'label' => $b->fullCode()]),
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
