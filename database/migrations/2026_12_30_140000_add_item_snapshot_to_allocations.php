<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branch_demand_allocations', function (Blueprint $table): void {
            // Item snapshot at allocation time — demand items can be
            // re-pointed (amendment item change) or soft-deleted (line
            // removal), so the header must not rely on the live link.
            $table->foreignId('item_id')->nullable()->after('branch_demand_item_id')
                ->constrained('items', indexName: 'bda_item_fk')->nullOnDelete();
        });

        // Backfill from the demand line (including soft-deleted rows).
        DB::statement('
            UPDATE branch_demand_allocations a
            JOIN branch_demand_items i ON i.id = a.branch_demand_item_id
            SET a.item_id = i.item_id
        ');
    }

    public function down(): void
    {
        Schema::table('branch_demand_allocations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('item_id');
        });
    }
};
