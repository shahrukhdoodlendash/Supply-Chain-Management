<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\BinType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LocationController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('locations.view'), 403);

        $warehouses = $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->get();
        $warehouseId = (int) $request->input('warehouse_id', $warehouses->first()?->id ?? 0);
        $this->abortUnlessWarehouseAccess($request, $warehouseId ?: null);

        $zones = WarehouseZone::query()
            ->with(['racks.bins', 'bins'])
            ->where('warehouse_id', $warehouseId)
            ->orderBy('code')
            ->get();

        return view('warehouse.locations.index', compact('warehouses', 'warehouseId', 'zones'));
    }

    public function createZone(Request $request): View
    {
        abort_unless($request->user()->can('locations.manage'), 403);

        return view('warehouse.locations.form', [
            'level' => 'zone',
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'record' => new WarehouseZone,
        ]);
    }

    public function storeZone(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $this->zoneRules($request);

        $zone = WarehouseZone::create($validated);
        $logger->log('locations', 'create', "Created zone {$zone->code} in warehouse #{$zone->warehouse_id}.", $zone);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $zone->warehouse_id])
            ->with('success', "Zone {$zone->code} created successfully.");
    }

    public function editZone(Request $request, WarehouseZone $zone): View
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $zone->warehouse_id);

        return view('warehouse.locations.form', [
            'level' => 'zone',
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'record' => $zone,
        ]);
    }

    public function updateZone(Request $request, WarehouseZone $zone, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $zone->warehouse_id);
        $this->abortUnlessRequestWarehouseAccess($request);

        $validated = $this->zoneRules($request, $zone->id);
        $zone->update($validated);

        $logger->log('locations', 'update', "Updated zone {$zone->code}.", $zone);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $zone->warehouse_id])
            ->with('success', "Zone {$zone->code} updated successfully.");
    }

    public function destroyZone(Request $request, WarehouseZone $zone, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $zone->warehouse_id);

        if ($zone->isReferenced()) {
            return back()->with('error', 'Cannot delete a zone that contains racks or bins.');
        }

        $zone->delete();
        $logger->log('locations', 'delete', "Deleted zone {$zone->code}.", $zone);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $zone->warehouse_id])
            ->with('success', "Zone {$zone->code} deleted.");
    }

    public function toggleZone(Request $request, WarehouseZone $zone): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $zone->warehouse_id);

        $zone->update(['is_active' => ! $zone->is_active]);

        return $request->expectsJson()
            ? response()->json(['is_active' => $zone->is_active])
            : back()->with('success', "Zone {$zone->code} ".($zone->is_active ? 'activated' : 'deactivated').'.');
    }

    public function createRack(Request $request, WarehouseZone $zone): View
    {
        abort_unless(request()->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $zone->warehouse_id);

        return view('warehouse.locations.form', [
            'level' => 'rack',
            'record' => new WarehouseRack(['warehouse_zone_id' => $zone->id, 'warehouse_id' => $zone->warehouse_id]),
            'zone' => $zone,
        ]);
    }

    public function storeRack(Request $request, WarehouseZone $zone, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $zone->warehouse_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouse_racks', 'code')->where('warehouse_zone_id', $zone->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['warehouse_id'] = $zone->warehouse_id;
        $validated['warehouse_zone_id'] = $zone->id;
        $validated['is_active'] = $request->boolean('is_active', true);

        $rack = WarehouseRack::create($validated);
        $logger->log('locations', 'create', "Created rack {$rack->code} in zone {$zone->code}.", $rack);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $zone->warehouse_id])
            ->with('success', "Rack {$rack->code} created successfully.");
    }

    public function editRack(Request $request, WarehouseRack $rack): View
    {
        abort_unless(request()->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $rack->warehouse_id);

        return view('warehouse.locations.form', [
            'level' => 'rack',
            'record' => $rack,
            'zone' => $rack->zone,
        ]);
    }

    public function updateRack(Request $request, WarehouseRack $rack, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $rack->warehouse_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouse_racks', 'code')->ignore($rack->id)->where('warehouse_zone_id', $rack->warehouse_zone_id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');

        $rack->update($validated);
        $logger->log('locations', 'update', "Updated rack {$rack->code}.", $rack);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $rack->warehouse_id])
            ->with('success', "Rack {$rack->code} updated successfully.");
    }

    public function destroyRack(Request $request, WarehouseRack $rack, ActivityLogger $logger): RedirectResponse
    {
        abort_unless(request()->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $rack->warehouse_id);

        if ($rack->isReferenced()) {
            return back()->with('error', 'Cannot delete a rack that contains bins.');
        }

        $warehouseId = $rack->warehouse_id;
        $rack->delete();
        $logger->log('locations', 'delete', "Deleted rack {$rack->code}.", $rack);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $warehouseId])
            ->with('success', "Rack {$rack->code} deleted.");
    }

    public function createBin(Request $request, WarehouseRack $rack): View
    {
        abort_unless(request()->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $rack->warehouse_id);

        return view('warehouse.locations.form', [
            'level' => 'bin',
            'record' => new WarehouseBin([
                'warehouse_zone_id' => $rack->warehouse_zone_id,
                'warehouse_rack_id' => $rack->id,
                'warehouse_id' => $rack->warehouse_id,
                'bin_type' => 'standard',
                'is_active' => true,
            ]),
            'rack' => $rack,
            'binTypes' => BinType::options(),
            'units' => Unit::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function storeBin(Request $request, WarehouseRack $rack, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $rack->warehouse_id);

        $validated = $this->binRules($request, $rack->id);
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['warehouse_id'] = $rack->warehouse_id;
        $validated['warehouse_zone_id'] = $rack->warehouse_zone_id;
        $validated['warehouse_rack_id'] = $rack->id;
        $validated['is_active'] = $request->boolean('is_active', true);

        $bin = WarehouseBin::create($validated);
        $logger->log('locations', 'create', "Created bin {$bin->code} in rack {$rack->code}.", $bin);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $rack->warehouse_id])
            ->with('success', "Bin {$bin->code} created successfully.");
    }

    public function editBin(Request $request, WarehouseBin $bin): View
    {
        abort_unless(request()->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $bin->warehouse_id);

        return view('warehouse.locations.form', [
            'level' => 'bin',
            'record' => $bin,
            'rack' => $bin->rack,
            'binTypes' => BinType::options(),
            'units' => Unit::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function updateBin(Request $request, WarehouseBin $bin, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $bin->warehouse_id);

        $validated = $this->binRules($request, $bin->warehouse_rack_id, $bin->id);
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');

        $bin->update($validated);
        $logger->log('locations', 'update', "Updated bin {$bin->code}.", $bin);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $bin->warehouse_id])
            ->with('success', "Bin {$bin->code} updated successfully.");
    }

    public function destroyBin(Request $request, WarehouseBin $bin, ActivityLogger $logger): RedirectResponse
    {
        abort_unless(request()->user()->can('locations.manage'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $bin->warehouse_id);

        if ($bin->isReferenced()) {
            return back()->with('error', 'Cannot delete a bin that contains stock or putaway history.');
        }

        $warehouseId = $bin->warehouse_id;
        $bin->delete();
        $logger->log('locations', 'delete', "Deleted bin {$bin->code}.", $bin);

        return redirect()->route('warehouse.locations.index', ['warehouse_id' => $warehouseId])
            ->with('success', "Bin {$bin->code} deleted.");
    }

    /**
     * JSON lookup for cascading selects (zone -> rack -> bin).
     */
    public function racksForZone(Request $request, WarehouseZone $zone): JsonResponse
    {
        abort_unless($request->user()->can('locations.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $zone->warehouse_id);

        return response()->json(
            WarehouseRack::query()->where('warehouse_zone_id', $zone->id)->active()->orderBy('code')->get(['id', 'code', 'name'])
        );
    }

    public function binsForRack(Request $request, WarehouseRack $rack): JsonResponse
    {
        abort_unless($request->user()->can('locations.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $rack->warehouse_id);

        return response()->json(
            WarehouseBin::query()->where('warehouse_rack_id', $rack->id)->active()->orderBy('code')->get(['id', 'code', 'name', 'warehouse_zone_id'])
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function zoneRules(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouse_zones', 'code')->ignore($ignoreId)->where('warehouse_id', $request->input('warehouse_id'))],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active', true);

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function binRules(Request $request, int $rackId, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouse_bins', 'code')->ignore($ignoreId)->where('warehouse_rack_id', $rackId)],
            'name' => ['required', 'string', 'max:120'],
            'capacity' => ['nullable', 'numeric', 'min:0'],
            'capacity_unit_id' => ['nullable', 'exists:units,id'],
            'bin_type' => ['required', Rule::enum(BinType::class)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return $validated;
    }
}
