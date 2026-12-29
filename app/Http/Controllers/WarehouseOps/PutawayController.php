<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\GrnStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceiptItem;
use App\Models\Putaway;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Services\ActivityLogger;
use App\Services\PutawayService;
use App\Services\QcService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PutawayController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(
        private readonly PutawayService $putaway,
        private readonly QcService $qc,
    ) {}

    /**
     * Putaway queue: GRN items with QC-accepted quantity remaining.
     */
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('putaway.view'), 403);

        $warehouseId = $request->integer('warehouse_id') ?: null;
        $this->abortUnlessWarehouseAccess($request, $warehouseId);
        $accessibleIds = $this->accessibleWarehouseIds();

        $rows = GoodsReceiptItem::query()
            ->with(['item.unit', 'goodsReceipt.warehouse', 'batch', 'putaways.bin'])
            ->whereHas('goodsReceipt', fn ($q) => $q->where('status', '!=', GrnStatus::Cancelled->value))
            ->when($accessibleIds !== null, fn ($q) => $q->whereHas('goodsReceipt', fn ($g) => $g->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds)))
            ->when($warehouseId, fn ($q) => $q->whereHas('goodsReceipt', fn ($g) => $g->where('warehouse_id', $warehouseId)))
            ->orderByDesc('id')
            ->get()
            ->map(function (GoodsReceiptItem $item) {
                return [
                    'receipt_item' => $item,
                    'grn' => $item->goodsReceipt,
                    'eligible' => $this->qc->putawayEligibleQuantity($item),
                    'putaway' => $item->putaways->sum('quantity'),
                ];
            })
            ->filter(fn ($r) => $r['eligible'] > 0.0001)
            ->values();

        return view('warehouse.putaway.index', [
            'rows' => $rows,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'warehouseId' => $warehouseId,
        ]);
    }

    public function store(Request $request, GoodsReceiptItem $receiptItem, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('putaway.execute'), 403);

        $receiptItem->loadMissing('goodsReceipt');
        $this->abortUnlessWarehouseAccess($request, (int) $receiptItem->goodsReceipt->warehouse_id);

        $validated = $request->validate([
            'warehouse_bin_id' => ['required', 'exists:warehouse_bins,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $bin = WarehouseBin::query()->findOrFail($validated['warehouse_bin_id']);
        $this->abortUnlessWarehouseAccess($request, (int) $bin->warehouse_id);

        $this->putaway->putaway($receiptItem, $bin, (float) $validated['quantity'], $request->user());

        return redirect()->route('warehouse.putaway.index', ['warehouse_id' => $receiptItem->goodsReceipt->warehouse_id])
            ->with('success', 'Putaway recorded.');
    }

    public function history(Request $request): View
    {
        abort_unless($request->user()->can('putaway.view'), 403);

        $putaways = $this->scopeQueryToAccessibleWarehouses(Putaway::query())
            ->with(['item.unit', 'warehouse', 'bin.rack.zone', 'batch', 'creator'])
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->latest('putaway_at')
            ->paginate(20)
            ->withQueryString();

        return view('warehouse.putaway.history', [
            'putaways' => $putaways,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'warehouseId' => $request->integer('warehouse_id') ?: null,
        ]);
    }

    /**
     * Bins available for putaway within a warehouse (used by the form).
     */
    public function binsForWarehouse(Request $request, Warehouse $warehouse)
    {
        abort_unless($request->user()->can('putaway.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $warehouse->id);

        return WarehouseBin::query()
            ->where('warehouse_id', $warehouse->id)
            ->active()
            ->with('rack.zone')
            ->orderBy('code')
            ->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'label' => $b->fullCode().' — '.$b->name.($b->bin_type ? ' ('.$b->bin_type->label().')' : ''),
            ]);
    }
}
