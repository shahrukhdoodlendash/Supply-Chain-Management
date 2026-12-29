<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StockMovementItem;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BatchController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('batches.view'), 403);

        $batches = $this->scopeQueryToAccessibleWarehouses(InventoryBatch::query())
            ->with(['item.unit', 'supplier', 'warehouse', 'goodsReceiptItem.goodsReceipt'])
            ->when($request->input('search'), function ($q, $s): void {
                $q->where('batch_number', 'like', "%{$s}%")
                    ->orWhereHas('item', fn ($i) => $i->where('sku', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%"));
            })
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->integer('item_id'), fn ($q, $id) => $q->where('item_id', $id))
            ->when($request->input('expiry') === 'expired', fn ($q) => $q->whereNotNull('expires_at')->where('expires_at', '<', now()->toDateString()))
            ->when($request->input('expiry') === '30', fn ($q) => $q->whereNotNull('expires_at')->whereBetween('expires_at', [now()->toDateString(), now()->addDays(30)->toDateString()]))
            ->when($request->input('expiry') === '15', fn ($q) => $q->whereNotNull('expires_at')->whereBetween('expires_at', [now()->toDateString(), now()->addDays(15)->toDateString()]))
            ->when($request->input('expiry') === '7', fn ($q) => $q->whereNotNull('expires_at')->whereBetween('expires_at', [now()->toDateString(), now()->addDays(7)->toDateString()]))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // Current quantities per batch
        $batchIds = $batches->pluck('id');
        $qtys = StockBalance::query()
            ->whereIn('inventory_batch_id', $batchIds)
            ->selectRaw('inventory_batch_id, SUM(on_hand_quantity) as qty')
            ->groupBy('inventory_batch_id')
            ->pluck('qty', 'inventory_batch_id');

        return view('warehouse.batches.index', [
            'batches' => $batches,
            'qtys' => $qtys,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'filters' => $request->only(['search', 'warehouse_id', 'item_id', 'expiry']),
        ]);
    }

    public function show(Request $request, InventoryBatch $batch): View
    {
        abort_unless($request->user()->can('batches.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $batch->warehouse_id);

        $batch->load(['item.unit', 'supplier', 'warehouse', 'goodsReceiptItem.goodsReceipt.purchaseOrder', 'goodsReceiptItem.goodsReceipt.supplier']);

        $balances = StockBalance::query()
            ->with(['bin.rack.zone'])
            ->where('inventory_batch_id', $batch->id)
            ->get();

        $movements = StockMovementItem::query()
            ->with(['stockMovement.warehouse', 'stockMovement.creator', 'bin'])
            ->where('inventory_batch_id', $batch->id)
            ->latest('id')
            ->limit(100)
            ->get();

        return view('warehouse.batches.show', compact('batch', 'balances', 'movements'));
    }
}
