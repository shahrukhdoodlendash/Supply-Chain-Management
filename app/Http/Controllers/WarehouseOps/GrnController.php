<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\GrnStatus;
use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use App\Services\ReceivingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GrnController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly ReceivingService $receiving) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('grn.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');

        $grns = $this->scopeQueryToAccessibleWarehouses(GoodsReceipt::query())
            ->with(['supplier', 'warehouse', 'purchaseOrder', 'receiver'])
            ->withCount('items')
            ->withSum('items as received_total', 'received_quantity')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($s) use ($search): void {
                    $s->where('grn_number', 'like', "%{$search}%")
                        ->orWhere('delivery_challan_no', 'like', "%{$search}%")
                        ->orWhereHas('purchaseOrder', fn ($p) => $p->where('po_number', 'like', "%{$search}%"))
                        ->orWhereHas('supplier', fn ($p) => $p->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->input('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->input('supplier_id'), fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($request->input('date_from'), fn ($q, $d) => $q->whereDate('received_date', '>=', $d))
            ->when($request->input('date_to'), fn ($q, $d) => $q->whereDate('received_date', '<=', $d))
            ->latest('received_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('warehouse.grn.index', [
            'grns' => $grns,
            'statuses' => GrnStatus::options(),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'suppliers' => Supplier::query()->active()->orderBy('name')->pluck('name', 'id'),
            'filters' => $request->only(['search', 'status', 'warehouse_id', 'supplier_id', 'date_from', 'date_to']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('grn.create'), 403);

        $purchaseOrder = null;
        $poItems = collect();

        if ($request->filled('purchase_order_id')) {
            $purchaseOrder = PurchaseOrder::query()
                ->with(['supplier', 'warehouse', 'items.item.unit', 'items'])
                ->where('status', PurchaseOrderStatus::Submitted)
                ->findOrFail($request->integer('purchase_order_id'));

            $this->abortUnlessWarehouseAccess($request, (int) $purchaseOrder->warehouse_id);

            $poItems = $purchaseOrder->items->map(function ($poItem) {
                return [
                    'po_item' => $poItem,
                    'previously_received' => $this->receiving->receivedForPoItem($poItem),
                    'outstanding' => $this->receiving->outstandingForPoItem($poItem),
                ];
            });
        }

        return view('warehouse.grn.form', [
            'grn' => new GoodsReceipt,
            'purchaseOrder' => $purchaseOrder,
            'poItems' => $poItems,
            'eligiblePos' => PurchaseOrder::query()
                ->with('supplier')
                ->where('status', PurchaseOrderStatus::Submitted)
                ->orderByDesc('order_date')
                ->limit(200)
                ->get()
                ->filter(fn (PurchaseOrder $po) => $request->user()->canAccessWarehouse((int) $po->warehouse_id)),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('grn.create'), 403);

        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $request->validate([
            'purchase_order_id' => ['required', 'exists:purchase_orders,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'received_date' => ['required', 'date'],
            'delivery_challan_no' => ['nullable', 'string', 'max:80'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:80'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.received_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.damaged_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.rejected_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.batch_number' => ['nullable', 'string', 'max:80'],
            'items.*.manufactured_at' => ['nullable', 'date'],
            'items.*.expires_at' => ['nullable', 'date'],
        ]);

        $po = PurchaseOrder::query()->with('items.item.unit')->findOrFail($validated['purchase_order_id']);

        $this->abortUnlessWarehouseAccess($request, (int) $po->warehouse_id);

        $grn = $this->receiving->createDraft($po, $validated, $validated['items'], $request->user());

        return redirect()->route('warehouse.grn.show', $grn)
            ->with('success', "Draft GRN {$grn->grn_number} created. Review and confirm to post stock.");
    }

    public function show(Request $request, GoodsReceipt $grn): View
    {
        abort_unless($request->user()->can('grn.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $grn->warehouse_id);

        $grn->load([
            'supplier', 'warehouse', 'purchaseOrder.items.item.unit', 'receiver',
            'items.item.unit', 'items.batch', 'items.inspections.inspector', 'items.putaways.bin',
        ]);

        $expiredItems = $grn->status === GrnStatus::Draft
            ? $grn->items->filter(fn ($item) => $this->receiving->requiresExpiryException($grn, $item))->values()
            : collect();

        return view('warehouse.grn.show', [
            'grn' => $grn,
            'expiredItems' => $expiredItems,
            'canReceiveExpired' => $request->user()->can('grn.receive_expired'),
        ]);
    }

    public function edit(Request $request, GoodsReceipt $grn): View
    {
        abort_unless($request->user()->can('grn.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $grn->warehouse_id);

        abort_unless($grn->status === GrnStatus::Draft, 403);

        $grn->load(['items.item.unit', 'items.purchaseOrderItem']);

        return view('warehouse.grn.form', [
            'grn' => $grn,
            'purchaseOrder' => $grn->purchaseOrder->load('items.item.unit'),
            'poItems' => $grn->purchaseOrder->items->map(fn ($poItem) => [
                'po_item' => $poItem,
                'previously_received' => $this->receiving->receivedForPoItem($poItem, $grn->id),
                'outstanding' => $this->receiving->outstandingForPoItem($poItem, $grn->id),
                'existing' => $grn->items->firstWhere('purchase_order_item_id', $poItem->id),
            ]),
            'eligiblePos' => collect(),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, GoodsReceipt $grn): RedirectResponse
    {
        abort_unless($request->user()->can('grn.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $grn->warehouse_id);
        abort_unless($grn->status === GrnStatus::Draft, 403);

        $validated = $request->validate([
            'received_date' => ['required', 'date'],
            'delivery_challan_no' => ['nullable', 'string', 'max:80'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:80'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.received_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.damaged_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.rejected_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.batch_number' => ['nullable', 'string', 'max:80'],
            'items.*.manufactured_at' => ['nullable', 'date'],
            'items.*.expires_at' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($grn, $validated): void {
            $grn->items()->delete();

            foreach ($grn->purchaseOrder->items as $poItem) {
                $line = $validated['items'][$poItem->id] ?? null;

                if ($line === null) {
                    continue;
                }

                $received = (float) ($line['received_quantity'] ?? 0);
                $damaged = (float) ($line['damaged_quantity'] ?? 0);
                $rejected = (float) ($line['rejected_quantity'] ?? 0);

                if ($received <= 0 && $damaged <= 0 && $rejected <= 0) {
                    continue;
                }

                $this->receiving->assertBatchDates($line, $poItem->item->sku);

                $grn->items()->create([
                    'purchase_order_item_id' => $poItem->id,
                    'item_id' => $poItem->item_id,
                    'unit_id' => $poItem->unit_id,
                    'ordered_quantity' => $poItem->quantity,
                    'received_quantity' => $received,
                    'damaged_quantity' => $damaged,
                    'rejected_quantity' => $rejected,
                    'accepted_quantity' => max(0.0, $received - $damaged - $rejected),
                    'batch_number' => $line['batch_number'] ?? null,
                    'manufactured_at' => $line['manufactured_at'] ?? null,
                    'expires_at' => $line['expires_at'] ?? null,
                ]);
            }

            $grn->update($validated);
        });

        return redirect()->route('warehouse.grn.show', $grn)->with('success', "GRN {$grn->grn_number} updated.");
    }

    public function confirm(Request $request, GoodsReceipt $grn, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('grn.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $grn->warehouse_id);

        $validated = $request->validate([
            'expiry_exception_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->receiving->confirm($grn, $request->user(), $validated['expiry_exception_reason'] ?? null);

        return redirect()->route('warehouse.grn.show', $grn)->with('success', "GRN {$grn->grn_number} confirmed — stock moved to QC hold.");
    }

    public function cancel(Request $request, GoodsReceipt $grn): RedirectResponse
    {
        abort_unless($request->user()->can('grn.cancel'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $grn->warehouse_id);

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->receiving->cancel($grn, $request->user(), $validated['reason'] ?? null);

        return redirect()->route('warehouse.grn.index')->with('success', "GRN {$grn->grn_number} cancelled.");
    }

    public function destroy(Request $request, GoodsReceipt $grn): RedirectResponse
    {
        abort_unless($request->user()->can('grn.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $grn->warehouse_id);
        abort_unless($grn->status === GrnStatus::Draft, 403);

        $grn->delete();

        return redirect()->route('warehouse.grn.index')->with('success', "Draft GRN {$grn->grn_number} deleted.");
    }
}
