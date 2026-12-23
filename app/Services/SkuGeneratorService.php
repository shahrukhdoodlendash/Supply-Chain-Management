<?php

namespace App\Services;

use App\Models\Item;

class SkuGeneratorService
{
    public function generate(?string $prefix = 'ITM'): string
    {
        $cleanPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix ?? 'ITM') ?: 'ITM');
        $lastId = (int) Item::withTrashed()->max('id');
        $nextNumber = $lastId + 1;

        do {
            $candidate = sprintf('%s-%05d', $cleanPrefix, $nextNumber);
            $exists = Item::withTrashed()->where('sku', $candidate)->exists();
            $nextNumber++;
        } while ($exists);

        return $candidate;
    }
}
