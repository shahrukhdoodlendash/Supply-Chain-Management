<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\ItemCategory;
use App\Models\ProcurementTeam;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProcurementTeamController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('procurement_teams.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');

        $teams = ProcurementTeam::query()
            ->with(['teamLead', 'members'])
            ->withCount(['members', 'warehouses', 'categories'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('procurement.teams.index', compact('teams', 'search', 'status'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('procurement_teams.create'), 403);

        return view('procurement.teams.form', [
            'team' => new ProcurementTeam(['is_active' => true]),
            ...$this->formData(),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('procurement_teams.create'), 403);

        $validated = $this->validateTeam($request);
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['created_by'] = $request->user()->id;
        $validated['updated_by'] = $request->user()->id;

        [$memberIds, $warehouseIds, $categoryIds] = $this->relationIds($request);

        $team = DB::transaction(function () use ($validated, $memberIds, $warehouseIds, $categoryIds): ProcurementTeam {
            $team = ProcurementTeam::create($validated);
            $team->members()->sync($memberIds);
            $team->warehouses()->sync($warehouseIds);
            $team->categories()->sync($categoryIds);

            return $team;
        });

        $logger->log('procurement_teams', 'create', "Created procurement team {$team->code} — {$team->name}.", $team);

        return redirect()->route('procurement.procurement-teams.show', $team)->with('success', "Procurement team {$team->name} created successfully.");
    }

    public function show(Request $request, ProcurementTeam $procurementTeam): View
    {
        abort_unless($request->user()->can('procurement_teams.view'), 403);

        $procurementTeam->load(['teamLead', 'members', 'warehouses', 'categories', 'creator', 'updater']);

        return view('procurement.teams.show', ['team' => $procurementTeam]);
    }

    public function edit(Request $request, ProcurementTeam $procurementTeam): View
    {
        abort_unless($request->user()->can('procurement_teams.edit'), 403);

        $procurementTeam->load(['members', 'warehouses', 'categories']);

        return view('procurement.teams.form', [
            'team' => $procurementTeam,
            ...$this->formData($procurementTeam),
        ]);
    }

    public function update(Request $request, ProcurementTeam $procurementTeam, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('procurement_teams.edit'), 403);

        $validated = $this->validateTeam($request, $procurementTeam);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['updated_by'] = $request->user()->id;

        [$memberIds, $warehouseIds, $categoryIds] = $this->relationIds($request);

        DB::transaction(function () use ($procurementTeam, $validated, $memberIds, $warehouseIds, $categoryIds): void {
            $procurementTeam->update($validated);
            $procurementTeam->members()->sync($memberIds);
            $procurementTeam->warehouses()->sync($warehouseIds);
            $procurementTeam->categories()->sync($categoryIds);
        });

        $logger->log('procurement_teams', 'update', "Updated procurement team {$procurementTeam->code} — {$procurementTeam->name}.", $procurementTeam);

        return redirect()->route('procurement.procurement-teams.show', $procurementTeam)->with('success', 'Procurement team updated successfully.');
    }

    public function toggleStatus(Request $request, ProcurementTeam $procurementTeam, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('procurement_teams.edit'), 403);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $procurementTeam->is_active;
        $procurementTeam->update(['is_active' => $newState, 'updated_by' => $request->user()->id]);

        $logger->log('procurement_teams', 'status_change', ($newState ? 'Activated' : 'Deactivated')." team {$procurementTeam->code}.", $procurementTeam);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Team {$procurementTeam->name} status updated.");
    }

    public function destroy(Request $request, ProcurementTeam $procurementTeam, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('procurement_teams.delete'), 403);

        if ($procurementTeam->purchaseOrders()->exists()) {
            return back()->with('error', "Team {$procurementTeam->code} cannot be deleted because it is referenced by purchase orders.");
        }

        $code = $procurementTeam->code;
        $procurementTeam->delete();
        $logger->log('procurement_teams', 'delete', "Deleted procurement team {$code}.");

        return redirect()->route('procurement.procurement-teams.index')->with('success', "Procurement team {$code} deleted successfully.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTeam(Request $request, ?ProcurementTeam $team = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('procurement_teams', 'code')->ignore($team?->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'team_lead_id' => ['nullable', 'exists:users,id'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:users,id'],
            'warehouse_ids' => ['nullable', 'array'],
            'warehouse_ids.*' => ['integer', 'exists:warehouses,id'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:item_categories,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array{0: list<int>, 1: list<int>, 2: list<int>}
     */
    private function relationIds(Request $request): array
    {
        $memberIds = collect($request->input('member_ids', []))->map(fn ($id) => (int) $id)->all();

        // The team lead is always kept as a member.
        if ($request->filled('team_lead_id')) {
            $leadId = (int) $request->input('team_lead_id');
            if (! in_array($leadId, $memberIds, true)) {
                $memberIds[] = $leadId;
            }
        }

        $warehouseIds = collect($request->input('warehouse_ids', []))->map(fn ($id) => (int) $id)->all();

        // Warehouse/branch-scoped users may only assign warehouses they can access.
        $accessible = $this->accessibleWarehouseIds();
        if ($accessible !== null) {
            $warehouseIds = array_values(array_intersect($warehouseIds, $accessible === [] ? [0] : $accessible));
        }

        $categoryIds = collect($request->input('category_ids', []))->map(fn ($id) => (int) $id)->all();

        return [$memberIds, $warehouseIds, $categoryIds];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?ProcurementTeam $team = null): array
    {
        return [
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name', 'email']),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'categories' => ItemCategory::query()->active()->orderBy('name')->pluck('name', 'id'),
            'memberIds' => $team ? $team->members->pluck('id')->all() : [],
            'warehouseIds' => $team ? $team->warehouses->pluck('id')->all() : [],
            'categoryIds' => $team ? $team->categories->pluck('id')->all() : [],
        ];
    }
}
