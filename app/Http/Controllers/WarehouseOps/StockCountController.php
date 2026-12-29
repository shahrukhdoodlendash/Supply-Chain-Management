<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\AdjustmentReason;
use App\Enums\StockAdjustmentStatus;
use App\Enums\StockCountType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseZone;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockCountController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('cycle_counts.view'), 403);

        $counts = $this->scopeQueryToAccessibleWarehouses(StockCount::query())
            ->with(['warehouse', 'creator', 'zone', 'bin', 'item'])
            ->withCount('items')
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('warehouse.counts.index', [
            'counts' => $counts,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'filters' => $request->only(['warehouse_id', 'status']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('cycle_counts.create'), 403);

        $warehouseId = $request->integer('warehouse_id');
        $this->abortUnlessWarehouseAccess($request, $warehouseId ?: null);

        return view('warehouse.counts.form', [
            'count' => new StockCount,
            'countTypes' => StockCountType::options(),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'selectedWarehouse' => $warehouseId,
            'zones' => $warehouseId ? WarehouseZone::query()->where('warehouse_id', $warehouseId)->orderBy('code')->get() : collect(),
            'bins' => $warehouseId ? WarehouseBin::query()->where('warehouse_id', $warehouseId)->with('rack.zone')->orderBy('code')->get() : collect(),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('cycle_counts.create'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'count_type' => ['required', Rule::enum(StockCountType::class)],
            'warehouse_zone_id' => ['nullable', 'exists:warehouse_zones,id'],
            'warehouse_bin_id' => ['nullable', 'exists:warehouse_bins,id'],
            'item_id' => ['nullable', 'exists:items,id'],
            'scheduled_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $count = DB::transaction(function () use ($validated, $request): StockCount {
            $count = StockCount::create($validated + [
                'count_number' => $this->nextCountNumber(),
                'status' => 'open',
                'created_by' => $request->user()->id,
            ]);

            $this->generateCountSheet($count);

            return $count;
        });

        $logger->log('cycle_counts', 'create', "Created stock count {$count->count_number}.", $count);

        return redirect()->route('warehouse.counts.show', $count)->with('success', "Count {$count->count_number} created with ".$count->items()->count().' lines.');
    }

    public function show(Request $request, StockCount $count): View
    {
        abort_unless($request->user()->can('cycle_counts.view'), '403');
        $this->abortUnlessWarehouseAccess($request, (int) $count->warehouse_id);

        $count->load(['warehouse', 'creator', 'zone', 'bin', 'item', 'items.item.unit', 'items.bin.rack.zone', 'items.batch', 'items.counter', 'items.verifier']);

        return view('warehouse.counts.show', compact('count'));
    }

    /**
     * Save physical counts for count sheet lines.
     */
    public function updateCounts(Request $request, StockCount $count): RedirectResponse
    {
        abort_unless($request->user()->can('cycle_counts.create'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $count->warehouse_id);
        abort_unless($count->status === 'open', 403);

        $validated = $request->validate([
            'counts' => ['required', 'array'],
            'counts.*.physical_quantity' => ['nullable', 'numeric', 'min:0'],
            'counts.*.reason' => ['nullable', 'string', 'max:60'],
        ]);

        DB::transaction(function () use ($count, $validated, $request): void {
            foreach ($count->items as $line) {
                $input = $validated['counts'][$line->id] ?? null;

                if ($input === null || ! array_key_exists('physical_quantity', $input) || $input['physical_quantity'] === null || $input['physical_quantity'] === '') {
                    continue;
                }

                $physical = (float) $input['physical_quantity'];

                $line->update([
                    'physical_quantity' => $physical,
                    'variance' => $physical - (float) $line->system_quantity,
                    'reason' => $input['reason'] ?? null,
                    'counted_by' => $request->user()->id,
                ]);
            }
        });

        return back()->with('success', 'Physical counts saved.');
    }

    public function verify(Request $request, StockCount $count): RedirectResponse
    {
        abort_unless($request->user()->can('cycle_counts.verify'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $count->warehouse_id);
        abort_unless($count->status === 'open', 403);

        $validated = $request->validate([
            'verify' => ['required', 'array'],
            'verify.*' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($count, $request): void {
            foreach ($count->items as $line) {
                if ($line->physical_quantity === null) {
                    continue;
                }

                $line->update(['verified_by' => $request->boolean("verify.{$line->id}") ? $request->user()->id : null]);
            }

            $count->update(['status' => 'completed']);
        });

        $logger = app(ActivityLogger::class);
        $logger->log('cycle_counts', 'verify', "Completed stock count {$count->count_number}.", $count);

        return redirect()->route('warehouse.counts.show', $count)->with('success', "Count {$count->count_number} completed.");
    }

    public function destroy(Request $request, StockCount $count, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('cycle_counts.create'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $count->warehouse_id);
        abort_unless($count->status === 'open', 403);

        $count->delete();
        $logger->log('cycle_counts', 'delete', "Deleted stock count {$count->count_number}.", $count);

        return redirect()->route('warehouse.counts.index')->with('success', 'Count deleted.');
    }

    /**
     * Generate adjustment request from count variances.
     */
    public function createAdjustment(Request $request, StockCount $count, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('adjustments.create'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $count->warehouse_id);

        $validated = $request->validate([
            'reason' => ['required', Rule::enum(AdjustmentReason::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $varianceLines = $count->items()->whereNotNull('variance')->where('variance', '!=', 0)->get();

        if ($varianceLines->isEmpty()) {
            return back()->with('error', 'No variances to adjust.');
        }

        $adjustment = DB::transaction(function () use ($count, $varianceLines, $validated, $request): StockAdjustment {
            $adjustment = StockAdjustment::create([
                'adjustment_number' => $this->nextAdjustmentNumber(),
                'warehouse_id' => $count->warehouse_id,
                'reason' => $validated['reason'],
                'status' => StockAdjustmentStatus::Pending,
                'notes' => ($validated['notes'] ?? '')." From count {$count->count_number}.",
                'requested_by' => $request->user()->id,
            ]);

            foreach ($varianceLines as $line) {
                StockAdjustmentItem::create([
                    'stock_adjustment_id' => $adjustment->id,
                    'item_id' => $line->item_id,
                    'warehouse_bin_id' => $line->warehouse_bin_id,
                    'inventory_batch_id' => $line->inventory_batch_id,
                    'system_quantity' => $line->system_quantity,
                    'adjusted_quantity' => $line->physical_quantity,
                    'variance' => $line->variance,
                ]);
            }

            return $adjustment;
        });

        $logger->log('adjustments', 'create', "Created adjustment {$adjustment->adjustment_number} from count {$count->count_number}.", $adjustment);

        return redirect()->route('warehouse.adjustments.show', $adjustment)->with('success', "Adjustment {$adjustment->adjustment_number} created for approval.");
    }

    /**
     * Populate the count sheet from current stock balances matching the
     * count scope (warehouse / zone / bin / item).
     */
    private function generateCountSheet(StockCount $count): void
    {
        $balances = StockBalance::query()
            ->where('warehouse_id', $count->warehouse_id)
            ->where('on_hand_quantity', '>', 0)
            ->when($count->warehouse_bin_id, fn ($q) => $q->where('warehouse_bin_id', $count->warehouse_bin_id))
            ->when($count->item_id, fn ($q) => $q->where('item_id', $count->item_id))
            ->when($count->warehouse_zone_id && ! $count->warehouse_bin_id, function ($q) use ($count): void {
                $q->whereHas('bin', fn ($b) => $b->where('warehouse_zone_id', $count->warehouse_zone_id));
            })
            ->get();

        foreach ($balances as $balance) {
            StockCountItem::create([
                'stock_count_id' => $count->id,
                'item_id' => $balance->item_id,
                'warehouse_bin_id' => $balance->warehouse_bin_id,
                'inventory_batch_id' => $balance->inventory_batch_id,
                'system_quantity' => $balance->on_hand_quantity,
            ]);
        }
    }

    private function nextCountNumber(): string
    {
        $latest = StockCount::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'CNT-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }

    private function nextAdjustmentNumber(): string
    {
        $latest = StockAdjustment::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'ADJ-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }
}
