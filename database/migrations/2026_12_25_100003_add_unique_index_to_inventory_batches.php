<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One batch record per item + warehouse + batch number. This is what
     * lets Transfer In resolve an existing branch batch instead of
     * creating duplicates, and guarantees a batch number at one warehouse
     * can never collide with another warehouse's batch.
     */
    public function up(): void
    {
        $duplicates = DB::table('inventory_batches')
            ->select('item_id', 'warehouse_id', 'batch_number', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('item_id', 'warehouse_id', 'batch_number')
            ->having('aggregate', '>', 1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot add unique index to inventory_batches: '.
                $duplicates->count().' duplicate (item_id, warehouse_id, batch_number) groups exist. '.
                'Resolve the duplicate batch rows before migrating.'
            );
        }

        Schema::table('inventory_batches', function (Blueprint $table) {
            $table->unique(['item_id', 'warehouse_id', 'batch_number'], 'ib_item_wh_batch_unique');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_batches', function (Blueprint $table) {
            $table->dropUnique('ib_item_wh_batch_unique');
        });
    }
};
