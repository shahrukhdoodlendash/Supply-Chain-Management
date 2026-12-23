<?php

namespace App\Http\Controllers\MasterSetup;

use App\Http\Controllers\Controller;
use App\Models\ItemCategory;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ItemCategoryController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('item_categories.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');

        $categories = ItemCategory::query()
            ->with('parent')
            ->withCount('items')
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

        return view('master-setup.item-categories.index', compact('categories', 'search', 'status'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('item_categories.create'), 403);

        $parents = ItemCategory::query()->active()->orderBy('name')->pluck('name', 'id');

        return view('master-setup.item-categories.form', [
            'category' => new ItemCategory(['is_active' => true]),
            'parents' => $parents,
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('item_categories.create'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('item_categories', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'exists:item_categories,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active', true);

        $category = ItemCategory::create($validated);
        $logger->log('item_categories', 'create', "Created item category {$category->name} ({$category->code}).", $category);

        return redirect()->route('item-categories.index')->with('success', "Category {$category->name} created successfully.");
    }

    public function edit(Request $request, ItemCategory $itemCategory): View
    {
        abort_unless($request->user()->can('item_categories.edit'), 403);

        $parents = ItemCategory::query()
            ->active()
            ->where('id', '!=', $itemCategory->id)
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('master-setup.item-categories.form', [
            'category' => $itemCategory,
            'parents' => $parents,
        ]);
    }

    public function update(Request $request, ItemCategory $itemCategory, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('item_categories.edit'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('item_categories', 'code')->ignore($itemCategory->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'exists:item_categories,id', Rule::notIn([$itemCategory->id])],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');

        $itemCategory->update($validated);
        $logger->log('item_categories', 'update', "Updated item category {$itemCategory->name}.", $itemCategory);

        return redirect()->route('item-categories.index')->with('success', "Category {$itemCategory->name} updated successfully.");
    }

    public function destroy(Request $request, ItemCategory $itemCategory, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('item_categories.delete'), 403);

        if ($itemCategory->isReferenced()) {
            return back()->with('error', "Category {$itemCategory->name} cannot be deleted because it has items or child categories.");
        }

        $name = $itemCategory->name;
        $itemCategory->delete();
        $logger->log('item_categories', 'delete', "Deleted item category {$name}.");

        return redirect()->route('item-categories.index')->with('success', "Category {$name} deleted successfully.");
    }
}
