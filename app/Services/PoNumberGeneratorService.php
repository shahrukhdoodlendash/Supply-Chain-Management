<?php

namespace App\Services;

use App\Models\PurchaseOrder;

class PoNumberGeneratorService
{
    /**
     * Generate the next sequential PO number, e.g. PO-00042.
     */
    public function generate(): string
    {
        $latest = PurchaseOrder::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'PO-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }
}
