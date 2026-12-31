<?php

namespace App\Services;

use App\Enums\PickStrategy;
use App\Models\Item;
use App\Models\StockBalance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pick suggestions: recommends batches/bins to fulfil a required quantity.
 *
 * Rules: only on-hand stock counts; expired batches, inactive bins and
 * non-active batches are excluded; suggestions never exceed available
 * quantity and may split across multiple balances.
 */
class PickSuggestionService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function suggest(Item $item, int $warehouseId, float $requiredQuantity, PickStrategy $strategy): Collection
    {
        $rows = StockBalance::query()
            ->with(['bin.rack.zone', 'batch'])
            ->where('item_id', $item->id)
            ->where('warehouse_id', $warehouseId)
            ->where('on_hand_quantity', '>', 0)
            ->where('reserved_quantity', '<', DB::raw('on_hand_quantity'))
            ->get()
            ->filter(function (StockBalance $b): bool {
                if ($b->batch && ($b->batch->status !== 'active' || $b->batch->expiryDatePassed())) {
                    return false;
                }

                if ($b->bin_id !== null && (! $b->bin || ! $b->bin->is_active)) {
                    return false;
                }

                return $b->availableQuantity() > 0.0001;
            })
            ->values();

        $rows = match ($strategy) {
            PickStrategy::Fefo => $rows->sortBy(fn (StockBalance $b) => $b->batch?->expires_at?->toDateString() ?? '9999-12-31')->values(),
            PickStrategy::Fifo => $rows->sortBy(fn (StockBalance $b) => $b->batch?->created_at ?? $b->created_at)->values(),
            PickStrategy::Location => $rows->sortBy(fn (StockBalance $b) => $b->bin?->fullCode() ?? 'zzz')->values(),
        };

        $suggestions = collect();
        $remaining = $requiredQuantity;
        $totalAvailable = $rows->sum(fn (StockBalance $b) => $b->availableQuantity());

        foreach ($rows as $balance) {
            if ($remaining <= 0.0001) {
                break;
            }

            $take = min($remaining, $balance->availableQuantity());

            $suggestions->push([
                'balance' => $balance,
                'item' => $item,
                'warehouse_id' => $warehouseId,
                'batch' => $balance->batch,
                'bin' => $balance->bin,
                'available' => $balance->availableQuantity(),
                'suggested_quantity' => $take,
                'expires_at' => $balance->batch?->expires_at,
                'strategy' => $strategy,
            ]);

            $remaining -= $take;
        }

        return $suggestions->values();
    }

    /**
     * Whether expired stock exists for an item (for UI warnings).
     */
    public function hasExpiredStock(Item $item, int $warehouseId): bool
    {
        return StockBalance::query()
            ->where('item_id', $item->id)
            ->where('warehouse_id', $warehouseId)
            ->where('on_hand_quantity', '>', 0)
            ->whereHas('batch', fn ($q) => $q->whereNotNull('expires_at')->where('expires_at', '<', now()->toDateString()))
            ->exists();
    }
}
