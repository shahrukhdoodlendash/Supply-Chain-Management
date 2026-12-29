<?php

namespace App\Http\Controllers\MasterSetup;

use App\Enums\ItemClassification;
use App\Enums\ItemLifecycleStatus;
use App\Enums\ItemRole;
use App\Enums\UnitDimension;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\SkuGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ItemController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('items.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->input('category_id');
        $classification = $request->input('classification');
        $status = $request->input('status');
        $sort = in_array($request->input('sort'), ['sku', 'name', 'classification', 'is_active', 'created_at'], true)
            ? $request->input('sort')
            : 'name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $items = Item::query()
            ->with(['category', 'unit'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%");
                });
            })
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($classification, fn ($q) => $q->where('classification', $classification))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        $categories = ItemCategory::query()->orderBy('name')->pluck('name', 'id');
        $classifications = ItemClassification::options();

        return view('master-setup.items.index', compact(
            'items',
            'categories',
            'classifications',
            'search',
            'categoryId',
            'classification',
            'status',
            'sort',
            'direction'
        ));
    }

    public function create(Request $request, SkuGeneratorService $skuGenerator): View
    {
        abort_unless($request->user()->can('items.create'), 403);

        $units = Unit::query()->active()->orderBy('name')->get();

        return view('master-setup.items.form', [
            'item' => new Item([
                'sku' => $skuGenerator->generate(),
                'classification' => ItemClassification::GeneralSupplies,
                'item_role' => 'standalone',
                'parent_unit_factor' => 1,
                'lifecycle_status' => 'active',
                'min_stock_level' => 0,
                'reorder_level' => 0,
                'max_stock_level' => 0,
                'is_active' => true,
            ]),
            'categories' => ItemCategory::query()->active()->orderBy('name')->pluck('name', 'id'),
            'units' => $units->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->name} ({$u->abbreviation})"]),
            'stockUnits' => $units->filter(fn (Unit $u) => $u->base_unit_id === null)->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->name} ({$u->abbreviation})"]),
            'parentItems' => Item::query()->where('item_role', 'parent')->active()->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->name} · {$i->sku}"]),
            'stockItems' => Item::query()->whereIn('item_role', ['standalone', 'variant'])->active()->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->name} · {$i->sku}"]),
            'weightUnits' => $units->filter(fn (Unit $u) => $u->dimension === UnitDimension::Mass)->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->name} ({$u->abbreviation})"]),
            'classifications' => ItemClassification::options(),
        ]);
    }

    public function store(Request $request, SkuGeneratorService $skuGenerator, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('items.create'), 403);

        $validated = $request->validate([
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('items', 'sku')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['required', Rule::exists('item_categories', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'unit_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)->whereNull('base_unit_id')->whereNull('deleted_at')],
            'classification' => ['required', Rule::enum(ItemClassification::class)],
            'barcode' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:120'],
            'item_role' => ['nullable', Rule::enum(ItemRole::class)],
            'parent_item_id' => ['nullable', 'exists:items,id'],
            'parent_unit_factor' => ['nullable', 'numeric', 'min:0.000001'],
            'packaging_content_item_id' => ['nullable', 'exists:items,id'],
            'pack_break_quantity' => ['nullable', 'numeric', 'min:0.000001'],
            'pack_size_quantity' => ['nullable', 'numeric', 'min:0.001'],
            'pack_size_unit_id' => ['nullable', 'exists:units,id'],
            'net_weight' => ['nullable', 'numeric', 'min:0'],
            'gross_weight' => ['nullable', 'numeric', 'min:0'],
            'weight_unit_id' => ['nullable', 'exists:units,id'],
            'purchase_unit_id' => ['nullable', 'exists:units,id'],
            'purchase_conversion_factor' => ['nullable', 'numeric', 'min:0.000001'],
            'default_sale_price' => ['nullable', 'numeric', 'min:0'],
            'lifecycle_status' => ['nullable', Rule::enum(ItemLifecycleStatus::class)],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'min_stock_level' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'numeric', 'min:0'],
            'max_stock_level' => ['required', 'numeric', 'min:0', 'gte:min_stock_level'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['sku'] = filled($validated['sku'] ?? null)
            ? strtoupper(trim($validated['sku']))
            : $skuGenerator->generate();
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['created_by'] = $request->user()->id;
        $validated['updated_by'] = $request->user()->id;

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('items', 'public');
        }

        unset($validated['image']);

        $item = Item::create($validated);
        $logger->log('items', 'create', "Created item {$item->sku} — {$item->name}.", $item);

        return redirect()->route('items.index')->with('success', "Item {$item->sku} created successfully.");
    }

    public function show(Request $request, Item $item): View
    {
        abort_unless($request->user()->can('items.view'), 403);

        $item->load(['category', 'unit', 'creator', 'updater', 'parTargets.warehouse', 'activityLogs.user']);

        return view('master-setup.items.show', compact('item'));
    }

    public function edit(Request $request, Item $item): View
    {
        abort_unless($request->user()->can('items.edit'), 403);

        $categories = ItemCategory::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $item->category_id))
            ->orderBy('name')
            ->pluck('name', 'id');

        $units = Unit::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $item->unit_id))
            ->orderBy('name')
            ->get();

        return view('master-setup.items.form', [
            'item' => $item,
            'categories' => $categories,
            'units' => $units->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->name} ({$u->abbreviation})"]),
            'stockUnits' => $units->filter(fn (Unit $u) => $u->base_unit_id === null)->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->name} ({$u->abbreviation})"]),
            'parentItems' => Item::query()->where('item_role', 'parent')->whereNot('id', $item->id)->active()->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->name} · {$i->sku}"]),
            'stockItems' => Item::query()->whereIn('item_role', ['standalone', 'variant'])->whereNot('id', $item->id)->active()->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->name} · {$i->sku}"]),
            'weightUnits' => $units->filter(fn (Unit $u) => $u->dimension === UnitDimension::Mass)->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->name} ({$u->abbreviation})"]),
            'classifications' => ItemClassification::options(),
        ]);
    }

    public function update(Request $request, Item $item, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('items.edit'), 403);

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:60', Rule::unique('items', 'sku')->ignore($item->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['required', 'exists:item_categories,id'],
            'unit_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)->whereNull('base_unit_id')->whereNull('deleted_at')],
            'classification' => ['required', Rule::enum(ItemClassification::class)],
            'barcode' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:120'],
            'item_role' => ['nullable', Rule::enum(ItemRole::class)],
            'parent_item_id' => ['nullable', 'exists:items,id'],
            'parent_unit_factor' => ['nullable', 'numeric', 'min:0.000001'],
            'packaging_content_item_id' => ['nullable', 'exists:items,id'],
            'pack_break_quantity' => ['nullable', 'numeric', 'min:0.000001'],
            'pack_size_quantity' => ['nullable', 'numeric', 'min:0.001'],
            'pack_size_unit_id' => ['nullable', 'exists:units,id'],
            'net_weight' => ['nullable', 'numeric', 'min:0'],
            'gross_weight' => ['nullable', 'numeric', 'min:0'],
            'weight_unit_id' => ['nullable', 'exists:units,id'],
            'purchase_unit_id' => ['nullable', 'exists:units,id'],
            'purchase_conversion_factor' => ['nullable', 'numeric', 'min:0.000001'],
            'default_sale_price' => ['nullable', 'numeric', 'min:0'],
            'lifecycle_status' => ['nullable', Rule::enum(ItemLifecycleStatus::class)],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'min_stock_level' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'numeric', 'min:0'],
            'max_stock_level' => ['required', 'numeric', 'min:0', 'gte:min_stock_level'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['sku'] = strtoupper(trim($validated['sku']));
        $validated['is_active'] = $request->boolean('is_active');
        $validated['updated_by'] = $request->user()->id;

        if ($request->hasFile('image')) {
            if ($item->image_path) {
                Storage::disk('public')->delete($item->image_path);
            }
            $validated['image_path'] = $request->file('image')->store('items', 'public');
        }

        unset($validated['image']);

        $item->update($validated);
        $logger->log('items', 'update', "Updated item {$item->sku} — {$item->name}.", $item);

        return redirect()->route('items.index')->with('success', "Item {$item->sku} updated successfully.");
    }

    public function toggleStatus(Request $request, Item $item, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('items.edit'), 403);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $item->is_active;
        $item->update(['is_active' => $newState, 'updated_by' => $request->user()->id]);

        $logger->log('items', 'status_change', ($newState ? 'Activated' : 'Deactivated')." item {$item->sku}.", $item);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Item {$item->sku} status updated.");
    }

    public function destroy(Request $request, Item $item, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('items.delete'), 403);

        if ($item->isReferenced()) {
            return back()->with('error', "Item {$item->sku} cannot be deleted because it has PAR target configurations.");
        }

        $sku = $item->sku;
        $item->delete();
        $logger->log('items', 'delete', "Deleted item {$sku}.");

        return redirect()->route('items.index')->with('success', "Item {$sku} deleted successfully.");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('items.view'), 403);

        $filename = 'items-catalog-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'SKU',
                'Name',
                'Category',
                'Unit',
                'Classification',
                'Barcode',
                'Min Stock',
                'Reorder Level',
                'Max Stock',
                'Status',
            ]);

            Item::query()
                ->with(['category', 'unit'])
                ->orderBy('sku')
                ->chunk(200, function ($rows) use ($handle): void {
                    foreach ($rows as $item) {
                        fputcsv($handle, [
                            $item->sku,
                            $item->name,
                            $item->category?->name,
                            $item->unit?->abbreviation,
                            $item->classification?->label(),
                            $item->barcode,
                            $item->min_stock_level,
                            $item->reorder_level,
                            $item->max_stock_level,
                            $item->is_active ? 'Active' : 'Inactive',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function importTemplate(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('items.create'), 403);

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'sku',
                'name',
                'description',
                'category_code',
                'unit_abbreviation',
                'classification',
                'barcode',
                'min_stock_level',
                'reorder_level',
                'max_stock_level',
                'is_active',
            ]);
            fputcsv($handle, [
                'ITM-00001',
                'Sample Item Name',
                'Optional description',
                'GEN',
                'PCS',
                'general_supplies',
                '',
                '10',
                '20',
                '100',
                '1',
            ]);
            fclose($handle);
        }, 'items-import-template.csv', ['Content-Type' => 'text/csv']);
    }
}
