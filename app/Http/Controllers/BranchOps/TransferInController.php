<?php

namespace App\Http\Controllers\BranchOps;

use App\Enums\TransferInStatus;
use App\Enums\TransferStatus;
use App\Enums\WarehouseType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\TransferIn;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseTransfer;
use App\Services\StockDisputeService;
use App\Services\TransferInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Transfer In — branch receiving workflow.
 *
 * HTML pages for listing, creation, receiving, verification and
 * details; JSON endpoints for barcode/item/bin/transfer lookups and
 * for API-style clients. Every action enforces a transfer_in.*
 * permission plus warehouse/branch access scoping.
 */
class TransferInController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(
        private readonly TransferInService $transferIns,
        private readonly StockDisputeService $disputes,
    ) {}

    // ------------------------------------------------------------------
    // Pages
    // ------------------------------------------------------------------

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('transfer_in.view'), 403);

        $accessibleIds = $this->accessibleWarehouseIds();

        $tis = TransferIn::query()
            ->with(['warehouse:id,code,name', 'sourceWarehouse:id,code,name', 'transfer:id,transfer_number', 'creator:id,name', 'verifier:id,name'])
            ->withCount('items')
            ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
            ->when($request->input('search'), fn ($q, $s) => $q->where('ti_number', 'like', "%{$s}%"))
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->integer('source_warehouse_id'), fn ($q, $id) => $q->where('source_warehouse_id', $id))
            ->when($request->input('warehouse_transfer_id'), fn ($q, $id) => $q->where('warehouse_transfer_id', $id))
            ->when($request->input('transfer_ref'), fn ($q, $ref) => $q->whereHas('transfer', fn ($t) => $t->where('transfer_number', 'like', "%{$ref}%")))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('type') === 'manual', fn ($q) => $q->whereNull('warehouse_transfer_id'))
            ->when($request->input('type') === 'linked', fn ($q) => $q->whereNotNull('warehouse_transfer_id'))
            ->when($request->input('date_from'), fn ($q, $d) => $q->whereDate('ti_date', '>=', $d))
            ->when($request->input('date_to'), fn ($q, $d) => $q->whereDate('ti_date', '<=', $d))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json($tis);
        }

        return view('branch-ops.transfer-ins.index', [
            'tis' => $tis,
            'statuses' => TransferInStatus::options(),
            'branches' => $this->branchOptions(),
            'sources' => $this->scopeWarehouseOptionsQuery(
                Warehouse::query()->orderBy('name')
            )->pluck('name', 'id'),
            'filters' => $request->only(['search', 'warehouse_id', 'source_warehouse_id', 'warehouse_transfer_id', 'transfer_ref', 'status', 'type', 'date_from', 'date_to']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('transfer_in.create'), 403);

        return view('branch-ops.transfer-ins.create', [
            'branches' => $this->branchOptions(),
            'sources' => $this->scopeWarehouseOptionsQuery(
                Warehouse::query()->where('is_active', true)->orderBy('name')
            )->get(['id', 'code', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'abbreviation']),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('transfer_in.create'), 403);

        if ($request->filled('warehouse_transfer_id')) {
            $transfer = WarehouseTransfer::query()->findOrFail($request->integer('warehouse_transfer_id'));
            $this->abortUnlessWarehouseAccess($request, (int) $transfer->destination_warehouse_id);

            $validated = $request->validate([
                'warehouse_transfer_id' => ['required', 'integer', 'exists:warehouse_transfers,id'],
                'warehouse_transfer_item_ids' => ['nullable', 'array'],
                'warehouse_transfer_item_ids.*' => ['integer'],
                'ti_date' => ['nullable', 'date'],
                'notes' => ['nullable', 'string', 'max:2000'],
                'invoice_number' => ['nullable', 'string', 'max:80'],
            ]);

            $ti = $this->transferIns->createForTransfer(
                $transfer,
                $request->user(),
                $validated,
                $validated['warehouse_transfer_item_ids'] ?? null,
            );
        } else {
            $validated = $request->validate($this->manualLineRules() + [
                'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
                'source_warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
                'ti_date' => ['nullable', 'date'],
                'notes' => ['required', 'string', 'max:2000'],
                'invoice_number' => ['nullable', 'string', 'max:80'],
            ]);

            $this->abortUnlessWarehouseAccess($request, (int) $validated['warehouse_id']);
            $this->abortUnlessWarehouseAccess($request, isset($validated['source_warehouse_id']) ? (int) $validated['source_warehouse_id'] : null);

            $ti = $this->transferIns->createManual($request->user(), $validated);
        }

        if ($request->expectsJson()) {
            return response()->json($ti->load('items'), 201);
        }

        return redirect()
            ->route('transfer-in.edit', $ti)
            ->with('success', "TI {$ti->ti_number} created as draft — complete receiving and submit.");
    }

    public function show(Request $request, TransferIn $transferIn): View|JsonResponse
    {
        abort_unless($request->user()->can('transfer_in.view'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);

        $transferIn->load([
            'warehouse:id,code,name', 'sourceWarehouse:id,code,name',
            'transfer:id,transfer_number,status,source_warehouse_id,destination_warehouse_id',
            'creator:id,name', 'submitter:id,name', 'verifier:id,name', 'canceller:id,name',
            'items.item:id,sku,name', 'items.receivedItem:id,sku,name',
            'items.unit:id,name,abbreviation', 'items.bin:id,code',
            'items.warehouseTransferItem:id',
        ]);

        if ($request->expectsJson()) {
            return response()->json($transferIn);
        }

        // Discrepancy candidates that can be disputed (verified TIs only).
        $disputeCandidates = $transferIn->status === TransferInStatus::Verified
            ? $transferIn->items->mapWithKeys(fn ($item) => [$item->id => [
                'candidates' => $this->disputes->discrepancyCandidates($item),
                'existing' => $this->disputes->existingDisputeTypes($item),
            ]])->filter(fn ($v) => $v['candidates'] !== [])->all()
            : [];

        return view('branch-ops.transfer-ins.show', [
            'ti' => $transferIn,
            'activity' => $transferIn->activityLogs()->limit(50)->get(),
            'disputeCandidates' => $disputeCandidates,
            'canDispute' => $request->user()->can('stock_disputes.create'),
            'canUploadAttachment' => $request->user()->can('attachments.upload'),
        ]);
    }

    /**
     * Draft receiving screen — capture quantities, batch, bin.
     */
    public function edit(Request $request, TransferIn $transferIn): View
    {
        abort_unless($request->user()->can('transfer_in.receive'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);
        abort_unless($transferIn->isEditable(), 403);

        $transferIn->load([
            'warehouse:id,code,name', 'sourceWarehouse:id,code,name',
            'transfer:id,transfer_number,status',
            'items.item:id,sku,name,unit_id', 'items.item.unit:id,abbreviation',
            'items.receivedItem:id,sku,name', 'items.unit:id,name,abbreviation',
            'items.bin', 'items.warehouseTransferItem.batch',
        ]);

        return view('branch-ops.transfer-ins.edit', [
            'ti' => $transferIn,
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'abbreviation']),
        ]);
    }

    public function update(Request $request, TransferIn $transferIn): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('transfer_in.receive'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);

        $validated = $request->validate($this->lineRules() + [
            'ti_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'invoice_number' => ['nullable', 'string', 'max:80'],
            'lines' => ['sometimes', 'array', 'min:1'],
        ]);

        $ti = $this->transferIns->updateDraft($transferIn, $validated);

        if ($request->expectsJson()) {
            return response()->json($ti->load('items'));
        }

        return redirect()->route('transfer-in.edit', $ti)->with('success', 'Receiving details saved.');
    }

    public function submit(Request $request, TransferIn $transferIn): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('transfer_in.receive'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);

        $ti = $this->transferIns->submit($transferIn, $request->user());

        if ($request->expectsJson()) {
            return response()->json($ti->load('items'));
        }

        return redirect()->route('transfer-in.verify-form', $ti)->with('success', "TI {$ti->ti_number} submitted for verification.");
    }

    /**
     * Verification review screen (GET).
     */
    public function verifyForm(Request $request, TransferIn $transferIn): View
    {
        abort_unless($request->user()->can('transfer_in.verify'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);
        abort_unless($transferIn->status === TransferInStatus::Submitted, 403);

        $transferIn->load([
            'warehouse:id,code,name', 'sourceWarehouse:id,code,name',
            'transfer:id,transfer_number,status',
            'items.item:id,sku,name', 'items.receivedItem:id,sku,name',
            'items.unit:id,name,abbreviation', 'items.bin:id,code',
            'items.warehouseTransferItem.batch',
        ]);

        return view('branch-ops.transfer-ins.verify', [
            'ti' => $transferIn,
            'canOverride' => $request->user()->can('transfer_in.verify_override'),
            'canOverReceive' => $request->user()->can('transfer_in.over_receive'),
            'canReceiveExpired' => $request->user()->can('transfer_in.receive_expired'),
        ]);
    }

    public function verify(Request $request, TransferIn $transferIn): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('transfer_in.verify'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);

        $validated = $request->validate([
            'over_receive_reasons' => ['nullable', 'array'],
            'over_receive_reasons.*' => ['nullable', 'string', 'max:500'],
            'expiry_exception_reasons' => ['nullable', 'array'],
            'expiry_exception_reasons.*' => ['nullable', 'string', 'max:500'],
        ]);

        // Merge expiry exception reasons into the data array for the service.
        if (! empty($validated['expiry_exception_reasons'])) {
            $validated['expiry_exception_reasons'] = $validated['expiry_exception_reasons'];
        }

        $ti = $this->transferIns->verify(
            $transferIn,
            $user,
            $validated,
            $user->can('transfer_in.verify_override'),
            $user->can('transfer_in.over_receive'),
            $user->can('transfer_in.receive_expired'),
        );

        if ($request->expectsJson()) {
            return response()->json($ti->load('items'));
        }

        return redirect()->route('transfer-in.show', $ti)->with('success', "TI {$ti->ti_number} verified — stock posted to {$ti->warehouse->name}.");
    }

    public function cancel(Request $request, TransferIn $transferIn): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('transfer_in.cancel'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);

        $ti = $this->transferIns->cancel($transferIn, $request->user());

        if ($request->expectsJson()) {
            return response()->json($ti);
        }

        return redirect()->route('transfer-in.index')->with('success', "TI {$ti->ti_number} cancelled.");
    }

    public function destroy(Request $request, TransferIn $transferIn): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('transfer_in.create'), 403);
        $this->abortUnlessTransferInAccess($request, $transferIn);
        abort_unless($transferIn->status === TransferInStatus::Draft, 403);

        DB::transaction(function () use ($transferIn): void {
            $transferIn->items()->delete();
            $transferIn->delete();
        });

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Draft TI deleted.']);
        }

        return redirect()->route('transfer-in.index')->with('success', 'Draft TI deleted.');
    }

    // ------------------------------------------------------------------
    // Lookup APIs (barcode scanning, pickers)
    // ------------------------------------------------------------------

    /**
     * Active branch warehouses the user may receive into.
     */
    private function branchOptions()
    {
        return $this->scopeWarehouseOptionsQuery(
            Warehouse::query()->where('type', WarehouseType::Branch)->where('is_active', true)->orderBy('name')
        )->get(['id', 'code', 'name']);
    }

    /**
     * Transfers eligible for a new TI at the given branch: in transit or
     * partially received, branch-destined, with remaining quantities.
     */
    public function eligibleTransfers(Request $request, Warehouse $branch): JsonResponse
    {
        abort_unless($request->user()->canAny(['transfer_in.create', 'transfer_in.receive']), 403);
        abort_unless($branch->type === WarehouseType::Branch, 404);
        $this->abortUnlessWarehouseAccess($request, (int) $branch->id);

        $transfers = WarehouseTransfer::query()
            ->with(['sourceWarehouse:id,code,name', 'items.item:id,sku,name', 'items.batch:id,batch_number'])
            ->where('destination_warehouse_id', $branch->id)
            ->whereIn('status', [TransferStatus::InTransit, TransferStatus::PartiallyReceived])
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(function (WarehouseTransfer $t) {
                $remainingItems = $t->items->filter(
                    fn ($i) => $i->inTransitQuantity() > 0.0001
                )->values();

                return [
                    'id' => $t->id,
                    'transfer_number' => $t->transfer_number,
                    'status' => $t->status->value,
                    'status_label' => $t->status->label(),
                    'source' => $t->sourceWarehouse?->name,
                    'ti_date' => $t->transfer_date?->toDateString(),
                    'remaining_items' => $remainingItems->count(),
                ];
            })
            ->filter(fn ($t) => $t['remaining_items'] > 0)
            ->values();

        return response()->json($transfers);
    }

    /**
     * Receivable lines of a transfer for TI creation — remaining
     * quantities computed server-side via inTransitQuantity().
     */
    public function transferLines(Request $request, WarehouseTransfer $transfer): JsonResponse
    {
        abort_unless($request->user()->canAny(['transfer_in.create', 'transfer_in.receive']), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $transfer->destination_warehouse_id);

        $transfer->loadMissing(['items.item.unit', 'items.batch', 'sourceWarehouse:id,code,name', 'destinationWarehouse:id,code,name']);

        $lines = $transfer->items
            ->filter(fn ($i) => $i->inTransitQuantity() > 0.0001)
            ->map(fn ($i) => [
                'warehouse_transfer_item_id' => $i->id,
                'item_id' => $i->item_id,
                'sku' => $i->item->sku,
                'name' => $i->item->name,
                'unit_id' => $i->unit_id,
                'unit' => $i->unit?->abbreviation ?? $i->item->unit?->abbreviation,
                'batch_number' => $i->batch?->batch_number,
                'expires_at' => $i->batch?->expires_at?->toDateString(),
                'manufactured_at' => $i->batch?->manufactured_at?->toDateString(),
                'remaining' => $i->inTransitQuantity(),
            ])
            ->values();

        return response()->json([
            'id' => $transfer->id,
            'transfer_number' => $transfer->transfer_number,
            'status' => $transfer->status->value,
            'source' => $transfer->sourceWarehouse?->name,
            'destination' => $transfer->destinationWarehouse?->name,
            'lines' => $lines,
        ]);
    }

    /**
     * Active item search for manual TI lines.
     */
    public function itemSearch(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['transfer_in.create', 'transfer_in.receive']), 403);

        $q = trim((string) $request->input('q', ''));

        $items = Item::query()
            ->active()
            ->with('unit:id,abbreviation')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('sku', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('barcode', 'like', "%{$q}%")))
            ->orderBy('sku')
            ->limit(25)
            ->get(['id', 'sku', 'name', 'barcode', 'unit_id'])
            ->map(fn ($i) => [
                'id' => $i->id,
                'sku' => $i->sku,
                'name' => $i->name,
                'barcode' => $i->barcode,
                'unit_id' => $i->unit_id,
                'unit' => $i->unit?->abbreviation,
            ]);

        return response()->json($items);
    }

    /**
     * Active bins of a branch for the bin picker.
     */
    public function branchBins(Request $request, Warehouse $branch): JsonResponse
    {
        abort_unless($request->user()->canAny(['transfer_in.create', 'transfer_in.receive']), 403);
        abort_unless($branch->type === WarehouseType::Branch, 404);
        $this->abortUnlessWarehouseAccess($request, (int) $branch->id);

        $bins = WarehouseBin::query()
            ->with('rack.zone')
            ->where('warehouse_id', $branch->id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn ($b) => ['id' => $b->id, 'label' => $b->fullCode()]);

        return response()->json($bins);
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Validation rules shared by store (manual) and update.
     *
     * @return array<string, mixed>
     */
    private function lineRules(): array
    {
        return [
            'lines' => ['sometimes', 'array'],
            'lines.*.warehouse_transfer_item_id' => ['nullable', 'integer'],
            'lines.*.item_id' => ['nullable', 'integer', 'exists:items,id'],
            'lines.*.received_item_id' => ['nullable', 'integer', 'exists:items,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.bin_id' => ['nullable', 'integer', 'exists:warehouse_bins,id'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:80'],
            'lines.*.manufactured_at' => ['nullable', 'date'],
            'lines.*.expires_at' => ['nullable', 'date'],
            'lines.*.expected_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.physical_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.accepted_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.damaged_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.rejected_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.missing_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discrepancy_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function manualLineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.received_item_id' => ['nullable', 'integer', 'exists:items,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.bin_id' => ['nullable', 'integer', 'exists:warehouse_bins,id'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:80'],
            'lines.*.manufactured_at' => ['nullable', 'date'],
            'lines.*.expires_at' => ['nullable', 'date'],
            'lines.*.expected_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.physical_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.accepted_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.damaged_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.rejected_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.missing_quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discrepancy_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * TI records are scoped to their destination branch warehouse.
     */
    private function abortUnlessTransferInAccess(Request $request, TransferIn $ti): void
    {
        $this->abortUnlessWarehouseAccess($request, (int) $ti->warehouse_id);
    }
}
