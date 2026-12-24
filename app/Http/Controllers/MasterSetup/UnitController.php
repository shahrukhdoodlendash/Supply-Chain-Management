<?php

namespace App\Http\Controllers\MasterSetup;

use App\Enums\UnitDimension;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnitController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('units.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $sort = in_array($request->input('sort'), ['name', 'abbreviation', 'is_active', 'created_at'], true)
            ? $request->input('sort')
            : 'name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $units = Unit::query()
            ->with('baseUnit')
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('abbreviation', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        return view('master-setup.units.index', compact('units', 'search', 'status', 'sort', 'direction'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('units.create'), 403);

        $baseUnits = Unit::query()->active()->orderBy('name')->pluck('name', 'id');

        return view('master-setup.units.form', [
            'unit' => new Unit(['is_active' => true, 'dimension' => UnitDimension::Count]),
            'baseUnits' => $baseUnits,
            'dimensions' => UnitDimension::options(),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('units.create'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'abbreviation' => ['required', 'string', 'max:20', Rule::unique('units', 'abbreviation')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:1000'],
            'dimension' => ['required', Rule::enum(UnitDimension::class)],
            'base_unit_id' => ['nullable', 'exists:units,id'],
            'conversion_factor' => ['nullable', 'numeric', 'gt:0', 'required_with:base_unit_id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['abbreviation'] = strtoupper(trim($validated['abbreviation']));
        $validated['is_active'] = $request->boolean('is_active', true);

        $unit = Unit::create($validated);
        $logger->log('units', 'create', "Created unit {$unit->name} ({$unit->abbreviation}).", $unit);

        return redirect()->route('units.index')->with('success', "Unit {$unit->name} created successfully.");
    }

    public function show(Request $request, Unit $unit): View
    {
        abort_unless($request->user()->can('units.view'), 403);

        $unit->load(['baseUnit', 'derivedUnits'])->loadCount('items');

        return view('master-setup.units.show', compact('unit'));
    }

    public function edit(Request $request, Unit $unit): View
    {
        abort_unless($request->user()->can('units.edit'), 403);

        $baseUnits = Unit::query()
            ->active()
            ->where('id', '!=', $unit->id)
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('master-setup.units.form', [
            'unit' => $unit,
            'baseUnits' => $baseUnits,
            'dimensions' => UnitDimension::options(),
        ]);
    }

    public function update(Request $request, Unit $unit, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('units.edit'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'abbreviation' => ['required', 'string', 'max:20', Rule::unique('units', 'abbreviation')->ignore($unit->id)->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:1000'],
            'dimension' => ['required', Rule::enum(UnitDimension::class)],
            'base_unit_id' => ['nullable', 'exists:units,id', Rule::notIn([$unit->id])],
            'conversion_factor' => ['nullable', 'numeric', 'gt:0', 'required_with:base_unit_id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['abbreviation'] = strtoupper(trim($validated['abbreviation']));
        $validated['is_active'] = $request->boolean('is_active');

        $unit->update($validated);
        $logger->log('units', 'update', "Updated unit {$unit->name} ({$unit->abbreviation}).", $unit);

        return redirect()->route('units.index')->with('success', "Unit {$unit->name} updated successfully.");
    }

    public function toggleStatus(Request $request, Unit $unit, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('units.edit'), 403);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $unit->is_active;
        $unit->update(['is_active' => $newState]);

        $logger->log('units', 'status_change', ($newState ? 'Activated' : 'Deactivated')." unit {$unit->abbreviation}.", $unit);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Unit {$unit->name} status updated.");
    }

    public function destroy(Request $request, Unit $unit, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('units.delete'), 403);

        if ($unit->isReferenced()) {
            return back()->with('error', "Unit {$unit->name} cannot be deleted because it is used by existing items or derived units.");
        }

        $name = $unit->name;
        $unit->delete();
        $logger->log('units', 'delete', "Deleted unit {$name}.");

        return redirect()->route('units.index')->with('success', "Unit {$name} deleted successfully.");
    }
}
