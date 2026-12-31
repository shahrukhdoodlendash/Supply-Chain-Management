<?php

namespace App\Http\Controllers\BranchOps;

use App\Enums\ChangeRequestStatus;
use App\Enums\ChangeRequestType;
use App\Enums\DemandStatus;
use App\Enums\WarehouseType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\BranchDemand;
use App\Models\BranchDemandAllocation;
use App\Models\BranchDemandChangeRequest;
use App\Models\Item;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\DemandChangeService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Branch demand change requests — amendments and cancellations for
 * submitted demands (Stage 5b-iii). Branch users request; SCM and
 * Warehouse Managers review. All stock reconciliation happens inside
 * DemandChangeService under the canonical lock order.
 */
class DemandChangeController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly DemandChangeService $changes) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('demand_changes.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $type = $request->input('type');
        $accessibleIds = $this->accessibleWarehouseIds();

        $requests = BranchDemandChangeRequest::query()
            ->with([
                'demand.warehouse:id,code,name',
                'requester:id,name',
                'reviewer:id,name',
            ])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('change_number', 'like', "%{$search}%")
                ->orWhereHas('demand', fn ($d) => $d->where('demand_number', 'like', "%{$search}%"))))
            ->when($status !== null && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($type !== null && $type !== '', fn ($q) => $q->where('type', $type))
            ->when($request->integer('branch_warehouse_id'), fn ($q, $id) => $q->whereHas('demand', fn ($d) => $d->where('warehouse_id', $id)))
            ->when($accessibleIds !== null, function ($q) use ($accessibleIds): void {
                $ids = $accessibleIds === [] ? [0] : $accessibleIds;
                $q->whereHas('demand', fn ($d) => $d->whereIn('warehouse_id', $ids));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json($requests);
        }

        return view('branch-ops.demand-changes.index', [
            'requests' => $requests,
            'statuses' => ChangeRequestStatus::options(),
            'types' => ChangeRequestType::options(),
            'branches' => $this->branchOptions($accessibleIds),
            'filters' => $request->only(['search', 'status', 'type', 'branch_warehouse_id']),
        ]);
    }

    /**
     * New change request form. `demand_id` + `type` come from the
     * demand detail page; the form is pre-filled with current lines.
     */
    public function create(Request $request): View
    {
        abort_unless($request->user()->can('demand_changes.request'), 403);

        $demand = null;

        if ($request->integer('demand_id')) {
            $demand = BranchDemand::query()->with(['items.item', 'items.unit'])->findOrFail($request->integer('demand_id'));
            $this->abortUnlessDemandAccess($request, $demand);
            abort_unless($demand->status === DemandStatus::Submitted, 404);
        }

        return view('branch-ops.demand-changes.form', [
            'demand' => $demand,
            'demands' => $this->changeableDemandOptions(),
            'type' => $request->input('type') === ChangeRequestType::Cancellation->value
                ? ChangeRequestType::Cancellation
                : ChangeRequestType::Amendment,
            'items' => $this->itemOptions(),
            'units' => $this->unitOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('demand_changes.request'), 403);

        $validated = $request->validate([
            'branch_demand_id' => ['required', 'integer', Rule::exists('branch_demands', 'id')->whereNull('deleted_at')],
            'type' => ['required', Rule::in([ChangeRequestType::Amendment->value, ChangeRequestType::Cancellation->value])],
            'reason' => ['required', 'string', 'max:1000'],
            'lines' => ['nullable', 'array'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.requested_quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.required_date' => ['nullable', 'date'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
            'header.period' => ['nullable', 'string', 'max:50'],
            'header.notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $demand = BranchDemand::query()->findOrFail((int) $validated['branch_demand_id']);
        $this->abortUnlessDemandAccess($request, $demand);

        if ($validated['type'] === ChangeRequestType::Cancellation->value) {
            $created = $this->changes->requestCancellation($request->user(), $demand, $validated['reason']);
        } else {
            $created = $this->changes->requestAmendment(
                $request->user(),
                $demand,
                $validated['lines'] ?? [],
                $validated['reason'],
                $validated['header'] ?? [],
            );
        }

        if ($request->expectsJson()) {
            return response()->json($created, 201);
        }

        return redirect()->route('demand-changes.show', $created)
            ->with('success', "Change request {$created->change_number} submitted for review.");
    }

    public function show(Request $request, BranchDemandChangeRequest $demandChange): View|JsonResponse
    {
        abort_unless($request->user()->can('demand_changes.view'), 403);
        $this->abortUnlessRequestAccess($request, $demandChange);

        $demandChange->load([
            'demand.warehouse:id,code,name',
            'requester:id,name',
            'reviewer:id,name',
        ]);

        // MariaDB 10.6 cannot run constrained eager loads (window functions);
        // fetch the latest 50 logs with a plain LIMIT instead.
        $demandChange->setRelation(
            'activityLogs',
            $demandChange->activityLogs()->with('user')->limit(50)->get()
        );

        if ($request->expectsJson()) {
            return response()->json($demandChange);
        }

        return view('branch-ops.demand-changes.show', [
            'changeRequest' => $demandChange,
            'allocations' => $this->affectedAllocations($demandChange),
            'canReview' => $demandChange->status === ChangeRequestStatus::Pending
                && ($request->user()->can('demand_changes.approve') || $request->user()->can('demand_changes.reject')),
        ]);
    }

    public function approve(Request $request, BranchDemandChangeRequest $demandChange): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('demand_changes.approve'), 403);
        $this->abortUnlessRequestAccess($request, $demandChange);

        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $approved = $this->changes->approve($demandChange, $request->user(), $validated['review_notes'] ?? null);

        if ($request->expectsJson()) {
            return response()->json($approved);
        }

        return redirect()->route('demand-changes.show', $approved)
            ->with('success', "Change request {$approved->change_number} approved.");
    }

    public function reject(Request $request, BranchDemandChangeRequest $demandChange): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('demand_changes.reject'), 403);
        $this->abortUnlessRequestAccess($request, $demandChange);

        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $rejected = $this->changes->reject($demandChange, $request->user(), $validated['review_notes'] ?? null);

        if ($request->expectsJson()) {
            return response()->json($rejected);
        }

        return redirect()->route('demand-changes.show', $rejected)
            ->with('success', "Change request {$rejected->change_number} rejected.");
    }

    // ------------------------------------------------------------------

    /**
     * Allocations of the parent demand with their outstanding
     * reservations — shown to reviewers so approval impact is visible.
     *
     * @return Collection<int, BranchDemandAllocation>
     */
    private function affectedAllocations(BranchDemandChangeRequest $request): Collection
    {
        return BranchDemandAllocation::query()
            ->where('branch_demand_id', $request->branch_demand_id)
            ->with(['item:id,sku,name', 'demandItem.item:id,sku,name', 'sourceWarehouse:id,code,name', 'unit:id,abbreviation'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Access = the parent demand's branch warehouse must be accessible.
     */
    private function abortUnlessRequestAccess(Request $request, BranchDemandChangeRequest $changeRequest): void
    {
        $changeRequest->loadMissing('demand');
        $this->abortUnlessDemandAccess($request, $changeRequest->demand);
    }

    private function abortUnlessDemandAccess(Request $request, BranchDemand $demand): void
    {
        $warehouse = Warehouse::query()->find($demand->warehouse_id);

        abort_unless($warehouse !== null && $warehouse->type === WarehouseType::Branch, 404);

        $this->abortUnlessWarehouseAccess($request, (int) $demand->warehouse_id);
    }

    /**
     * Submitted demands on accessible branches — the pool a change
     * request can be raised against.
     *
     * @return Collection<int, BranchDemand>
     */
    private function changeableDemandOptions(): Collection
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

    /**
     * @return Collection<int, Item>
     */
    private function itemOptions(): Collection
    {
        return Item::query()->active()->orderBy('sku')->get(['id', 'sku', 'name', 'unit_id']);
    }

    /**
     * @return Collection<int, Unit>
     */
    private function unitOptions(): Collection
    {
        return Unit::query()->active()->orderBy('abbreviation')->get(['id', 'name', 'abbreviation']);
    }
}
