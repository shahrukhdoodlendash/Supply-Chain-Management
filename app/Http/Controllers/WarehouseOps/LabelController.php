<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Printable warehouse labels rendered as plain Blade + CSS.
 * Barcode graphics are generated client-side with a tiny Code128
 * implementation in public/js/scm.js (canvas) — no external dependency.
 */
class LabelController extends Controller
{
    use AuthorizesWarehouseAccess;

    private const TYPES = [
        'item' => 'Item Label',
        'batch' => 'Batch Label',
        'bin' => 'Bin Label',
        'rack' => 'Rack Label',
        'location' => 'Warehouse Location Label',
    ];

    private const SIZES = ['small' => '50×30 mm', 'medium' => '100×60 mm', 'large' => '100×150 mm'];

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('labels.print'), 403);

        $accessibleIds = $this->accessibleWarehouseIds();

        return view('warehouse.labels.index', [
            'types' => self::TYPES,
            'sizes' => self::SIZES,
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->get(['id', 'sku', 'name']),
            'batches' => InventoryBatch::query()->with('item')
                ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
                ->latest()->limit(300)->get(),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->get(),
            'bins' => WarehouseBin::query()->with('rack.zone', 'warehouse')
                ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
                ->get(),
        ]);
    }

    public function print(Request $request): View
    {
        abort_unless($request->user()->can('labels.print'), 403);

        $validated = $request->validate([
            'label_type' => ['required', 'in:item,batch,bin,rack,location'],
            'label_size' => ['required', 'in:small,medium,large'],
            'quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'item_id' => ['nullable', 'exists:items,id', 'required_if:label_type,item'],
            'inventory_batch_id' => ['nullable', 'exists:inventory_batches,id', 'required_if:label_type,batch'],
            'warehouse_bin_id' => ['nullable', 'exists:warehouse_bins,id', 'required_if:label_type,bin'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id', 'required_if:label_type,location'],
            'rack_id' => ['nullable', 'exists:warehouse_racks,id', 'required_if:label_type,rack'],
        ]);

        $type = $validated['label_type'];
        $subject = match ($type) {
            'item' => Item::findOrFail($validated['item_id']),
            'batch' => InventoryBatch::with('item')->findOrFail($validated['inventory_batch_id']),
            'bin' => WarehouseBin::with('rack.zone', 'warehouse')->findOrFail($validated['warehouse_bin_id']),
            'rack' => WarehouseRack::with('zone', 'warehouse')->findOrFail($validated['rack_id']),
            'location' => Warehouse::findOrFail($validated['warehouse_id']),
        };

        $subjectWarehouseId = match ($type) {
            'batch' => $subject->warehouse_id,
            'bin', 'rack' => $subject->warehouse_id,
            'location' => $subject->id,
            default => null,
        };
        $this->abortUnlessWarehouseAccess($request, $subjectWarehouseId === null ? null : (int) $subjectWarehouseId);

        // Barcode value: prefer a registered barcode, else derive from SKU/code.
        $barcode = ItemBarcode::query()
            ->where('is_active', true)
            ->when($type === 'item', fn ($q) => $q->where('item_id', $subject->id)->where('type', 'item'))
            ->when($type === 'batch', fn ($q) => $q->where('inventory_batch_id', $subject->id)->where('type', 'batch'))
            ->when($type === 'bin', fn ($q) => $q->where('warehouse_bin_id', $subject->id)->where('type', 'location'))
            ->when($type === 'location', fn ($q) => $q->where('warehouse_id', $subject->id)->where('type', 'location'))
            ->value('barcode') ?? $this->deriveBarcode($type, $subject);

        return view('warehouse.labels.print', [
            'type' => $type,
            'size' => $validated['label_size'],
            'types' => self::TYPES,
            'sizes' => self::SIZES,
            'quantity' => (int) $validated['quantity'],
            'subject' => $subject,
            'barcode' => $barcode,
        ]);
    }

    private function deriveBarcode(string $type, mixed $subject): string
    {
        return match ($type) {
            'item' => $subject->barcode ?: $subject->sku,
            'batch' => 'BAT-'.$subject->batch_number,
            'bin' => 'BIN-'.$subject->fullCode(),
            'rack' => 'RACK-'.$subject->code,
            'location' => 'WH-'.$subject->code,
            default => 'LBL-'.uniqid(),
        };
    }
}
