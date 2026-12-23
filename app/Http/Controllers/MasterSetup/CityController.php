<?php

namespace App\Http\Controllers\MasterSetup;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CityController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('cities.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $country = trim((string) $request->input('country', ''));
        $status = $request->input('status');
        $sort = in_array($request->input('sort'), ['code', 'name', 'state_province', 'country', 'is_active', 'created_at'], true)
            ? $request->input('sort')
            : 'name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $cities = City::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('state_province', 'like', "%{$search}%")
                        ->orWhere('country', 'like', "%{$search}%");
                });
            })
            ->when($country !== '', fn ($q) => $q->where('country', $country))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        $countries = City::query()
            ->select('country')
            ->distinct()
            ->orderBy('country')
            ->pluck('country');

        return view('master-setup.cities.index', compact('cities', 'countries', 'search', 'country', 'status', 'sort', 'direction'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('cities.create'), 403);

        return view('master-setup.cities.form', [
            'city' => new City(['country' => 'Pakistan', 'is_active' => true]),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('cities.create'), 403);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20', Rule::unique('cities', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'state_province' => ['nullable', 'string', 'max:120'],
            'country' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = filled($validated['code'] ?? null) ? strtoupper(trim($validated['code'])) : null;
        $validated['name'] = trim($validated['name']);
        $validated['state_province'] = filled($validated['state_province'] ?? null) ? trim($validated['state_province']) : null;
        $validated['country'] = trim($validated['country']);
        $validated['is_active'] = $request->boolean('is_active', true);

        $duplicate = City::query()
            ->whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])
            ->whereRaw('LOWER(country) = ?', [strtolower($validated['country'])])
            ->exists();

        if ($duplicate) {
            return back()
                ->withInput()
                ->withErrors(['name' => "City {$validated['name']} already exists in {$validated['country']}."]);
        }

        $city = City::create($validated);
        $logger->log('cities', 'create', "Created city {$city->name} ({$city->country}).", $city);

        return redirect()->route('cities.index')->with('success', "City {$city->name} created successfully.");
    }

    public function show(Request $request, City $city): View
    {
        abort_unless($request->user()->can('cities.view'), 403);

        return view('master-setup.cities.show', compact('city'));
    }

    public function edit(Request $request, City $city): View
    {
        abort_unless($request->user()->can('cities.edit'), 403);

        return view('master-setup.cities.form', compact('city'));
    }

    public function update(Request $request, City $city, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('cities.edit'), 403);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20', Rule::unique('cities', 'code')->ignore($city->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'state_province' => ['nullable', 'string', 'max:120'],
            'country' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = filled($validated['code'] ?? null) ? strtoupper(trim($validated['code'])) : null;
        $validated['name'] = trim($validated['name']);
        $validated['state_province'] = filled($validated['state_province'] ?? null) ? trim($validated['state_province']) : null;
        $validated['country'] = trim($validated['country']);
        $validated['is_active'] = $request->boolean('is_active');

        $duplicate = City::query()
            ->where('id', '!=', $city->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])
            ->whereRaw('LOWER(country) = ?', [strtolower($validated['country'])])
            ->exists();

        if ($duplicate) {
            return back()
                ->withInput()
                ->withErrors(['name' => "City {$validated['name']} already exists in {$validated['country']}."]);
        }

        $city->update($validated);
        $logger->log('cities', 'update', "Updated city {$city->name} ({$city->country}).", $city);

        return redirect()->route('cities.index')->with('success', "City {$city->name} updated successfully.");
    }

    public function toggleStatus(Request $request, City $city, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('cities.edit'), 403);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $city->is_active;
        $city->update(['is_active' => $newState]);

        $logger->log('cities', 'status_change', ($newState ? 'Activated' : 'Deactivated')." city {$city->name}.", $city);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "City {$city->name} status updated.");
    }

    public function destroy(Request $request, City $city, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('cities.delete'), 403);

        if ($city->isReferenced()) {
            return back()->with('error', "City {$city->name} cannot be deleted because it is referenced by other records.");
        }

        $name = $city->name;
        $city->delete();
        $logger->log('cities', 'delete', "Deleted city {$name}.");

        return redirect()->route('cities.index')->with('success', "City {$name} deleted successfully.");
    }
}
