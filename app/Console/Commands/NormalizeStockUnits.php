<?php

namespace App\Console\Commands;

use App\Models\Item;
use App\Models\StockMovementItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off normalization utility for the unit-conversion remediation.
 *
 * Historical ledger lines were posted before unit normalization existed,
 * so the quantity that actually hit stock_balances IS the base quantity.
 * This command:
 *   1. Backfills stock_movement_items.base_quantity = quantity (signed)
 *      for rows written before the column existed. It never recomputes
 *      historical quantities through conversion factors — that would
 *      silently rewrite history if factors are configured later.
 *   2. Audits items whose stock unit is not a base unit, and ledger
 *      lines whose unit cannot resolve to the item stock unit.
 *
 * Safe to re-run; only touches NULL base_quantity rows.
 */
class NormalizeStockUnits extends Command
{
    protected $signature = 'inventory:normalize-units {--audit : Only report data issues, do not backfill}';

    protected $description = 'Backfill base_quantity on stock movement items and audit unit data integrity';

    public function handle(): int
    {
        $this->auditItems();
        $this->auditUnresolvableLines();

        if ($this->option('audit')) {
            return self::SUCCESS;
        }

        $updated = StockMovementItem::query()
            ->whereNull('base_quantity')
            ->update(['base_quantity' => DB::raw('quantity')]);

        $this->info("Backfilled base_quantity on {$updated} stock movement item(s).");

        return self::SUCCESS;
    }

    private function auditItems(): void
    {
        $invalid = Item::query()
            ->whereHas('unit', fn ($q) => $q->whereNotNull('base_unit_id'))
            ->get(['id', 'sku', 'name', 'unit_id']);

        if ($invalid->isEmpty()) {
            $this->info('Audit: all items use a base unit as their stock unit.');

            return;
        }

        $this->warn("Audit: {$invalid->count()} item(s) use a derived unit as stock unit — fix before relying on conversions:");
        $invalid->each(fn (Item $i) => $this->line("  - {$i->sku} ({$i->name}) unit_id={$i->unit_id}"));
    }

    private function auditUnresolvableLines(): void
    {
        $lines = StockMovementItem::query()
            ->whereNotNull('stock_movement_items.unit_id')
            ->where('stock_movement_items.unit_id', '!=', DB::raw('items.unit_id'))
            ->join('items', 'items.id', '=', 'stock_movement_items.item_id')
            ->whereHas('unit', fn ($q) => $q->whereNotNull('base_unit_id'))
            ->with('unit')
            ->get(['stock_movement_items.id', 'stock_movement_items.item_id', 'stock_movement_items.unit_id']);

        // Only flag lines whose unit is derived AND has no resolvable path
        // handled lazily — a full chain walk per line is expensive, so we
        // report derived-unit lines for manual review instead.
        if ($lines->isNotEmpty()) {
            $this->warn("Audit: {$lines->count()} ledger line(s) use a non-stock unit — verify conversion factors are configured:");
            $lines->take(20)->each(fn ($l) => $this->line("  - movement_item #{$l->id} item={$l->item_id} unit={$l->unit?->abbreviation}"));
        } else {
            $this->info('Audit: no ledger lines use non-stock units.');
        }
    }
}
