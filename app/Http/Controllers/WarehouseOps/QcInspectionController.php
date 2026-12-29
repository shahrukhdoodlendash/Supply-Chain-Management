<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\GrnStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\QcChecklistTemplate;
use App\Models\QcInspection;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\QcService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QcInspectionController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly QcService $qc) {}

    /**
     * QC queue: GRN items with quantities still pending inspection.
     */
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('qc.view'), 403);

        $accessibleIds = $this->accessibleWarehouseIds();
        $this->abortUnlessWarehouseAccess($request, $request->integer('warehouse_id') ?: null);

        $rows = GoodsReceiptItem::query()
            ->with(['item.unit', 'goodsReceipt.supplier', 'goodsReceipt.warehouse', 'batch'])
            ->whereHas('goodsReceipt', fn ($q) => $q->where('status', '!=', GrnStatus::Cancelled->value))
            ->when($accessibleIds !== null, fn ($q) => $q->whereHas('goodsReceipt', fn ($g) => $g->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds)))
            ->when($request->input('warehouse_id'), fn ($q, $id) => $q->whereHas('goodsReceipt', fn ($g) => $g->where('warehouse_id', $id)))
            ->when($request->input('supplier_id'), fn ($q, $id) => $q->whereHas('goodsReceipt', fn ($g) => $g->where('supplier_id', $id)))
            ->when($request->input('item_id'), fn ($q, $id) => $q->where('item_id', $id))
            ->orderByDesc('id')
            ->get()
            ->map(function (GoodsReceiptItem $item) {
                $pending = $this->qc->pendingQuantity($item);
                $inspections = $item->inspections()->with('inspector')->get();

                return [
                    'receipt_item' => $item,
                    'grn' => $item->goodsReceipt,
                    'pending' => $pending,
                    'inspections' => $inspections,
                    'latest_result' => $inspections->first()?->result,
                ];
            })
            ->when($request->input('show') !== 'all', fn ($c) => $c->where('pending', '>', 0.0001))
            ->values();

        return view('warehouse.qc.index', [
            'rows' => $rows,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'suppliers' => Supplier::query()->active()->orderBy('name')->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'filters' => $request->only(['warehouse_id', 'supplier_id', 'item_id', 'show']),
        ]);
    }

    public function create(Request $request, GoodsReceiptItem $receiptItem): View
    {
        abort_unless($request->user()->can('qc.inspect'), 403);

        $receiptItem->loadMissing('goodsReceipt');
        $this->abortUnlessWarehouseAccess($request, (int) $receiptItem->goodsReceipt->warehouse_id);

        $receiptItem->load(['item.unit', 'goodsReceipt.supplier', 'goodsReceipt.warehouse', 'batch']);

        $template = QcChecklistTemplate::resolveFor($receiptItem->item);
        $batch = $receiptItem->resolveBatch();

        return view('warehouse.qc.form', [
            'receiptItem' => $receiptItem,
            'pending' => $this->qc->pendingQuantity($receiptItem),
            'template' => $template?->load('checklistItems'),
            'inspectors' => User::query()->active()->orderBy('name')->pluck('name', 'id'),
            'batch' => $batch,
            'batchExpired' => $batch?->expiryDatePassed() ?? false,
        ]);
    }

    public function store(Request $request, GoodsReceiptItem $receiptItem): RedirectResponse
    {
        abort_unless($request->user()->can('qc.inspect'), 403);

        $receiptItem->loadMissing('goodsReceipt');
        $this->abortUnlessWarehouseAccess($request, (int) $receiptItem->goodsReceipt->warehouse_id);

        $validated = $request->validate([
            'inspection_date' => ['required', 'date'],
            'inspected_quantity' => ['required', 'numeric', 'gt:0'],
            'accepted_quantity' => ['nullable', 'numeric', 'min:0'],
            'rejected_quantity' => ['nullable', 'numeric', 'min:0'],
            'quarantined_quantity' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'responses' => ['nullable', 'array'],
            'responses.*' => ['nullable'],
        ]);

        $inspection = $this->qc->inspect($receiptItem, $validated, $validated['responses'] ?? [], $request->user());

        return redirect()->route('warehouse.qc.show', $inspection)
            ->with('success', "Inspection {$inspection->inspection_number} recorded ({$inspection->result->label()}).");
    }

    public function show(Request $request, QcInspection $inspection): View
    {
        abort_unless($request->user()->can('qc.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $inspection->warehouse_id);

        $inspection->load([
            'item.unit', 'warehouse', 'receiptItem.goodsReceipt.supplier',
            'inspector', 'template.checklistItems',
        ]);

        return view('warehouse.qc.show', compact('inspection'));
    }

    public function history(Request $request, GoodsReceiptItem $receiptItem): View
    {
        abort_unless($request->user()->can('qc.view'), 403);

        $receiptItem->loadMissing('goodsReceipt');
        $this->abortUnlessWarehouseAccess($request, (int) $receiptItem->goodsReceipt->warehouse_id);

        $receiptItem->load(['item.unit', 'goodsReceipt', 'inspections.inspector']);

        return view('warehouse.qc.history', [
            'receiptItem' => $receiptItem,
            'pending' => $this->qc->pendingQuantity($receiptItem),
            'putawayEligible' => $this->qc->putawayEligibleQuantity($receiptItem),
            'quarantined' => $this->qc->quarantinedQuantity($receiptItem),
        ]);
    }
}
