<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Audit first: duplicate (item_id, warehouse_id) pairs must be
        // resolved manually before this constraint can be applied.
        $duplicates = DB::table('item_par_targets')
            ->select('item_id', 'warehouse_id')
            ->groupBy('item_id', 'warehouse_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'item_par_targets contains duplicate (item_id, warehouse_id) rows: '
                .$duplicates->map(fn ($d) => "{$d->item_id}/{$d->warehouse_id}")->implode(', ')
            );
        }

        Schema::table('item_par_targets', function (Blueprint $table) {
            $table->unique(['item_id', 'warehouse_id'], 'ipt_item_warehouse_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('item_par_targets', function (Blueprint $table) {
            $table->dropUnique('ipt_item_warehouse_unique');
        });
    }
};
