<?php

namespace App\Services\Inventory;

/**
 * Default provider used until the inventory module is implemented.
 * Always reports stock data as unavailable (null) — never invents quantities.
 */
class UnavailableStockBalanceProvider implements StockBalanceProvider
{
    public function onHand(int $itemId, int $warehouseId): ?float
    {
        return null;
    }

    public function reserved(int $itemId, int $warehouseId): ?float
    {
        return null;
    }

    public function incoming(int $itemId, int $warehouseId): ?float
    {
        return null;
    }
}
