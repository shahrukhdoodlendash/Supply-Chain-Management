<?php

namespace App\Http\Controllers\BranchOps;

use App\Enums\WarehouseType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Branch management. Branches are warehouses with type = branch — there
 * is intentionally no separate branches table. All queries are constrained
 * to branch-type warehouses the current user may access.
 */
class BranchController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('branches.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $sort = in_array($request->input('sort'), ['code', 'name', 'is_active', 'created_at'], true)
            ? $request->input('sort')
            : 'name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $branches = $this->branchQuery()
            ->with('manager')
            ->withCount('users')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        return view('branch-ops.branches.index', compact('branches', 'search', 'status', 'sort', 'direction'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('branches.create'), 403);

        return view('branch-ops.branches.form', [
            'branch' => new Warehouse(['type' => WarehouseType::Branch, 'is_active' => true]),
            'managers' => User::query()->active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('branches.create'), 403);

        $validated = $this->validateBranch($request);
        $validated['type'] = WarehouseType::Branch->value;
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active', true);

        $branch = Warehouse::create($validated);
        $logger->log('branches', 'create', "Created branch {$branch->code} — {$branch->name}.", $branch);

        return redirect()->route('branches.show', $branch)->with('success', "Branch {$branch->code} created successfully.");
    }

    public function show(Request $request, Warehouse $branch): View
    {
        abort_unless($request->user()->can('branches.view'), 403);
        $this->abortUnlessBranch($request, $branch);

        $branch->load(['manager', 'users.roles']);

        $employees = $branch->users()->orderBy('name')->get();
        $assignableUsers = User::query()
            ->active()
            ->whereNotIn('id', $employees->pluck('id'))
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('branch-ops.branches.show', compact('branch', 'employees', 'assignableUsers'));
    }

    public function edit(Request $request, Warehouse $branch): View
    {
        abort_unless($request->user()->can('branches.edit'), 403);
        $this->abortUnlessBranch($request, $branch);

        return view('branch-ops.branches.form', [
            'branch' => $branch,
            'managers' => User::query()->active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, Warehouse $branch, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('branches.edit'), 403);
        $this->abortUnlessBranch($request, $branch);

        $validated = $this->validateBranch($request, $branch);
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');

        // Type is immutable through the branch UI — a branch can never be
        // converted to another warehouse type here.
        unset($validated['type']);

        $branch->update($validated);
        $logger->log('branches', 'update', "Updated branch {$branch->code} — {$branch->name}.", $branch);

        return redirect()->route('branches.show', $branch)->with('success', "Branch {$branch->code} updated successfully.");
    }

    public function toggleStatus(Request $request, Warehouse $branch, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('branches.edit'), 403);
        $this->abortUnlessBranch($request, $branch);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $branch->is_active;
        $branch->update(['is_active' => $newState]);

        $logger->log('branches', 'status_change', ($newState ? 'Activated' : 'Deactivated')." branch {$branch->code}.", $branch);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Branch {$branch->code} status updated.");
    }

    public function assignEmployee(Request $request, Warehouse $branch, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('branches.edit'), 403);
        $this->abortUnlessBranch($request, $branch);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ]);

        $user = User::query()->findOrFail($validated['user_id']);

        $branch->users()->syncWithoutDetaching([$user->id]);

        $logger->log('branches', 'employee_assign', "Assigned {$user->name} to branch {$branch->code}.", $branch, ['user_id' => $user->id]);

        return back()->with('success', "{$user->name} assigned to branch {$branch->code}.");
    }

    public function removeEmployee(Request $request, Warehouse $branch, User $user, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('branches.edit'), 403);
        $this->abortUnlessBranch($request, $branch);

        if ($branch->manager_id === $user->id) {
            return back()->with('error', 'The branch manager cannot be removed while assigned as manager. Reassign the manager first.');
        }

        $branch->users()->detach($user->id);

        $logger->log('branches', 'employee_remove', "Removed {$user->name} from branch {$branch->code}.", $branch, ['user_id' => $user->id]);

        return back()->with('success', "{$user->name} removed from branch {$branch->code}.");
    }

    public function destroy(Request $request, Warehouse $branch, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('branches.delete'), 403);
        $this->abortUnlessBranch($request, $branch);

        if ($this->hasOperationalData($branch)) {
            return back()->with('error', "Branch {$branch->code} cannot be deleted because it has stock, stock movements, transfers, or PAR target configurations.");
        }

        $branch->users()->detach();
        $code = $branch->code;
        $branch->delete();
        $logger->log('branches', 'delete', "Deleted branch {$code}.");

        return redirect()->route('branches.index')->with('success', "Branch {$code} deleted successfully.");
    }

    /**
     * Branches visible to the current user: type=branch warehouses within
     * their accessible warehouse set.
     *
     * @return Builder<Warehouse>
     */
    private function branchQuery()
    {
        $query = Warehouse::query()->where('type', WarehouseType::Branch->value);

        $ids = $this->accessibleWarehouseIds();

        if ($ids !== null) {
            $query->whereIn('id', $ids === [] ? [0] : $ids);
        }

        return $query;
    }

    /**
     * Abort 404 unless the record is a branch the user may access.
     * Non-branch warehouses are invisible through this module.
     */
    private function abortUnlessBranch(Request $request, Warehouse $branch): void
    {
        abort_unless($branch->type === WarehouseType::Branch, 404);
        $this->abortUnlessWarehouseAccess($request, (int) $branch->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBranch(Request $request, ?Warehouse $branch = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouses', 'code')->ignore($branch?->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function hasOperationalData(Warehouse $branch): bool
    {
        return $branch->isReferenced()
            || StockBalance::query()->where('warehouse_id', $branch->id)->exists()
            || StockMovement::query()->where('warehouse_id', $branch->id)->exists()
            || WarehouseTransfer::query()
                ->where(fn ($q) => $q->where('source_warehouse_id', $branch->id)->orWhere('destination_warehouse_id', $branch->id))
                ->exists();
    }
}
