<?php

namespace App\Services\Inventory;

/**
 * Integration interface for inventory stock data.
 *
 * The inventory module is not implemented yet. Until it is, the bound
 * implementation returns null for every value so the replenishment module
 * can clearly distinguish "stock data unavailable" from a real zero balance.
 */
interface StockBalanceProvider
{
    /**
     * On-hand quantity for an item at a warehouse, or null when inventory
     * data is not available.
     */
    public function onHand(int $itemId, int $warehouseId): ?float;

    /**
     * Reserved / committed quantity, or null when inventory data is not
     * available.
     */
    public function reserved(int $itemId, int $warehouseId): ?float;

    /**
     * Incoming quantity from confirmed supply (open POs, transfers), or null
     * when inventory data is not available.
     */
    public function incoming(int $itemId, int $warehouseId): ?float;
}
