<?php

namespace App\Services;

use App\Enums\DemandStatus;
use App\Models\BranchDemand;
use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Branch demand lifecycle: draft → submitted.
 *
 * Demands carry no stock meaning — they are requirement documents that
 * later stages (allocation, picking, dispatch) will consume. Stage 5a
 * deliberately performs zero stock mutations.
 */
class BranchDemandService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly UnitConversionService $units,
    ) {}

    /**
     * Create a draft demand with manually entered lines.
     *
     * @param  array<string, mixed>  $data
     */
    public function createDraft(User $user, array $data): BranchDemand
    {
        return DB::transaction(function () use ($user, $data): BranchDemand {
            $demand = BranchDemand::create([
                'demand_number' => $this->nextDemandNumber(),
                'warehouse_id' => (int) $data['warehouse_id'],
                'demand_template_id' => $data['demand_template_id'] ?? null,
                'period' => $data['period'] ?? null,
                'status' => DemandStatus::Draft,
                'requested_by' => $user->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncLines($demand, $data['lines'] ?? []);

            $this->logger->log('branch_demands', 'create', "Created branch demand {$demand->demand_number}.", $demand);

            return $demand->fresh('items');
        });
    }

    /**
     * Edit a draft demand: header fields plus a full line replacement.
     * Submitted demands are immutable — future changes go through the
     * Stage 5b amendment/cancellation workflow.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(BranchDemand $demand, array $data): BranchDemand
    {
        $this->assertDraft($demand);

        return DB::transaction(function () use ($demand, $data): BranchDemand {
            $demand->update(collect($data)->only(['warehouse_id', 'demand_template_id', 'period', 'notes'])->all());

            if (array_key_exists('lines', $data)) {
                $demand->items()->delete();
                $this->syncLines($demand->fresh(), $data['lines']);
            }

            $this->logger->log('branch_demands', 'update', "Updated draft branch demand {$demand->demand_number}.", $demand);

            return $demand->fresh('items');
        });
    }

    /**
     * Submit a draft demand for allocation review. Requires at least
     * one line; stamps the submitting actor.
     */
    public function submit(BranchDemand $demand, User $user): BranchDemand
    {
        $this->assertDraft($demand);

        if (! $demand->items()->exists()) {
            throw ValidationException::withMessages(['status' => 'Cannot submit a demand without lines.']);
        }

        $demand->update([
            'status' => DemandStatus::Submitted,
            'submitted_by' => $user->id,
            'submitted_at' => now(),
        ]);

        $this->logger->log('branch_demands', 'submit', "Submitted branch demand {$demand->demand_number}.", $demand);

        return $demand->fresh();
    }

    /**
     * Delete a draft demand (soft delete). Submitted demands must be
     * handled by the future cancellation workflow.
     */
    public function deleteDraft(BranchDemand $demand): void
    {
        $this->assertDraft($demand);

        $number = $demand->demand_number;
        $demand->delete();

        $this->logger->log('branch_demands', 'delete', "Deleted draft branch demand {$number}.", $demand);
    }

    /**
     * Replace a demand's lines. The same item may legitimately appear
     * on multiple lines (different required dates or purposes), so no
     * uniqueness constraint is applied.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function syncLines(BranchDemand $demand, array $lines): void
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'A branch demand requires at least one line.']);
        }

        foreach ($lines as $index => $line) {
            $key = 'lines.'.$index;
            $attributes = $this->validateLine($line, $key);
            $attributes['branch_demand_id'] = $demand->id;

            $demand->items()->create($attributes);
        }
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function validateLine(array $line, string $key): array
    {
        if (empty($line['item_id'])) {
            throw ValidationException::withMessages([$key.'.item_id' => 'A demand line requires an item.']);
        }

        $item = Item::query()->active()->find($line['item_id']);

        if ($item === null) {
            throw ValidationException::withMessages([$key.'.item_id' => 'The selected item is invalid or inactive.']);
        }

        $quantity = $line['requested_quantity'] ?? $line['quantity'] ?? null;

        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            throw ValidationException::withMessages([$key.'.requested_quantity' => 'Requested quantity must be greater than zero.']);
        }

        $unitId = $line['unit_id'] ?? null;
        $unitId = $unitId !== null && $unitId !== '' ? (int) $unitId : (int) $item->unit_id;

        if (! Unit::query()->active()->whereKey($unitId)->exists()) {
            throw ValidationException::withMessages([$key.'.unit_id' => 'The selected unit is invalid or inactive.']);
        }

        try {
            $this->units->toBase($item, $unitId, '1');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([
                $key.'.unit_id' => $e->errors()['unit_id'][0] ?? 'The unit is not compatible with the item.',
            ]);
        }

        return [
            'item_id' => (int) $item->id,
            'unit_id' => $unitId,
            'requested_quantity' => $quantity,
            'required_date' => $line['required_date'] ?? null,
            'notes' => $line['notes'] ?? null,
        ];
    }

    private function assertDraft(BranchDemand $demand): void
    {
        if (! $demand->isEditable()) {
            throw ValidationException::withMessages([
                'status' => "Demand can only be modified while draft (current: {$demand->status->label()}).",
            ]);
        }
    }

    /**
     * Sequential DEM-NNNNN reference. Generated inside the creation
     * transaction with a row lock on the demands table, matching the
     * established PO/TI/tranfser numbering pattern.
     */
    public function nextDemandNumber(): string
    {
        $latest = BranchDemand::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'DEM-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }
}
