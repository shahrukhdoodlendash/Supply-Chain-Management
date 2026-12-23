<?php

namespace App\Http\Controllers\MasterSetup;

use App\Enums\WarehouseType;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('warehouses.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $type = $request->input('type');
        $status = $request->input('status');
        $sort = in_array($request->input('sort'), ['code', 'name', 'type', 'is_active', 'created_at'], true)
            ? $request->input('sort')
            : 'name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $warehouses = Warehouse::query()
            ->with('manager')
            ->withCount('parTargets')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        $types = WarehouseType::options();

        return view('master-setup.warehouses.index', compact('warehouses', 'types', 'search', 'type', 'status', 'sort', 'direction'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('warehouses.create'), 403);

        return view('master-setup.warehouses.form', [
            'warehouse' => new Warehouse(['type' => WarehouseType::Central, 'is_active' => true]),
            'types' => WarehouseType::options(),
            'managers' => User::query()->active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('warehouses.create'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouses', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(WarehouseType::class)],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active', true);

        $warehouse = Warehouse::create($validated);
        $logger->log('warehouses', 'create', "Created warehouse {$warehouse->code} — {$warehouse->name}.", $warehouse);

        return redirect()->route('warehouses.index')->with('success', "Warehouse {$warehouse->code} created successfully.");
    }

    public function show(Request $request, Warehouse $warehouse): View
    {
        abort_unless($request->user()->can('warehouses.view'), 403);

        $warehouse->load(['manager', 'parTargets.item.unit']);

        return view('master-setup.warehouses.show', compact('warehouse'));
    }

    public function edit(Request $request, Warehouse $warehouse): View
    {
        abort_unless($request->user()->can('warehouses.edit'), 403);

        return view('master-setup.warehouses.form', [
            'warehouse' => $warehouse,
            'types' => WarehouseType::options(),
            'managers' => User::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, Warehouse $warehouse, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('warehouses.edit'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouses', 'code')->ignore($warehouse->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(WarehouseType::class)],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');

        $warehouse->update($validated);
        $logger->log('warehouses', 'update', "Updated warehouse {$warehouse->code} — {$warehouse->name}.", $warehouse);

        return redirect()->route('warehouses.index')->with('success', "Warehouse {$warehouse->code} updated successfully.");
    }

    public function toggleStatus(Request $request, Warehouse $warehouse, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('warehouses.edit'), 403);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $warehouse->is_active;
        $warehouse->update(['is_active' => $newState]);

        $logger->log('warehouses', 'status_change', ($newState ? 'Activated' : 'Deactivated')." warehouse {$warehouse->code}.", $warehouse);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Warehouse {$warehouse->code} status updated.");
    }

    public function destroy(Request $request, Warehouse $warehouse, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('warehouses.delete'), 403);

        if ($warehouse->isReferenced()) {
            return back()->with('error', "Warehouse {$warehouse->code} cannot be deleted because it has PAR target configurations.");
        }

        $code = $warehouse->code;
        $warehouse->delete();
        $logger->log('warehouses', 'delete', "Deleted warehouse {$code}.");

        return redirect()->route('warehouses.index')->with('success', "Warehouse {$code} deleted successfully.");
    }
}
