<?php

namespace App\Http\Controllers\BranchOps;

use App\Enums\DemandStatus;
use App\Enums\WarehouseType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\BranchDemand;
use App\Models\DemandTemplate;
use App\Models\Item;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\BranchDemandService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Branch demands — requirement documents submitted by branches.
 * Drafts are editable; submitted demands are immutable until the
 * Stage 5b amendment/cancellation workflow exists. No stock is
 * touched at any point in this stage.
 */
class BranchDemandController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly BranchDemandService $demands) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('branch_demands.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $accessibleIds = $this->accessibleWarehouseIds();

        $demands = BranchDemand::query()
            ->with(['warehouse:id,code,name', 'requester:id,name', 'demandTemplate:id,name'])
            ->withCount('items')
            ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('demand_number', 'like', "%{$search}%")
                ->orWhere('period', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%")))
            ->when($request->integer('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($status !== null && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($request->input('date_from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->input('date_to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json($demands);
        }

        return view('branch-ops.branch-demands.index', [
            'demands' => $demands,
            'statuses' => DemandStatus::options(),
            'branches' => $this->branchOptions(),
            'filters' => $request->only(['search', 'warehouse_id', 'status', 'date_from', 'date_to']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('branch_demands.create'), 403);

        return view('branch-ops.branch-demands.form', [
            'demand' => new BranchDemand(['status' => DemandStatus::Draft]),
            'branches' => $this->branchOptions(),
            'templates' => $this->activeTemplateOptions(),
            'items' => $this->itemOptions(),
            'units' => $this->unitOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('branch_demands.create'), 403);

        $validated = $this->validateDemand($request);
        $this->abortUnlessWarehouseAccess($request, (int) $validated['warehouse_id']);
        $this->abortUnlessBranchWarehouse((int) $validated['warehouse_id']);

        if (! empty($validated['demand_template_id'])) {
            $template = DemandTemplate::query()->active()->findOrFail((int) $validated['demand_template_id']);
        } else {
            $template = null;
        }

        $validated['demand_template_id'] = $template?->id;

        $demand = $this->demands->createDraft($request->user(), $validated);

        if ($request->expectsJson()) {
            return response()->json($demand->load('items'), 201);
        }

        return redirect()
            ->route('branch-demands.show', $demand)
            ->with('success', "Demand {$demand->demand_number} saved as draft.");
    }

    /**
     * Template lines for client-side prefill on the demand form.
     * Lines are copied into the form and re-validated on store —
     * the demand owns independent line records.
     */
    public function templateLines(Request $request, DemandTemplate $demandTemplate): JsonResponse
    {
        abort_unless($request->user()->can('branch_demands.create'), 403);
        abort_unless($demandTemplate->is_active, 404);

        $demandTemplate->load(['items.item:id,sku,name,unit_id', 'items.unit:id,name,abbreviation']);

        return response()->json([
            'id' => $demandTemplate->id,
            'name' => $demandTemplate->name,
            'lines' => $demandTemplate->items->map(fn ($line) => [
                'item_id' => $line->item_id,
                'unit_id' => $line->unit_id,
                'requested_quantity' => (float) $line->quantity,
                'required_date' => $line->required_date?->toDateString(),
                'notes' => null,
            ])->values(),
        ]);
    }

    public function show(Request $request, BranchDemand $branchDemand): View|JsonResponse
    {
        abort_unless($request->user()->can('branch_demands.view'), 403);
        $this->abortUnlessDemandAccess($request, $branchDemand);

        $branchDemand->load([
            'warehouse:id,code,name',
            'requester:id,name',
            'submitter:id,name',
            'demandTemplate' => fn ($q) => $q->withTrashed()->select('id', 'name', 'deleted_at'),
            'items.item:id,sku,name',
            'items.unit:id,name,abbreviation',
        ]);

        if ($request->expectsJson()) {
            return response()->json($branchDemand);
        }

        return view('branch-ops.branch-demands.show', [
            'demand' => $branchDemand,
            'activity' => $branchDemand->activityLogs()->limit(50)->get(),
            'canEdit' => $branchDemand->isEditable() && $request->user()->can('branch_demands.edit'),
            'canSubmit' => $branchDemand->isEditable() && $request->user()->can('branch_demands.submit'),
            'canDelete' => $branchDemand->isEditable() && $request->user()->can('branch_demands.edit'),
        ]);
    }

    public function edit(Request $request, BranchDemand $branchDemand): View
    {
        abort_unless($request->user()->can('branch_demands.edit'), 403);
        $this->abortUnlessDemandAccess($request, $branchDemand);
        abort_unless($branchDemand->isEditable(), 403);

        $branchDemand->load('items');

        return view('branch-ops.branch-demands.form', [
            'demand' => $branchDemand,
            'branches' => $this->branchOptions(),
            'templates' => $this->activeTemplateOptions(),
            'items' => $this->itemOptions(),
            'units' => $this->unitOptions(),
        ]);
    }

    public function update(Request $request, BranchDemand $branchDemand): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('branch_demands.edit'), 403);
        $this->abortUnlessDemandAccess($request, $branchDemand);
        abort_unless($branchDemand->isEditable(), 403);

        $validated = $this->validateDemand($request, $branchDemand);
        $this->abortUnlessWarehouseAccess($request, (int) $validated['warehouse_id']);
        $this->abortUnlessBranchWarehouse((int) $validated['warehouse_id']);

        if (! empty($validated['demand_template_id'])) {
            $template = DemandTemplate::query()->active()->findOrFail((int) $validated['demand_template_id']);
            $validated['demand_template_id'] = $template->id;
        } else {
            $validated['demand_template_id'] = null;
        }

        $demand = $this->demands->updateDraft($branchDemand, $validated);

        if ($request->expectsJson()) {
            return response()->json($demand->load('items'));
        }

        return redirect()->route('branch-demands.show', $demand)
            ->with('success', "Demand {$demand->demand_number} updated.");
    }

    public function submit(Request $request, BranchDemand $branchDemand): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('branch_demands.submit'), 403);
        $this->abortUnlessDemandAccess($request, $branchDemand);

        $demand = $this->demands->submit($branchDemand, $request->user());

        if ($request->expectsJson()) {
            return response()->json($demand);
        }

        return redirect()->route('branch-demands.show', $demand)
            ->with('success', "Demand {$demand->demand_number} submitted for allocation review.");
    }

    public function destroy(Request $request, BranchDemand $branchDemand): RedirectResponse
    {
        abort_unless($request->user()->can('branch_demands.edit'), 403);
        $this->abortUnlessDemandAccess($request, $branchDemand);

        $this->demands->deleteDraft($branchDemand);

        return redirect()->route('branch-demands.index')
            ->with('success', "Draft demand {$branchDemand->demand_number} deleted.");
    }

    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function validateDemand(Request $request, ?BranchDemand $demand = null): array
    {
        return $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'demand_template_id' => ['nullable', 'integer', Rule::exists('demand_templates', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'period' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.requested_quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.required_date' => ['nullable', 'date'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * Branch (type=branch) warehouses the user may access.
     *
     * @return Builder<Warehouse>
     */
    private function branchQuery(): Builder
    {
        $query = Warehouse::query()
            ->where('type', WarehouseType::Branch)
            ->where('is_active', true);

        $ids = $this->accessibleWarehouseIds();

        if ($ids !== null) {
            $query->whereIn('id', $ids === [] ? [0] : $ids);
        }

        return $query;
    }

    /**
     * @return Collection<int, Warehouse>
     */
    private function branchOptions(): Collection
    {
        return $this->branchQuery()->orderBy('name')->get(['id', 'code', 'name']);
    }

    /**
     * Active organization-wide templates selectable for new demands.
     *
     * @return Collection<int, DemandTemplate>
     */
    private function activeTemplateOptions(): Collection
    {
        return DemandTemplate::query()->active()->orderBy('name')->get(['id', 'name']);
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
        return Unit::query()->active()->orderBy('name')->get(['id', 'name', 'abbreviation']);
    }

    /**
     * Demands may only target branch-type warehouses.
     */
    private function abortUnlessBranchWarehouse(int $warehouseId): void
    {
        $isBranch = Warehouse::query()->whereKey($warehouseId)->where('type', WarehouseType::Branch)->exists();

        abort_unless($isBranch, 422);
    }

    /**
     * Abort unless the demand's branch warehouse is accessible. Also
     * guards against non-branch warehouses being referenced.
     */
    private function abortUnlessDemandAccess(Request $request, BranchDemand $demand): void
    {
        $warehouse = Warehouse::query()->find($demand->warehouse_id);

        abort_unless($warehouse !== null && $warehouse->type === WarehouseType::Branch, 404);

        $this->abortUnlessWarehouseAccess($request, (int) $demand->warehouse_id);
    }
}
