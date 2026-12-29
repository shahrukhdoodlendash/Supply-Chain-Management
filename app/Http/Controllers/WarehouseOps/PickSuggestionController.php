<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\PickStrategy;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Warehouse;
use App\Services\PickSuggestionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PickSuggestionController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly PickSuggestionService $suggestions) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('picking.view'), 403);

        $items = Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id');
        $warehouses = $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id');

        $results = collect();
        $hasSearched = false;
        $expiredWarning = false;

        if ($request->filled('item_id') && $request->filled('warehouse_id')) {
            $this->abortUnlessRequestWarehouseAccess($request);

            $validated = $request->validate([
                'item_id' => ['required', 'exists:items,id'],
                'warehouse_id' => ['required', 'exists:warehouses,id'],
                'quantity' => ['required', 'numeric', 'gt:0'],
                'strategy' => ['required', Rule::enum(PickStrategy::class)],
            ]);

            $hasSearched = true;
            $item = Item::findOrFail($validated['item_id']);
            $strategy = PickStrategy::from($validated['strategy']);

            $results = $this->suggestions->suggest($item, (int) $validated['warehouse_id'], (float) $validated['quantity'], $strategy);
            $expiredWarning = $this->suggestions->hasExpiredStock($item, (int) $validated['warehouse_id']);
        }

        return view('warehouse.picking.index', [
            'items' => $items,
            'warehouses' => $warehouses,
            'strategies' => PickStrategy::options(),
            'results' => $results,
            'hasSearched' => $hasSearched,
            'expiredWarning' => $expiredWarning,
            'input' => $request->only(['item_id', 'warehouse_id', 'quantity', 'strategy']),
        ]);
    }
}
