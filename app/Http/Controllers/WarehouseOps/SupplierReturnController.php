<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\ReturnReason;
use App\Enums\SupplierReturnStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\SupplierReplacement;
use App\Models\SupplierReturn;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use App\Services\SupplierReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierReturnController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly SupplierReturnService $returns) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('supplier_returns.view'), 403);

        $returns = $this->scopeQueryToAccessibleWarehouses(SupplierReturn::query())
            ->with(['supplier', 'warehouse', 'goodsReceipt', 'creator', 'items.item'])
            ->withCount('items')
            ->when($request->input('search'), fn ($q, $s) => $q->where('return_number', 'like', "%{$s}%"))
            ->when($request->integer('supplier_id'), fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('warehouse.returns.index', [
            'returns' => $returns,
            'statuses' => SupplierReturnStatus::options(),
            'reasons' => ReturnReason::options(),
            'suppliers' => Supplier::query()->active()->orderBy('name')->pluck('name', 'id'),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'filters' => $request->only(['search', 'supplier_id', 'warehouse_id', 'status']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('supplier_returns.create'), 403);

        $goodsReceipt = null;

        if ($request->filled('goods_receipt_id')) {
            $goodsReceipt = GoodsReceipt::query()
                ->with(['supplier', 'warehouse', 'items.item.unit'])
                ->findOrFail($request->integer('goods_receipt_id'));

            $this->abortUnlessWarehouseAccess($request, (int) $goodsReceipt->warehouse_id);
        }

        return view('warehouse.returns.form', [
            'return' => new SupplierReturn,
            'reasons' => ReturnReason::options(),
            'suppliers' => Supplier::query()->active()->orderBy('name')->pluck('name', 'id'),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'goodsReceipt' => $goodsReceipt,
            'eligibleGrns' => $this->scopeQueryToAccessibleWarehouses(GoodsReceipt::query())->with('supplier')->whereNotIn('status', ['draft', 'cancelled'])->latest()->limit(200)->get(),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'units' => Unit::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.create'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'goods_receipt_id' => ['nullable', 'exists:goods_receipts,id'],
            'purchase_order_id' => ['nullable', 'exists:purchase_orders,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'return_date' => ['required', 'date'],
            'reason' => ['required', Rule::enum(ReturnReason::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.unit_id' => ['nullable', 'exists:units,id'],
            'items.*.inventory_batch_id' => ['nullable', 'exists:inventory_batches,id'],
            'items.*.warehouse_bin_id' => ['nullable', 'exists:warehouse_bins,id'],
            'items.*.return_quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.reason' => ['nullable', 'string', 'max:60'],
            'items.*.condition' => ['nullable', 'string', 'max:40'],
        ]);

        $return = DB::transaction(function () use ($validated, $request): SupplierReturn {
            $grn = isset($validated['goods_receipt_id']) ? GoodsReceipt::find($validated['goods_receipt_id']) : null;

            if ($grn !== null) {
                $this->abortUnlessWarehouseAccess($request, (int) $grn->warehouse_id);
            }

            $return = SupplierReturn::create([
                'return_number' => $this->returns->nextReturnNumber(),
                'supplier_id' => $validated['supplier_id'],
                'goods_receipt_id' => $validated['goods_receipt_id'] ?? null,
                'purchase_order_id' => $validated['purchase_order_id'] ?? $grn?->purchase_order_id,
                'warehouse_id' => $validated['warehouse_id'],
                'return_date' => $validated['return_date'],
                'reason' => $validated['reason'],
                'description' => $validated['description'] ?? null,
                'status' => SupplierReturnStatus::Draft,
                'created_by' => $request->user()->id,
            ]);

            foreach ($validated['items'] as $line) {
                $return->items()->create([
                    'item_id' => $line['item_id'],
                    'unit_id' => $line['unit_id'] ?? null,
                    'inventory_batch_id' => $line['inventory_batch_id'] ?? null,
                    'warehouse_bin_id' => $line['warehouse_bin_id'] ?? null,
                    'original_received_quantity' => $this->receivedQty($line['item_id'], $grn?->id),
                    'return_quantity' => $line['return_quantity'],
                    'reason' => $line['reason'] ?? null,
                    'condition' => $line['condition'] ?? 'good',
                ]);
            }

            return $return;
        });

        $logger->log('supplier_returns', 'create', "Created supplier return {$return->return_number}.", $return);

        return redirect()->route('warehouse.returns.show', $return)->with('success', "Return {$return->return_number} created as draft.");
    }

    public function show(Request $request, SupplierReturn $return): View
    {
        abort_unless($request->user()->can('supplier_returns.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);

        $return->load([
            'supplier', 'warehouse', 'goodsReceipt', 'purchaseOrder', 'creator',
            'items.item.unit', 'items.batch', 'items.bin', 'replacements.item', 'replacements.goodsReceipt',
        ]);

        return view('warehouse.returns.show', compact('return'));
    }

    public function submit(Request $request, SupplierReturn $return): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.create'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);
        abort_unless($return->status === SupplierReturnStatus::Draft, 403);

        $return->update(['status' => SupplierReturnStatus::Submitted]);

        return back()->with('success', 'Return submitted for approval.');
    }

    public function approve(Request $request, SupplierReturn $return, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.approve'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);
        abort_unless($return->status === SupplierReturnStatus::Submitted, 403);

        $return->update(['status' => SupplierReturnStatus::Approved, 'approved_by' => $request->user()->id]);
        $logger->log('supplier_returns', 'approve', "Approved supplier return {$return->return_number}.", $return);

        return back()->with('success', 'Return approved.');
    }

    public function dispatch(Request $request, SupplierReturn $return): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.dispatch'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);

        $this->returns->dispatch($return, $request->user());

        return redirect()->route('warehouse.returns.show', $return->fresh())->with('success', "Return {$return->return_number} dispatched — stock removed.");
    }

    public function complete(Request $request, SupplierReturn $return): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.complete'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);

        $this->returns->complete($return, $request->user());

        return redirect()->route('warehouse.returns.show', $return->fresh())->with('success', "Return {$return->return_number} completed.");
    }

    public function reject(Request $request, SupplierReturn $return): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.approve'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);

        $this->returns->reject($return, $request->user());

        return redirect()->route('warehouse.returns.index')->with('success', "Return {$return->return_number} rejected.");
    }

    public function cancel(Request $request, SupplierReturn $return): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.create'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);

        $this->returns->cancel($return, $request->user());

        return redirect()->route('warehouse.returns.index')->with('success', "Return {$return->return_number} cancelled.");
    }

    /**
     * Record an expected replacement against a return.
     */
    public function storeReplacement(Request $request, SupplierReturn $return, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.complete'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);

        $validated = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        SupplierReplacement::create($validated + [
            'supplier_return_id' => $return->id,
            'supplier_id' => $return->supplier_id,
            'status' => 'pending',
        ]);

        $logger->log('supplier_returns', 'replacement', "Recorded replacement expectation on {$return->return_number}.", $return);

        return back()->with('success', 'Replacement recorded — it will be received through a normal GRN.');
    }

    public function destroy(Request $request, SupplierReturn $return, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('supplier_returns.create'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $return->warehouse_id);
        abort_unless($return->status === SupplierReturnStatus::Draft, 403);

        $return->delete();
        $logger->log('supplier_returns', 'delete', "Deleted draft return {$return->return_number}.", $return);

        return redirect()->route('warehouse.returns.index')->with('success', 'Draft return deleted.');
    }

    private function receivedQty(int $itemId, ?int $grnId): ?float
    {
        if (! $grnId) {
            return null;
        }

        return (float) GoodsReceiptItem::query()
            ->where('goods_receipt_id', $grnId)
            ->where('item_id', $itemId)
            ->sum('received_quantity') ?: null;
    }
}
