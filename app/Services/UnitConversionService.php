<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Unit;
use Illuminate\Validation\ValidationException;

/**
 * Converts transaction quantities into an item's stock-keeping (base)
 * unit using decimal-safe bcmath arithmetic.
 *
 * Conventions:
 *  - items.unit_id is the item's stock unit and MUST be a base unit
 *    (units.base_unit_id IS NULL).
 *  - units.conversion_factor = how many base units equal 1 of this unit
 *    ("1 CTN = 24 PCS").
 *  - items.purchase_conversion_factor = how many stock units equal 1
 *    purchase unit, applied when the transaction unit is the item's
 *    purchase_unit_id.
 *
 * All balances and ledger effects are stored in the item's stock unit.
 * Document lines keep their original transaction quantity + unit.
 */
class UnitConversionService
{
    private const MAX_CHAIN_DEPTH = 10;

    /**
     * Convert a transaction quantity to the item's stock unit.
     *
     * @return array{base_quantity: string, unit_id: int, factor: string}
     */
    public function toBase(Item $item, ?int $unitId, string|int|float $quantity): array
    {
        $item->loadMissing(['unit', 'purchaseUnit']);

        $stockUnitId = (int) $item->unit_id;
        $txnUnitId = $unitId === null ? $stockUnitId : (int) $unitId;

        if ($txnUnitId === $stockUnitId) {
            return [
                'base_quantity' => $this->round4((string) $quantity),
                'unit_id' => $txnUnitId,
                'factor' => '1',
            ];
        }

        // Shortcut: the item's configured purchase unit uses the item's
        // own conversion factor (already expressed in stock units).
        if ($item->purchase_unit_id !== null
            && $txnUnitId === (int) $item->purchase_unit_id
            && $item->purchase_conversion_factor !== null) {
            return [
                'base_quantity' => $this->round4(bcmul((string) $quantity, (string) $item->purchase_conversion_factor, 8)),
                'unit_id' => $txnUnitId,
                'factor' => (string) $item->purchase_conversion_factor,
            ];
        }

        $factor = $this->chainFactorToStockUnit($txnUnitId, $stockUnitId, $item);

        return [
            'base_quantity' => $this->round4(bcmul((string) $quantity, $factor, 8)),
            'unit_id' => $txnUnitId,
            'factor' => $factor,
        ];
    }

    /**
     * Product of conversion factors walking the units.base_unit_id chain
     * until the item's stock unit is reached.
     */
    private function chainFactorToStockUnit(int $unitId, int $stockUnitId, Item $item): string
    {
        $factor = '1';
        $current = $unitId;
        $visited = [$current => true];
        $stockDimension = $item->unit?->dimension;

        for ($depth = 0; $depth < self::MAX_CHAIN_DEPTH; $depth++) {
            if ($current === $stockUnitId) {
                return $factor;
            }

            /** @var Unit|null $unit */
            $unit = Unit::query()->find($current);

            if ($unit === null
                || $unit->base_unit_id === null
                || $unit->conversion_factor === null
                || ($stockDimension !== null && $unit->dimension !== $stockDimension)) {
                break;
            }

            $next = (int) $unit->base_unit_id;

            if (isset($visited[$next])) {
                break;
            }

            $visited[$next] = true;
            $factor = bcmul($factor, (string) $unit->conversion_factor, 8);
            $current = $next;
        }

        throw ValidationException::withMessages([
            'unit_id' => "Cannot convert transaction unit to the stock unit ({$item->unit?->abbreviation}) for item {$item->sku}.",
        ]);
    }

    /**
     * Round a non-negative decimal string to 4 places, half-up.
     */
    private function round4(string $value): string
    {
        $scaled = bcmul($value, '10000', 8);
        $rounded = bcadd($scaled, '0.5', 0);

        return bcdiv($rounded, '10000', 4);
    }
}
