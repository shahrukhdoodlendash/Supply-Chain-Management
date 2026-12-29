<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\AdjustmentReason;
use App\Enums\StockAdjustmentStatus;
use App\Enums\StockMovementType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use App\Services\StockLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockAdjustmentController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('adjustments.view'), 403);

        $adjustments = $this->scopeQueryToAccessibleWarehouses(StockAdjustment::query())
            ->with(['warehouse', 'requester', 'approver', 'items.item'])
            ->withCount('items')
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('warehouse.adjustments.index', [
            'adjustments' => $adjustments,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'reasons' => AdjustmentReason::options(),
            'statuses' => StockAdjustmentStatus::options(),
            'filters' => $request->only(['warehouse_id', 'status']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('adjustments.create'), 403);

        return view('warehouse.adjustments.form', [
            'adjustment' => new StockAdjustment,
            'reasons' => AdjustmentReason::options(),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('adjustments.create'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'reason' => ['required', Rule::enum(AdjustmentReason::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.warehouse_bin_id' => ['nullable', 'exists:warehouse_bins,id'],
            'items.*.inventory_batch_id' => ['nullable', 'exists:inventory_batches,id'],
            'items.*.adjusted_quantity' => ['required', 'numeric', 'min:0'],
        ]);

        $adjustment = DB::transaction(function () use ($validated, $request): StockAdjustment {
            $adjustment = StockAdjustment::create([
                'adjustment_number' => $this->nextNumber(),
                'warehouse_id' => $validated['warehouse_id'],
                'reason' => $validated['reason'],
                'status' => StockAdjustmentStatus::Pending,
                'notes' => $validated['notes'] ?? null,
                'requested_by' => $request->user()->id,
            ]);

            foreach ($validated['items'] as $line) {
                $systemQty = $this->systemQuantity((int) $validated['warehouse_id'], (int) $line['item_id'], $line['warehouse_bin_id'] ?? null, $line['inventory_batch_id'] ?? null);
                $adjusted = (float) $line['adjusted_quantity'];

                StockAdjustmentItem::create([
                    'stock_adjustment_id' => $adjustment->id,
                    'item_id' => $line['item_id'],
                    'warehouse_bin_id' => $line['warehouse_bin_id'] ?? null,
                    'inventory_batch_id' => $line['inventory_batch_id'] ?? null,
                    'system_quantity' => $systemQty,
                    'adjusted_quantity' => $adjusted,
                    'variance' => $adjusted - $systemQty,
                ]);
            }

            return $adjustment;
        });

        $adjustment->load('items');

        $logger->log('adjustments', 'create', "Created adjustment {$adjustment->adjustment_number}.", $adjustment);

        return redirect()->route('warehouse.adjustments.show', $adjustment)->with('success', "Adjustment {$adjustment->adjustment_number} created for approval.");
    }

    public function show(Request $request, StockAdjustment $adjustment): View
    {
        abort_unless($request->user()->can('adjustments.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $adjustment->warehouse_id);

        $adjustment->load(['warehouse', 'requester', 'approver', 'items.item.unit', 'items.bin', 'items.batch']);

        return view('warehouse.adjustments.show', compact('adjustment'));
    }

    public function approve(Request $request, StockAdjustment $adjustment, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('adjustments.approve'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $adjustment->warehouse_id);

        if ($adjustment->status !== StockAdjustmentStatus::Pending) {
            return back()->with('error', 'Only pending adjustments can be approved.');
        }

        if ((int) $adjustment->requested_by === (int) $request->user()->id) {
            return back()->with('error', 'You cannot approve your own adjustment request.');
        }

        DB::transaction(function () use ($adjustment, $request): void {
            $lines = [];

            foreach ($adjustment->items as $item) {
                $variance = (float) $item->variance;

                if (abs($variance) < 0.0001) {
                    continue;
                }

                $lines[] = [
                    'item_id' => $item->item_id,
                    'quantity' => abs($variance),
                    'bucket' => StockLedgerService::BUCKET_ON_HAND,
                    'direction' => $variance > 0 ? 'in' : 'out',
                    'warehouse_bin_id' => $item->warehouse_bin_id,
                    'inventory_batch_id' => $item->inventory_batch_id,
                ];
            }

            if ($lines !== []) {
                app(StockLedgerService::class)->record(
                    StockMovementType::StockAdjustment,
                    $adjustment->warehouse_id,
                    $lines,
                    $adjustment,
                    "Adjustment {$adjustment->adjustment_number} approved ({$adjustment->reason->label()}).",
                    $request->user()->id,
                );
            }

            $adjustment->update([
                'status' => StockAdjustmentStatus::Approved,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
        });

        $logger->log('adjustments', 'approve', "Approved adjustment {$adjustment->adjustment_number}.", $adjustment);

        return redirect()->route('warehouse.adjustments.show', $adjustment)->with('success', "Adjustment {$adjustment->adjustment_number} approved and posted to the stock ledger.");
    }

    public function reject(Request $request, StockAdjustment $adjustment, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('adjustments.approve'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $adjustment->warehouse_id);

        if ($adjustment->status !== StockAdjustmentStatus::Pending) {
            return back()->with('error', 'Only pending adjustments can be rejected.');
        }

        $adjustment->update(['status' => StockAdjustmentStatus::Rejected]);
        $logger->log('adjustments', 'reject', "Rejected adjustment {$adjustment->adjustment_number}.", $adjustment);

        return redirect()->route('warehouse.adjustments.index')->with('success', "Adjustment {$adjustment->adjustment_number} rejected.");
    }

    private function systemQuantity(int $warehouseId, int $itemId, ?int $binId, ?int $batchId): float
    {
        $balance = StockBalance::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->when($binId === null, fn ($q) => $q->whereNull('warehouse_bin_id'), fn ($q) => $q->where('warehouse_bin_id', $binId))
            ->when($batchId === null, fn ($q) => $q->whereNull('inventory_batch_id'), fn ($q) => $q->where('inventory_batch_id', $batchId))
            ->first();

        return (float) ($balance?->on_hand_quantity ?? 0);
    }

    private function nextNumber(): string
    {
        $latest = StockAdjustment::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'ADJ-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }
}
