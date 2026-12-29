<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Item;
use App\Models\ProcurementTeam;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use App\Services\PoNumberGeneratorService;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('purchase_orders.view'), 403);

        $scope = $request->routeIs('purchase-orders.drafts') ? 'draft' : 'all';

        $search = trim((string) $request->input('search', ''));
        $supplierId = $request->input('supplier_id');
        $warehouseId = $request->input('warehouse_id');
        $teamId = $request->input('team_id');
        $status = $request->input('status');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $createdBy = $request->input('created_by');

        $orders = $this->scopeQueryToAccessibleWarehouses(PurchaseOrder::query())
            ->with(['supplier', 'warehouse', 'procurementTeam', 'currency', 'creator'])
            ->withCount('items')
            ->withSum('items as total_quantity', 'quantity')
            ->when($scope === 'draft', fn ($q) => $q->where('status', PurchaseOrderStatus::Draft))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('po_number', 'like', "%{$search}%")
                        ->orWhere('reference_number', 'like', "%{$search}%");
                });
            })
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($teamId, fn ($q) => $q->where('procurement_team_id', $teamId))
            ->when($status && $scope === 'all', fn ($q) => $q->where('status', $status))
            ->when($dateFrom, fn ($q) => $q->whereDate('order_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('order_date', '<=', $dateTo))
            ->when($createdBy, fn ($q) => $q->where('created_by', $createdBy))
            ->latest('order_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('procurement.purchase-orders.index', [
            'orders' => $orders,
            'scope' => $scope,
            'statuses' => PurchaseOrderStatus::options(),
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'teams' => ProcurementTeam::query()->active()->orderBy('name')->pluck('name', 'id'),
            'creators' => User::query()->orderBy('name')->pluck('name', 'id'),
            'filters' => compact('search', 'supplierId', 'warehouseId', 'teamId', 'status', 'dateFrom', 'dateTo', 'createdBy'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('purchase_orders.create'), 403);

        return view('procurement.purchase-orders.form', [
            'order' => new PurchaseOrder([
                'order_date' => now()->toDateString(),
                'status' => PurchaseOrderStatus::Draft,
            ]),
            'lines' => [],
            ...$this->formData(),
        ]);
    }

    public function store(Request $request, PoNumberGeneratorService $numbers, PurchaseOrderService $service, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('purchase_orders.create'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $this->validateOrder($request);
        $lines = $this->validateLines($request);

        $order = new PurchaseOrder;
        $order->po_number = $numbers->generate();
        $order->status = PurchaseOrderStatus::Draft;
        $order->created_by = $request->user()->id;
        $order->updated_by = $request->user()->id;

        $service->save($order, $validated, $lines);
        $logger->log('purchase_orders', 'create', "Created draft {$order->po_number}.", $order);

        return redirect()->route('procurement.purchase-orders.show', $order)->with('success', "Draft {$order->po_number} created successfully.");
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): View
    {
        abort_unless($request->user()->can('purchase_orders.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $purchaseOrder->warehouse_id);

        $purchaseOrder->load([
            'supplier',
            'warehouse',
            'procurementTeam',
            'currency',
            'creator',
            'updater',
            'submitter',
            'items.item.category',
            'items.item.unit',
            'items.unit',
        ]);

        return view('procurement.purchase-orders.show', ['order' => $purchaseOrder]);
    }

    public function edit(Request $request, PurchaseOrder $purchaseOrder): View
    {
        abort_unless($request->user()->can('purchase_orders.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $purchaseOrder->warehouse_id);
        abort_unless($purchaseOrder->isDraft(), 403, 'Only draft purchase orders can be edited.');

        $purchaseOrder->load('items.item', 'items.unit');

        $lines = $purchaseOrder->items->map(fn ($line) => [
            'item_id' => $line->item_id,
            'unit_id' => $line->unit_id,
            'description' => $line->description,
            'quantity' => (float) $line->quantity,
            'unit_price' => (float) $line->unit_price,
            'discount_percent' => (float) $line->discount_percent,
            'tax_percent' => (float) $line->tax_percent,
        ])->all();

        return view('procurement.purchase-orders.form', [
            'order' => $purchaseOrder,
            'lines' => $lines,
            ...$this->formData($purchaseOrder),
        ]);
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $service, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('purchase_orders.edit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $purchaseOrder->warehouse_id);
        $this->abortUnlessRequestWarehouseAccess($request);
        abort_unless($purchaseOrder->isDraft(), 403, 'Only draft purchase orders can be edited.');

        $validated = $this->validateOrder($request);
        $lines = $this->validateLines($request);

        $validated['updated_by'] = $request->user()->id;

        $service->save($purchaseOrder, $validated, $lines);
        $logger->log('purchase_orders', 'update', "Updated draft {$purchaseOrder->po_number}.", $purchaseOrder);

        return redirect()->route('procurement.purchase-orders.show', $purchaseOrder)->with('success', "Draft {$purchaseOrder->po_number} updated successfully.");
    }

    public function duplicate(Request $request, PurchaseOrder $purchaseOrder, PoNumberGeneratorService $numbers, PurchaseOrderService $service, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('purchase_orders.duplicate'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $purchaseOrder->warehouse_id);

        $purchaseOrder->load('items');

        $newOrder = new PurchaseOrder;
        $newOrder->po_number = $numbers->generate();
        $newOrder->supplier_id = $purchaseOrder->supplier_id;
        $newOrder->warehouse_id = $purchaseOrder->warehouse_id;
        $newOrder->procurement_team_id = $purchaseOrder->procurement_team_id;
        $newOrder->currency_id = $purchaseOrder->currency_id;
        $newOrder->order_date = now()->toDateString();
        $newOrder->expected_delivery_date = $purchaseOrder->expected_delivery_date;
        $newOrder->payment_terms = $purchaseOrder->payment_terms;
        $newOrder->delivery_address = $purchaseOrder->delivery_address;
        $newOrder->reference_number = $purchaseOrder->reference_number;
        $newOrder->internal_notes = $purchaseOrder->internal_notes;
        $newOrder->supplier_notes = $purchaseOrder->supplier_notes;
        $newOrder->shipping_charges = $purchaseOrder->shipping_charges;
        $newOrder->other_charges = $purchaseOrder->other_charges;
        $newOrder->status = PurchaseOrderStatus::Draft;
        $newOrder->created_by = $request->user()->id;
        $newOrder->updated_by = $request->user()->id;

        $lines = $purchaseOrder->items->map(fn ($line) => [
            'item_id' => $line->item_id,
            'unit_id' => $line->unit_id,
            'description' => $line->description,
            'quantity' => (float) $line->quantity,
            'unit_price' => (float) $line->unit_price,
            'discount_percent' => (float) $line->discount_percent,
            'tax_percent' => (float) $line->tax_percent,
        ])->all();

        $service->save($newOrder, [], $lines);
        $logger->log('purchase_orders', 'duplicate', "Duplicated {$purchaseOrder->po_number} into {$newOrder->po_number}.", $newOrder);

        return redirect()->route('procurement.purchase-orders.edit', $newOrder)->with('success', "Duplicated as draft {$newOrder->po_number}.");
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('purchase_orders.submit'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $purchaseOrder->warehouse_id);
        abort_unless($purchaseOrder->isDraft(), 403, 'Only draft purchase orders can be submitted.');
        abort_unless($purchaseOrder->items()->exists(), 422, 'Cannot submit a purchase order without items.');

        DB::transaction(function () use ($purchaseOrder, $request): void {
            $purchaseOrder->update([
                'status' => PurchaseOrderStatus::Submitted,
                'submitted_by' => $request->user()->id,
                'submitted_at' => now(),
            ]);
        });

        $logger->log('purchase_orders', 'submit', "Submitted {$purchaseOrder->po_number} for review.", $purchaseOrder);

        return redirect()->route('procurement.purchase-orders.show', $purchaseOrder)->with('success', "{$purchaseOrder->po_number} submitted for review.");
    }

    public function destroy(Request $request, PurchaseOrder $purchaseOrder, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('purchase_orders.delete'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $purchaseOrder->warehouse_id);
        abort_unless($purchaseOrder->isDraft(), 403, 'Only draft purchase orders can be deleted.');

        $poNumber = $purchaseOrder->po_number;
        $purchaseOrder->delete();
        $logger->log('purchase_orders', 'delete', "Deleted draft {$poNumber}.");

        return redirect()->route('procurement.purchase-orders.drafts')->with('success', "Draft {$poNumber} deleted successfully.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateOrder(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'procurement_team_id' => ['nullable', 'exists:procurement_teams,id'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'order_date' => ['required', 'date'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'payment_terms' => ['nullable', 'string', 'max:120'],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'supplier_notes' => ['nullable', 'string', 'max:2000'],
            'shipping_charges' => ['nullable', 'numeric', 'min:0'],
            'other_charges' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function validateLines(Request $request): array
    {
        $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $lines = [];

        foreach ((array) $request->input('items', []) as $line) {
            if (blank($line['item_id'] ?? null) || (float) ($line['quantity'] ?? 0) <= 0) {
                continue;
            }

            $lines[] = [
                'item_id' => (int) $line['item_id'],
                'unit_id' => (int) $line['unit_id'],
                'description' => $line['description'] ?? null,
                'quantity' => (float) $line['quantity'],
                'unit_price' => (float) ($line['unit_price'] ?? 0),
                'discount_percent' => (float) ($line['discount_percent'] ?? 0),
                'tax_percent' => (float) ($line['tax_percent'] ?? 0),
            ];
        }

        if ($lines === []) {
            abort(422, 'At least one valid item line is required.');
        }

        return $lines;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?PurchaseOrder $order = null): array
    {
        return [
            'suppliers' => Supplier::query()->active()->orderBy('name')->pluck('name', 'id'),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'teams' => ProcurementTeam::query()->active()->orderBy('name')->pluck('name', 'id'),
            'currencies' => Currency::query()->active()->orderBy('code')->pluck('code', 'id'),
            'items' => Item::query()->active()->with('unit')->orderBy('name')->limit(1000)->get(['id', 'name', 'sku', 'unit_id']),
            'units' => Unit::query()->active()->orderBy('name')->pluck('abbreviation', 'id'),
        ];
    }
}
