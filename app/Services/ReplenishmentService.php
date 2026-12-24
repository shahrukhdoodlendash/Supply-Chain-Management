<?php

namespace App\Services;

use App\Enums\ReplenishmentPriority;
use App\Enums\ReplenishmentStatus;
use App\Models\ItemParTarget;
use App\Models\ProcurementTeam;
use App\Models\ReplenishmentSuggestion;
use App\Models\SupplierItem;
use App\Models\SupplierWarehouseCategory;
use App\Services\Inventory\StockBalanceProvider;

class ReplenishmentService
{
    public function __construct(private readonly StockBalanceProvider $stock) {}

    /**
     * Rebuild pending replenishment suggestions from active PAR targets.
     * Existing converted/dismissed suggestions are preserved untouched;
     * pending rows are recomputed in place so (item, warehouse) stays unique.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function refresh(): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        ItemParTarget::query()
            ->active()
            ->with(['item.category', 'warehouse'])
            ->chunkById(200, function ($targets) use (&$created, &$updated, &$skipped): void {
                foreach ($targets as $target) {
                    $existing = ReplenishmentSuggestion::query()
                        ->where('item_id', $target->item_id)
                        ->where('warehouse_id', $target->warehouse_id)
                        ->first();

                    if ($existing && $existing->status !== ReplenishmentStatus::Pending) {
                        $skipped++;

                        continue;
                    }

                    $calculation = $this->calculate($target);

                    $attributes = [
                        'par_target_id' => $target->id,
                        'par_target' => $target->par_target,
                        'min_quantity' => $target->min_quantity,
                        'reorder_threshold' => $target->reorder_threshold,
                        'on_hand_quantity' => $calculation['on_hand'],
                        'reserved_quantity' => $calculation['reserved'],
                        'incoming_quantity' => $calculation['incoming'],
                        'projected_quantity' => $calculation['projected'],
                        'suggested_quantity' => $calculation['suggested'],
                        'adjusted_quantity' => null,
                        'priority' => $calculation['priority'],
                        'procurement_team_id' => $this->resolveTeamId($target->warehouse_id, $target->item?->category_id),
                        'preferred_supplier_id' => $this->resolvePreferredSupplierId($target->item_id, $target->warehouse_id, $target->item?->category_id),
                        'status' => ReplenishmentStatus::Pending,
                    ];

                    if ($existing) {
                        $existing->update($attributes);
                        $updated++;
                    } else {
                        ReplenishmentSuggestion::create($attributes + [
                            'item_id' => $target->item_id,
                            'warehouse_id' => $target->warehouse_id,
                            'created_by' => auth()->id(),
                        ]);
                        $created++;
                    }
                }
            });

        return compact('created', 'updated', 'skipped');
    }

    /**
     * Suggested calculation foundation:
     *   Available  = On-hand - Reserved        (null when stock data unavailable)
     *   Projected  = Available + Incoming
     *   Suggested  = max(0, PAR Target - Projected)
     *
     * @return array{on_hand: float|null, reserved: float|null, incoming: float|null, projected: float|null, suggested: float|null, priority: ReplenishmentPriority|null}
     */
    public function calculate(ItemParTarget $target): array
    {
        $onHand = $this->stock->onHand($target->item_id, $target->warehouse_id);
        $reserved = $this->stock->reserved($target->item_id, $target->warehouse_id);
        $incoming = $this->stock->incoming($target->item_id, $target->warehouse_id);

        if ($onHand === null) {
            return [
                'on_hand' => null,
                'reserved' => null,
                'incoming' => null,
                'projected' => null,
                'suggested' => null,
                'priority' => null,
            ];
        }

        $available = max(0.0, $onHand - ($reserved ?? 0.0));
        $projected = $available + ($incoming ?? 0.0);
        $par = (float) $target->par_target;
        $suggested = max(0.0, $par - $projected);

        $priority = $this->resolvePriority($projected, (float) $target->min_quantity, (float) $target->reorder_threshold, $par);

        return [
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'incoming' => $incoming,
            'projected' => round($projected, 3),
            'suggested' => round($suggested, 3),
            'priority' => $priority,
        ];
    }

    /**
     * Priority reflects how far projected stock sits below planning thresholds.
     */
    private function resolvePriority(float $projected, float $min, float $reorder, float $par): ReplenishmentPriority
    {
        if ($projected <= $min) {
            return ReplenishmentPriority::Critical;
        }

        if ($projected <= $reorder) {
            return ReplenishmentPriority::High;
        }

        if ($projected < $par) {
            return ReplenishmentPriority::Normal;
        }

        return ReplenishmentPriority::Low;
    }

    /**
     * First active team assigned to the warehouse, falling back to category scope.
     */
    private function resolveTeamId(int $warehouseId, ?int $categoryId): ?int
    {
        $team = ProcurementTeam::query()
            ->active()
            ->whereHas('warehouses', fn ($q) => $q->where('warehouses.id', $warehouseId))
            ->orderBy('name')
            ->first();

        if ($team) {
            return $team->id;
        }

        if ($categoryId) {
            return ProcurementTeam::query()
                ->active()
                ->whereHas('categories', fn ($q) => $q->where('item_categories.id', $categoryId))
                ->orderBy('name')
                ->value('id');
        }

        return null;
    }

    /**
     * Preferred supplier for the item at this warehouse/category, when sourcing exists.
     */
    private function resolvePreferredSupplierId(int $itemId, int $warehouseId, ?int $categoryId): ?int
    {
        $supplierItem = SupplierItem::query()
            ->active()
            ->where('item_id', $itemId)
            ->whereHas('supplier', fn ($q) => $q->where('is_active', true))
            ->orderByDesc('is_preferred')
            ->orderBy('lead_time_days')
            ->first();

        if (! $supplierItem) {
            return null;
        }

        $eligible = SupplierWarehouseCategory::query()
            ->active()
            ->where('supplier_id', $supplierItem->supplier_id)
            ->where(function ($q) use ($warehouseId, $categoryId): void {
                $q->where(function ($sub) use ($warehouseId): void {
                    $sub->whereNull('warehouse_id')->orWhere('warehouse_id', $warehouseId);
                })->where(function ($sub) use ($categoryId): void {
                    $sub->whereNull('item_category_id')
                        ->when($categoryId, fn ($s) => $s->orWhere('item_category_id', $categoryId));
                });
            })
            ->exists();

        return $eligible ? $supplierItem->supplier_id : null;
    }
}
