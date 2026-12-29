<?php

namespace App\Services;

use App\Models\DocumentCounter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Transaction-safe document numbering backed by the document_counters
 * table. The counter row is locked with lockForUpdate() and incremented
 * inside the caller's transaction, so concurrent creators serialize on
 * the counter row and never receive duplicate numbers.
 *
 * Used for new Stage 5b+ document types (AL-, CR-, ...). Existing
 * DEM/PO/TI/SO numbering is intentionally untouched.
 */
class DocumentNumberService
{
    /**
     * Reserve the next number for a counter key, e.g.
     * next('allocation', 'AL') → "AL-00001".
     *
     * Must be called inside a DB::transaction — the row lock is held
     * until commit.
     */
    public function next(string $counterKey, string $prefix, int $padLength = 5): string
    {
        // The counter row may not exist yet on first use; creation races
        // are resolved by the unique index — retry once after the
        // competing transaction commits.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                return DB::transaction(function () use ($counterKey, $prefix, $padLength): string {
                    $counter = DocumentCounter::query()
                        ->where('counter_key', $counterKey)
                        ->lockForUpdate()
                        ->first();

                    if ($counter === null) {
                        $counter = DocumentCounter::create([
                            'counter_key' => $counterKey,
                            'last_number' => 0,
                        ]);
                    }

                    $counter->increment('last_number');

                    return $prefix.'-'.str_pad((string) $counter->last_number, $padLength, '0', STR_PAD_LEFT);
                });
            } catch (QueryException $e) {
                if ($attempt === 1) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException("Unable to allocate document number for '{$counterKey}'.");
    }
}
