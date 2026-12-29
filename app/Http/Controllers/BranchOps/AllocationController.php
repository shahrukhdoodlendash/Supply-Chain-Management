<?php

namespace App\Http\Controllers\BranchOps;

use App\Enums\AllocationStatus;
use App\Enums\DemandStatus;
use App\Enums\WarehouseType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\BranchDemandItem;
use App\Models\Warehouse;
use App\Services\AllocationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Stock allocations against submitted branch demands (Stage 5b-i).
 *
 * Draft allocations capture which source warehouse and which exact
 * stock-balance rows (bin/batch) will fulfil each demand line. They
 * perform no stock mutations — approval and reservations arrive in
 * Stage 5b-ii.
 */
class AllocationController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly AllocationService $allocations) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('allocations.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $accessibleIds = $this->accessibleWarehouseIds();

        $allocations = BranchDemandAllocation::query()
            ->with([
                'demand.warehouse:id,code,name',
                'demandItem.item:id,sku,name',
                'demandItem.unit:id,abbreviation',
                'item:id,sku,name',
                'sourceWarehouse:id,code,name,type',
                'unit:id,abbreviation',
                'submitter:id,name',
            ])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('allocation_number', 'like', "%{$search}%")
                ->orWhereHas('demand', fn ($d) => $d->where('demand_number', 'like', "%{$search}%"))))
            ->when($status !== null && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($request->integer('source_warehouse_id'), fn ($q, $id) => $q->where('source_warehouse_id', $id))
            ->when($request->integer('branch_warehouse_id'), fn ($q, $id) => $q->whereHas('demand', fn ($d) => $d->where('warehouse_id', $id)))
            ->when($accessibleIds !== null, function ($q) use ($accessibleIds): void {
                $ids = $accessibleIds === [] ? [0] : $accessibleIds;
                $q->where(fn ($w) => $w
                    ->whereHas('demand', fn ($d) => $d->whereIn('warehouse_id', $ids))
                    ->orWhereIn('source_warehouse_id', $ids));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json($allocations);
        }

        return view('branch-ops.allocations.index', [
            'allocations' => $allocations,
            'statuses' => AllocationStatus::options(),
            'sourceWarehouses' => $this->allocations->sourceWarehouseOptions($accessibleIds),
            'branches' => $this->branchOptions($accessibleIds),
            'filters' => $request->only(['search', 'status', 'source_warehouse_id', 'branch_warehouse_id']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('allocations.create'), 403);

        $demand = null;

        if ($request->integer('demand_id')) {
            $demand = BranchDemand::query()->with(['items.item', 'items.unit'])->findOrFail($request->integer('demand_id'));
            $this->abortUnlessDemandAccess($request, $demand);
        }

        return view('branch-ops.allocations.form', [
            'demand' => $demand,
            'demands' => $this->allocatableDemandOptions(),
            'sourceWarehouses' => $this->allocations->sourceWarehouseOptions($this->accessibleWarehouseIds()),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('allocations.create'), 403);

        $validated = $request->validate([
            'branch_demand_id' => ['required', 'integer', Rule::exists('branch_demands', 'id')->whereNull('deleted_at')],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.branch_demand_item_id' => ['required', 'integer'],
            'allocations.*.source_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')],
            'allocations.*.allocated_quantity' => ['required', 'numeric', 'gt:0'],
            'allocations.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $demand = BranchDemand::query()->with('items')->findOrFail((int) $validated['branch_demand_id']);
        $this->abortUnlessDemandAccess($request, $demand);

        foreach ($validated['allocations'] as $entry) {
            $this->abortUnlessWarehouseAccess($request, (int) $entry['source_warehouse_id']);
        }

        $created = $this->allocations->createDrafts($request->user(), $demand, $validated['allocations']);

        if ($request->expectsJson()) {
            return response()->json($created, 201);
        }

        return redirect()->route('branch-demands.show', $demand)
            ->with('success', "Created {$created->count()} draft allocation(s) for {$demand->demand_number}.");
    }

    /**
     * Demand lines for the allocation form, with remaining
     * (unallocated) quantities.
     */
    public function demandLines(Request $request, BranchDemand $branchDemand): JsonResponse
    {
        abort_unless($request->user()->can('allocations.view'), 403);
        $this->abortUnlessDemandAccess($request, $branchDemand);

        $branchDemand->load(['items.item:id,sku,name,unit_id', 'items.unit:id,name,abbreviation']);

        return response()->json([
            'id' => $branchDemand->id,
            'demand_number' => $branchDemand->demand_number,
            'status' => $branchDemand->status->value,
            'lines' => $branchDemand->items->map(fn (BranchDemandItem $line) => [
                'id' => $line->id,
                'item_id' => $line->item_id,
                'item' => $line->item ? "{$line->item->sku} — {$line->item->name}" : (string) $line->item_id,
                'unit_id' => $line->unit_id,
                'unit' => $line->unit?->abbreviation,
                'requested_quantity' => (float) $line->requested_quantity,
                'remaining_quantity' => $this->allocations->remainingForItem($line),
            ])->values(),
        ]);
    }

    /**
     * Eligible stock breakdown for one item at one source warehouse —
     * powers the allocation form's availability hint. Server-side
     * allocation re-validates everything regardless of this data.
     */
    public function availability(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('allocations.view'), 403);

        $validated = $request->validate([
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ]);

        $this->abortUnlessWarehouseAccess($request, (int) $validated['warehouse_id']);

        $balances = $this->allocations->eligibleBalances((int) $validated['item_id'], (int) $validated['warehouse_id']);

        return response()->json([
            'available' => $balances->sum(fn ($b) => $b->availableQuantity()),
            'balances' => $balances->map(fn ($b) => [
                'stock_balance_id' => $b->id,
                'warehouse_bin_id' => $b->warehouse_bin_id,
                'inventory_batch_id' => $b->inventory_batch_id,
                'bin' => $b->bin?->code,
                'batch' => $b->batch?->batch_number,
                'expires_at' => $b->batch?->expires_at?->toDateString(),
                'available' => $b->availableQuantity(),
            ])->values(),
        ]);
    }

    public function show(Request $request, BranchDemandAllocation $allocation): View|JsonResponse
    {
        abort_unless($request->user()->can('allocations.view'), 403);
        $this->abortUnlessAllocationAccess($request, $allocation);

        $allocation->load([
            'demand.warehouse:id,code,name',
            'demandItem.item:id,sku,name',
            'demandItem.unit:id,name,abbreviation',
            'item:id,sku,name',
            'sourceWarehouse:id,code,name,type',
            'unit:id,name,abbreviation',
            'lines.bin:id,code,name',
            'lines.batch:id,batch_number,expires_at',
            'lines.item:id,sku,name',
            'creator:id,name',
            'submitter:id,name',
            'approver:id,name',
            'rejector:id,name',
        ]);

        if ($request->expectsJson()) {
            return response()->json($allocation);
        }

        return view('branch-ops.allocations.show', [
            'allocation' => $allocation,
            'activity' => $allocation->activityLogs()->limit(50)->get(),
            'canEdit' => $allocation->isEditable() && $request->user()->can('allocations.edit')
                && $request->user()->canAccessWarehouse($allocation->source_warehouse_id),
            'canSubmit' => $allocation->isEditable() && $request->user()->can('allocations.submit'),
            'canDelete' => $allocation->isEditable() && $request->user()->can('allocations.delete')
                && $request->user()->canAccessWarehouse($allocation->source_warehouse_id),
            'canApprove' => $allocation->status === AllocationStatus::PendingApproval
                && $request->user()->can('allocations.approve')
                && $request->user()->canAccessWarehouse($allocation->source_warehouse_id),
            'canReject' => $allocation->status === AllocationStatus::PendingApproval
                && $request->user()->can('allocations.reject')
                && $request->user()->canAccessWarehouse($allocation->source_warehouse_id),
        ]);
    }

    public function edit(Request $request, BranchDemandAllocation $allocation): View
    {
        abort_unless($request->user()->can('allocations.edit'), 403);
        $this->abortUnlessAllocationMutationAccess($request, $allocation);
        abort_unless($allocation->isEditable(), 403);

        $allocation->load([
            'demand.warehouse:id,code,name',
            'demandItem.item:id,sku,name',
            'demandItem.unit:id,name,abbreviation',
            'item:id,sku,name',
            'sourceWarehouse:id,code,name',
        ]);

        return view('branch-ops.allocations.form', [
            'allocation' => $allocation,
            'demand' => null,
            'demands' => collect(),
            'sourceWarehouses' => collect([$allocation->sourceWarehouse]),
        ]);
    }

    public function update(Request $request, BranchDemandAllocation $allocation): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('allocations.edit'), 403);
        $this->abortUnlessAllocationMutationAccess($request, $allocation);
        abort_unless($allocation->isEditable(), 403);

        $validated = $request->validate([
            'allocated_quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->allocations->updateDraft($allocation, $validated['allocated_quantity'], $validated['notes'] ?? null);

        if ($request->expectsJson()) {
            return response()->json($updated);
        }

        return redirect()->route('allocations.show', $updated)
            ->with('success', "Allocation {$updated->allocation_number} updated.");
    }

    public function submit(Request $request, BranchDemandAllocation $allocation): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('allocations.submit'), 403);
        $this->abortUnlessAllocationMutationAccess($request, $allocation);

        $submitted = $this->allocations->submit($allocation, $request->user());

        if ($request->expectsJson()) {
            return response()->json($submitted);
        }

        return redirect()->route('allocations.show', $submitted)
            ->with('success', "Allocation {$submitted->allocation_number} submitted for approval.");
    }

    public function approve(Request $request, BranchDemandAllocation $allocation): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('allocations.approve'), 403);
        $this->abortUnlessAllocationMutationAccess($request, $allocation);

        $approved = $this->allocations->approve($allocation, $request->user());

        if ($request->expectsJson()) {
            return response()->json($approved);
        }

        return redirect()->route('allocations.show', $approved)
            ->with('success', "Allocation {$approved->allocation_number} approved — stock reserved.");
    }

    public function reject(Request $request, BranchDemandAllocation $allocation): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('allocations.reject'), 403);
        $this->abortUnlessAllocationMutationAccess($request, $allocation);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $rejected = $this->allocations->reject($allocation, $request->user(), $validated['reason']);

        if ($request->expectsJson()) {
            return response()->json($rejected);
        }

        return redirect()->route('allocations.show', $rejected)
            ->with('success', "Allocation {$rejected->allocation_number} rejected.");
    }

    public function destroy(Request $request, BranchDemandAllocation $allocation): RedirectResponse
    {
        abort_unless($request->user()->can('allocations.delete'), 403);
        $this->abortUnlessAllocationMutationAccess($request, $allocation);

        $this->allocations->deleteDraft($allocation);

        return redirect()->route('allocations.index')
            ->with('success', "Draft allocation {$allocation->allocation_number} deleted.");
    }

    // ------------------------------------------------------------------

    /**
     * View access: the demand's branch warehouse must be accessible.
     */
    private function abortUnlessAllocationAccess(Request $request, BranchDemandAllocation $allocation): void
    {
        $allocation->loadMissing('demand');
        $this->abortUnlessDemandAccess($request, $allocation->demand);
    }

    /**
     * Mutation access: demand branch AND source warehouse must both be
     * accessible — allocations touch stock at the source warehouse.
     */
    private function abortUnlessAllocationMutationAccess(Request $request, BranchDemandAllocation $allocation): void
    {
        $this->abortUnlessAllocationAccess($request, $allocation);
        $this->abortUnlessWarehouseAccess($request, (int) $allocation->source_warehouse_id);
    }

    private function abortUnlessDemandAccess(Request $request, BranchDemand $demand): void
    {
        $warehouse = Warehouse::query()->find($demand->warehouse_id);

        abort_unless($warehouse !== null && $warehouse->type === WarehouseType::Branch, 404);

        $this->abortUnlessWarehouseAccess($request, (int) $demand->warehouse_id);
    }

    /**
     * Submitted demands on accessible branches — the pool an
     * allocation can be raised against.
     *
     * @return Collection<int, BranchDemand>
     */
    private function allocatableDemandOptions(): Collection
    {
        $query = BranchDemand::query()
            ->where('status', DemandStatus::Submitted)
            ->with(['warehouse:id,code,name', 'items'])
            ->latest('id');

        $ids = $this->accessibleWarehouseIds();

        if ($ids !== null) {
            $query->whereIn('warehouse_id', $ids === [] ? [0] : $ids);
        }

        return $query->limit(200)->get(['id', 'demand_number', 'warehouse_id', 'status']);
    }

    /**
     * @param  list<int>|null  $accessibleIds
     * @return Collection<int, Warehouse>
     */
    private function branchOptions(?array $accessibleIds): Collection
    {
        return Warehouse::query()
            ->where('type', WarehouseType::Branch)
            ->where('is_active', true)
            ->when($accessibleIds !== null, fn ($q) => $q->whereIn('id', $accessibleIds === [] ? [0] : $accessibleIds))
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }
}
