<?php

namespace App\Http\Controllers\BranchOps;

use App\Http\Controllers\Controller;
use App\Models\DemandTemplate;
use App\Models\Item;
use App\Models\Unit;
use App\Services\DemandTemplateService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Demand templates — organization-wide reusable demand presets.
 * No warehouse scoping: templates are not branch-bound.
 */
class DemandTemplateController extends Controller
{
    public function __construct(private readonly DemandTemplateService $templates) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('demand_templates.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');

        $templates = DemandTemplate::query()
            ->withCount('items')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('branch-ops.demand-templates.index', compact('templates', 'search', 'status'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('demand_templates.create'), 403);

        return view('branch-ops.demand-templates.form', [
            'template' => new DemandTemplate(['is_active' => true]),
            'items' => $this->itemOptions(),
            'units' => $this->unitOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('demand_templates.create'), 403);

        $validated = $this->validateTemplate($request);
        $template = $this->templates->create($validated, $request->user());

        return redirect()->route('demand-templates.edit', $template)
            ->with('success', "Demand template {$template->name} created.");
    }

    public function edit(Request $request, DemandTemplate $demandTemplate): View
    {
        abort_unless($request->user()->can('demand_templates.edit'), 403);

        $demandTemplate->load(['items.item', 'items.unit']);

        return view('branch-ops.demand-templates.form', [
            'template' => $demandTemplate,
            'items' => $this->itemOptions(),
            'units' => $this->unitOptions(),
        ]);
    }

    public function update(Request $request, DemandTemplate $demandTemplate): RedirectResponse
    {
        abort_unless($request->user()->can('demand_templates.edit'), 403);

        $validated = $this->validateTemplate($request, $demandTemplate);
        $this->templates->update($demandTemplate, $validated);

        return redirect()->route('demand-templates.edit', $demandTemplate)
            ->with('success', "Demand template {$demandTemplate->name} updated.");
    }

    public function toggleStatus(Request $request, DemandTemplate $demandTemplate): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('demand_templates.edit'), 403);

        $template = $this->templates->toggleActive($demandTemplate);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $template->is_active, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Template {$template->name} ".($template->is_active ? 'activated' : 'deactivated').'.');
    }

    public function destroy(Request $request, DemandTemplate $demandTemplate): RedirectResponse
    {
        abort_unless($request->user()->can('demand_templates.delete'), 403);

        $this->templates->delete($demandTemplate);

        return redirect()->route('demand-templates.index')
            ->with('success', "Demand template {$demandTemplate->name} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTemplate(Request $request, ?DemandTemplate $template = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('demand_templates', 'name')->ignore($template?->id)->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array'],
            'items.*.item_id' => ['nullable', 'integer', 'exists:items,id'],
            'items.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0'],
            'items.*.required_date' => ['nullable', 'date'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    /**
     * @return Collection<int, Item>
     */
    private function itemOptions(): Collection
    {
        return Item::query()->active()->orderBy('sku')
            ->get(['id', 'sku', 'name', 'unit_id']);
    }

    /**
     * @return Collection<int, Unit>
     */
    private function unitOptions(): Collection
    {
        return Unit::query()->active()->orderBy('name')
            ->get(['id', 'name', 'abbreviation']);
    }
}
