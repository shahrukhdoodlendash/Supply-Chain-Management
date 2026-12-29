<?php

namespace App\Services;

use App\Models\DemandTemplate;
use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Demand template CRUD. Templates are organization-wide reusable
 * demand presets; lines are validated against item/unit conversion
 * rules but carry no stock meaning.
 */
class DemandTemplateService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly UnitConversionService $units,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): DemandTemplate
    {
        return DB::transaction(function () use ($data, $user): DemandTemplate {
            $template = DemandTemplate::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'created_by' => $user->id,
            ]);

            $this->syncItems($template, $data['items'] ?? []);

            $this->logger->log('demand_templates', 'create', "Created demand template {$template->name}.", $template);

            return $template->fresh('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DemandTemplate $template, array $data): DemandTemplate
    {
        return DB::transaction(function () use ($template, $data): DemandTemplate {
            $template->update(collect($data)->only(['name', 'description', 'is_active'])->all());

            if (array_key_exists('items', $data)) {
                $template->items()->delete();
                $this->syncItems($template->fresh(), $data['items']);
            }

            $this->logger->log('demand_templates', 'update', "Updated demand template {$template->name}.", $template);

            return $template->fresh('items');
        });
    }

    public function toggleActive(DemandTemplate $template): DemandTemplate
    {
        $template->update(['is_active' => ! $template->is_active]);

        $this->logger->log(
            'demand_templates',
            'status_change',
            ($template->is_active ? 'Activated' : 'Deactivated')." demand template {$template->name}.",
            $template,
        );

        return $template;
    }

    public function delete(DemandTemplate $template): void
    {
        $name = $template->name;
        $template->delete();

        $this->logger->log('demand_templates', 'delete', "Deleted demand template {$name}.", $template);
    }

    /**
     * Replace a template's lines. Every line must reference an active
     * item and a unit convertible to that item's stock unit.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItems(DemandTemplate $template, array $items): void
    {
        foreach ($items as $index => $line) {
            $key = 'items.'.$index;
            $attributes = $this->validateLine($line, $key);
            $attributes['demand_template_id'] = $template->id;

            $template->items()->create($attributes);
        }
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function validateLine(array $line, string $key): array
    {
        if (empty($line['item_id'])) {
            throw ValidationException::withMessages([$key.'.item_id' => 'A template line requires an item.']);
        }

        $item = Item::query()->active()->find($line['item_id']);

        if ($item === null) {
            throw ValidationException::withMessages([$key.'.item_id' => 'The selected item is invalid or inactive.']);
        }

        $quantity = $line['quantity'] ?? null;

        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            throw ValidationException::withMessages([$key.'.quantity' => 'Quantity must be greater than zero.']);
        }

        $unitId = $line['unit_id'] ?? (int) $item->unit_id;

        if (! Unit::query()->whereKey($unitId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([$key.'.unit_id' => 'The selected unit is invalid or inactive.']);
        }

        try {
            $this->units->toBase($item, (int) $unitId, '1');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([
                $key.'.unit_id' => $e->errors()['unit_id'][0] ?? 'The unit is not compatible with the item.',
            ]);
        }

        return [
            'item_id' => (int) $item->id,
            'unit_id' => (int) $unitId,
            'quantity' => $quantity,
            'required_date' => $line['required_date'] ?? null,
            'sort_order' => (int) ($line['sort_order'] ?? 0),
        ];
    }
}
