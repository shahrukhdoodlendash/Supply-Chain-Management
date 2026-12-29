<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\StockMovementType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('stock.view'), 403);

        $accessibleIds = $this->accessibleWarehouseIds();

        $balances = $this->scopeQueryToAccessibleWarehouses(StockBalance::query())
            ->with(['item.category', 'item.unit', 'warehouse', 'bin.rack.zone', 'batch'])
            ->whereHas('warehouse')
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->integer('item_id'), fn ($q, $id) => $q->where('item_id', $id))
            ->when($request->integer('category_id'), fn ($q, $id) => $q->whereHas('item', fn ($i) => $i->where('category_id', $id)))
            ->when($request->integer('bin_id'), fn ($q, $id) => $q->where('warehouse_bin_id', $id))
            ->when($request->input('batch'), fn ($q, $b) => $q->whereHas('batch', fn ($bt) => $bt->where('batch_number', 'like', "%{$b}%")))
            ->when($request->input('status') === 'in_stock', fn ($q) => $q->where('on_hand_quantity', '>', 0))
            ->when($request->input('status') === 'qc_hold', fn ($q) => $q->where('qc_hold_quantity', '>', 0))
            ->when($request->input('status') === 'empty', fn ($q) => $q->where('on_hand_quantity', '<=', 0)->where('qc_hold_quantity', '<=', 0))
            ->orderBy('item_id')
            ->paginate(25)
            ->withQueryString();

        return view('warehouse.stock.index', [
            'balances' => $balances,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'categories' => ItemCategory::query()->orderBy('name')->pluck('name', 'id'),
            'bins' => WarehouseBin::query()->with('rack.zone', 'warehouse')
                ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
                ->get()
                ->mapWithKeys(fn ($b) => [$b->id => $b->warehouse->code.' / '.$b->fullCode()]),
            'filters' => $request->only(['warehouse_id', 'item_id', 'category_id', 'bin_id', 'batch', 'status']),
        ]);
    }

    public function movements(Request $request): View
    {
        abort_unless($request->user()->can('stock.view'), 403);

        $movements = $this->scopeQueryToAccessibleWarehouses(StockMovement::query())
            ->with(['warehouse', 'items.item', 'items.bin', 'items.batch', 'creator', 'reference'])
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->integer('item_id'), fn ($q, $id) => $q->whereHas('items', fn ($i) => $i->where('item_id', $id)))
            ->when($request->input('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->input('date_from'), fn ($q, $d) => $q->whereDate('movement_date', '>=', $d))
            ->when($request->input('date_to'), fn ($q, $d) => $q->whereDate('movement_date', '<=', $d))
            ->latest('movement_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('warehouse.stock.movements', [
            'movements' => $movements,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'types' => StockMovementType::options(),
            'filters' => $request->only(['warehouse_id', 'item_id', 'type', 'date_from', 'date_to']),
        ]);
    }

    public function summary(Request $request): View
    {
        abort_unless($request->user()->can('stock.view'), 403);

        $warehouseId = $request->integer('warehouse_id') ?: null;
        $this->abortUnlessWarehouseAccess($request, $warehouseId);

        $rows = $this->scopeQueryToAccessibleWarehouses(StockBalance::query())
            ->selectRaw('item_id, SUM(on_hand_quantity) as on_hand, SUM(reserved_quantity) as reserved, SUM(qc_hold_quantity) as qc_hold')
            ->whereHas('warehouse')
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->groupBy('item_id')
            ->orderBy('item_id')
            ->paginate(25)
            ->withQueryString();

        $rows->setCollection(
            $rows->getCollection()->map(function ($row) {
                $row->item = Item::with('unit')->find($row->item_id);

                return $row;
            })
        );

        return view('warehouse.stock.summary', [
            'rows' => $rows,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'warehouseId' => $warehouseId,
        ]);
    }
}
