<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * stock_balances unique index included nullable warehouse_bin_id /
 * inventory_batch_id columns. MySQL treats NULLs as distinct inside
 * unique indexes, so duplicate logical balances could be created under
 * concurrency (StockBalance::lockBalance() check-then-insert has no
 * NULL-safe backstop).
 *
 * Stored generated columns were considered but rejected: MySQL 5.7
 * forbids foreign keys on base columns of stored generated columns
 * (error 3192). Instead we add plain bin_key / batch_key columns that
 * StockBalance keeps in sync via a saving hook, backfill them here,
 * and rebuild the unique index on the non-nullable keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_balances', function (Blueprint $table) {
            $table->unsignedBigInteger('bin_key')->default(0)->after('inventory_batch_id');
            $table->unsignedBigInteger('batch_key')->default(0)->after('bin_key');
        });

        DB::statement('UPDATE stock_balances SET bin_key = COALESCE(warehouse_bin_id, 0), batch_key = COALESCE(inventory_batch_id, 0)');

        Schema::table('stock_balances', function (Blueprint $table) {
            // The old unique's leftmost item_id column backs the item_id FK;
            // give that FK its own index before dropping the unique.
            $table->index('item_id', 'sb_item_id_index');
            $table->dropUnique('sb_item_wh_bin_batch_unique');
            $table->unique(['item_id', 'warehouse_id', 'bin_key', 'batch_key'], 'sb_item_wh_bin_batch_unique');
        });
    }

    public function down(): void
    {
        Schema::table('stock_balances', function (Blueprint $table) {
            $table->dropUnique('sb_item_wh_bin_batch_unique');
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->dropColumn(['bin_key', 'batch_key']);
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->unique(['item_id', 'warehouse_id', 'warehouse_bin_id', 'inventory_batch_id'], 'sb_item_wh_bin_batch_unique');
            $table->dropIndex('sb_item_id_index');
        });
    }
};
