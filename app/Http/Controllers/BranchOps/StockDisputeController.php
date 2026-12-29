<?php

namespace App\Http\Controllers\BranchOps;

use App\Enums\DisputePriority;
use App\Enums\DisputeResolution;
use App\Enums\DisputeStatus;
use App\Enums\DisputeType;
use App\Enums\TransferInStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\StockDispute;
use App\Models\TransferInItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockDisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stock dispute management — investigation records anchored to
 * verified Transfer In lines. No stock mutation happens here.
 */
class StockDisputeController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly StockDisputeService $disputes) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.view'), 403);

        $accessibleIds = $this->accessibleWarehouseIds();

        $disputes = StockDispute::query()
            ->with([
                'item:id,sku,name', 'warehouse:id,code,name',
                'transferIn:id,ti_number', 'claimant:id,name', 'assignee:id,name',
            ])
            ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
            ->when($request->input('search'), fn ($q, $s) => $q->where('dispute_number', 'like', "%{$s}%"))
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->input('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('priority'), fn ($q, $p) => $q->where('priority', $p))
            ->when($request->integer('assigned_to'), fn ($q, $id) => $q->where('assigned_to', $id))
            ->when($request->input('transfer_in_id'), fn ($q, $id) => $q->where('transfer_in_id', $id))
            ->when($request->input('transfer_ref'), fn ($q, $ref) => $q->whereHas('transferIn', fn ($t) => $t->where('ti_number', 'like', "%{$ref}%")))
            ->when($request->input('date_from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->input('date_to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json($disputes);
        }

        return view('branch-ops.disputes.index', [
            'disputes' => $disputes,
            'branches' => $this->scopeWarehouseOptionsQuery(
                Warehouse::query()->where('type', 'branch')->where('is_active', true)->orderBy('name')
            )->get(['id', 'name']),
            'types' => DisputeType::options(),
            'statuses' => DisputeStatus::options(),
            'priorities' => DisputePriority::options(),
            'assignees' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['search', 'warehouse_id', 'type', 'status', 'priority', 'assigned_to', 'transfer_in_id', 'transfer_ref', 'date_from', 'date_to']),
        ]);
    }

    /**
     * Create form — normally reached prefilled from a verified TI line.
     */
    public function create(Request $request): View
    {
        abort_unless($request->user()->can('stock_disputes.create'), 403);

        $line = null;
        $type = null;

        if ($request->integer('transfer_in_item_id')) {
            $line = TransferInItem::query()
                ->with(['transferIn.warehouse', 'item', 'receivedItem'])
                ->findOrFail($request->integer('transfer_in_item_id'));
            $this->abortUnlessWarehouseAccess($request, (int) $line->transferIn->warehouse_id);
            abort_unless($line->transferIn->status === TransferInStatus::Verified, 403);
            $type = DisputeType::tryFrom((string) $request->input('type'))?->value;
        }

        return view('branch-ops.disputes.create', [
            'line' => $line,
            'prefillType' => $type,
            'types' => DisputeType::options(),
            'priorities' => DisputePriority::options(),
            'candidates' => $line ? $this->disputes->discrepancyCandidates($line) : [],
            'existingTypes' => $line ? $this->disputes->existingDisputeTypes($line) : [],
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('stock_disputes.create'), 403);

        $validated = $request->validate([
            'transfer_in_item_id' => ['required', 'integer', 'exists:transfer_in_items,id'],
            'type' => ['required', 'string', 'in:'.implode(',', array_keys(DisputeType::options()))],
            'description' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', 'string', 'in:'.implode(',', array_keys(DisputePriority::options()))],
            'claimed_quantity' => ['nullable', 'numeric', 'min:0'],
        ]);

        $line = TransferInItem::query()->with('transferIn')->findOrFail($validated['transfer_in_item_id']);
        $this->abortUnlessWarehouseAccess($request, (int) $line->transferIn->warehouse_id);

        $dispute = $this->disputes->openFromTransferInItem($line, $validated, $request->user());

        if ($request->expectsJson()) {
            return response()->json($dispute, 201);
        }

        return redirect()->route('stock-disputes.show', $dispute)
            ->with('success', "Dispute {$dispute->dispute_number} opened.");
    }

    public function show(Request $request, StockDispute $stockDispute): View|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.view'), 403);
        $this->abortUnlessDisputeAccess($request, $stockDispute);

        $stockDispute->load([
            'item:id,sku,name', 'warehouse:id,code,name',
            'transferIn:id,ti_number,ti_date,status',
            'warehouseTransfer:id,transfer_number,status',
            'transferInItem:id,item_id,expected_quantity,physical_quantity,accepted_quantity,damaged_quantity,rejected_quantity,missing_quantity,batch_number,expires_at,received_item_id',
            'claimant:id,name', 'assignee:id,name', 'resolver:id,name',
            'notes.user:id,name', 'attachments.uploader:id,name',
        ]);

        if ($request->expectsJson()) {
            return response()->json($stockDispute);
        }

        return view('branch-ops.disputes.show', [
            'dispute' => $stockDispute,
            'statuses' => DisputeStatus::options(),
            'priorities' => DisputePriority::options(),
            'resolutions' => DisputeResolution::options(),
            'assignees' => User::query()->orderBy('name')->get(['id', 'name']),
            'canAssign' => $request->user()->can('stock_disputes.assign'),
            'canEdit' => $request->user()->can('stock_disputes.edit'),
            'canResolve' => $request->user()->can('stock_disputes.resolve'),
            'canClose' => $request->user()->can('stock_disputes.close'),
            'canUpload' => $request->user()->can('attachments.upload'),
        ]);
    }

    public function assign(Request $request, StockDispute $stockDispute): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.assign'), 403);
        $this->abortUnlessDisputeAccess($request, $stockDispute);

        $validated = $request->validate(['assigned_to' => ['nullable', 'integer', 'exists:users,id']]);

        $this->disputes->assign($stockDispute, $validated['assigned_to'] !== null ? (int) $validated['assigned_to'] : null, $request->user());

        return $this->back($request, 'Dispute assignment updated.');
    }

    public function updatePriority(Request $request, StockDispute $stockDispute): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.edit'), 403);
        $this->abortUnlessDisputeAccess($request, $stockDispute);

        $validated = $request->validate(['priority' => ['required', 'string', 'in:'.implode(',', array_keys(DisputePriority::options()))]]);

        $this->disputes->setPriority($stockDispute, DisputePriority::from($validated['priority']), $request->user());

        return $this->back($request, 'Priority updated.');
    }

    public function updateStatus(Request $request, StockDispute $stockDispute): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.edit'), 403);
        $this->abortUnlessDisputeAccess($request, $stockDispute);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:investigating,awaiting_response,open'],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->disputes->transition($stockDispute, DisputeStatus::from($validated['status']), $request->user(), $validated['note'] ?? null);

        return $this->back($request, 'Dispute status updated.');
    }

    public function storeNote(Request $request, StockDispute $stockDispute): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.edit'), 403);
        $this->abortUnlessDisputeAccess($request, $stockDispute);

        $validated = $request->validate(['note' => ['required', 'string', 'max:5000']]);

        $this->disputes->addNote($stockDispute, $validated['note'], $request->user());

        return $this->back($request, 'Note added.');
    }

    public function resolve(Request $request, StockDispute $stockDispute): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.resolve'), 403);
        $this->abortUnlessDisputeAccess($request, $stockDispute);

        $validated = $request->validate([
            'resolution_type' => ['required', 'string', 'in:'.implode(',', array_keys(DisputeResolution::options()))],
            'resolution_notes' => ['required', 'string', 'max:5000'],
        ]);

        $this->disputes->resolve($stockDispute, $request->user(), $validated);

        return $this->back($request, "Dispute {$stockDispute->dispute_number} resolved.");
    }

    public function close(Request $request, StockDispute $stockDispute): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('stock_disputes.close'), 403);
        $this->abortUnlessDisputeAccess($request, $stockDispute);

        $this->disputes->close($stockDispute, $request->user());

        return $this->back($request, "Dispute {$stockDispute->dispute_number} closed.");
    }

    private function abortUnlessDisputeAccess(Request $request, StockDispute $dispute): void
    {
        $this->abortUnlessWarehouseAccess($request, (int) $dispute->warehouse_id);
    }

    private function back(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('stock-disputes.show', $request->route('stockDispute'))->with('success', $message);
    }
}
