<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\QcResponseType;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\QcChecklistTemplate;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QcTemplateController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('qc.view'), 403);

        $search = trim((string) $request->input('search', ''));

        $templates = QcChecklistTemplate::query()
            ->with(['category', 'checklistItems', 'itemAssignments.item'])
            ->withCount('checklistItems')
            ->when($search !== '', fn ($q) => $q->where(fn ($s) => $s->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('warehouse.qc.templates.index', [
            'templates' => $templates,
            'search' => $search,
            'status' => $request->input('status'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('qc_templates.manage'), 403);

        return view('warehouse.qc.templates.form', [
            'template' => new QcChecklistTemplate(['is_active' => true]),
            'categories' => ItemCategory::query()->orderBy('name')->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'responseTypes' => QcResponseType::options(),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('qc_templates.manage'), 403);

        $validated = $this->rules($request);

        $template = DB::transaction(function () use ($validated, $request): QcChecklistTemplate {
            $template = QcChecklistTemplate::create([
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'item_category_id' => $validated['item_category_id'] ?? null,
                'is_active' => $request->boolean('is_active', true),
                'created_by' => $request->user()->id,
            ]);

            $this->syncChecklist($template, $validated['checklist'] ?? []);
            $this->syncAssignments($template, $validated['item_ids'] ?? []);

            return $template;
        });

        $logger->log('qc_templates', 'create', "Created QC template {$template->code}.", $template);

        return redirect()->route('warehouse.qc.templates.index')->with('success', "QC template {$template->name} created.");
    }

    public function show(Request $request, QcChecklistTemplate $template): View
    {
        abort_unless($request->user()->can('qc.view'), 403);

        $template->load(['category', 'checklistItems', 'itemAssignments.item']);

        return view('warehouse.qc.templates.show', compact('template'));
    }

    public function edit(Request $request, QcChecklistTemplate $template): View
    {
        abort_unless($request->user()->can('qc_templates.manage'), 403);

        $template->load(['checklistItems', 'itemAssignments']);

        return view('warehouse.qc.templates.form', [
            'template' => $template,
            'categories' => ItemCategory::query()->orderBy('name')->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'responseTypes' => QcResponseType::options(),
            'assignedItemIds' => $template->itemAssignments->pluck('item_id')->all(),
        ]);
    }

    public function update(Request $request, QcChecklistTemplate $template, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('qc_templates.manage'), 403);

        $validated = $this->rules($request, $template->id);

        DB::transaction(function () use ($template, $validated, $request): void {
            $template->update([
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'item_category_id' => $validated['item_category_id'] ?? null,
                'is_active' => $request->boolean('is_active'),
            ]);

            $this->syncChecklist($template, $validated['checklist'] ?? []);
            $this->syncAssignments($template, $validated['item_ids'] ?? []);
        });

        $logger->log('qc_templates', 'update', "Updated QC template {$template->code}.", $template);

        return redirect()->route('warehouse.qc.templates.index')->with('success', "QC template {$template->name} updated.");
    }

    public function toggleStatus(Request $request, QcChecklistTemplate $template): RedirectResponse
    {
        abort_unless($request->user()->can('qc_templates.manage'), 403);

        $template->update(['is_active' => ! $template->is_active]);

        return back()->with('success', "Template {$template->name} ".($template->is_active ? 'activated' : 'deactivated').'.');
    }

    public function destroy(Request $request, QcChecklistTemplate $template, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('qc_templates.manage'), 403);

        if ($template->inspections()->exists()) {
            return back()->with('error', 'Cannot delete a template that has been used in inspections.');
        }

        $template->delete();
        $logger->log('qc_templates', 'delete', "Deleted QC template {$template->code}.", $template);

        return redirect()->route('warehouse.qc.templates.index')->with('success', 'Template deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('qc_checklist_templates', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'item_category_id' => ['nullable', 'exists:item_categories,id'],
            'is_active' => ['nullable', 'boolean'],
            'item_ids' => ['nullable', 'array'],
            'item_ids.*' => ['exists:items,id'],
            'checklist' => ['nullable', 'array'],
            'checklist.*.question' => ['required', 'string', 'max:500'],
            'checklist.*.description' => ['nullable', 'string', 'max:1000'],
            'checklist.*.response_type' => ['required', Rule::enum(QcResponseType::class)],
            'checklist.*.is_required' => ['nullable', 'boolean'],
            'checklist.*.acceptance_criteria' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncChecklist(QcChecklistTemplate $template, array $items): void
    {
        $template->checklistItems()->delete();

        foreach (array_values($items) as $i => $item) {
            if (empty($item['question'])) {
                continue;
            }

            $template->checklistItems()->create([
                'question' => $item['question'],
                'description' => $item['description'] ?? null,
                'response_type' => $item['response_type'] ?? QcResponseType::PassFail->value,
                'is_required' => ! empty($item['is_required']),
                'acceptance_criteria' => $item['acceptance_criteria'] ?? null,
                'sort_order' => $i,
            ]);
        }
    }

    /**
     * @param  array<int, int>  $itemIds
     */
    private function syncAssignments(QcChecklistTemplate $template, array $itemIds): void
    {
        $template->itemAssignments()->delete();

        foreach (array_unique($itemIds) as $itemId) {
            $template->itemAssignments()->create(['item_id' => $itemId]);
        }
    }
}
