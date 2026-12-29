<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stock_movement_items', function (Blueprint $table) {
            $table->decimal('quantity', 16, 4)->change();
            $table->decimal('base_quantity', 16, 4)->nullable()->after('quantity');
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->decimal('on_hand_quantity', 16, 4)->default(0)->change();
            $table->decimal('reserved_quantity', 16, 4)->default(0)->change();
            $table->decimal('qc_hold_quantity', 16, 4)->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movement_items', function (Blueprint $table) {
            $table->dropColumn('base_quantity');
            $table->decimal('quantity', 14, 3)->change();
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->decimal('on_hand_quantity', 14, 3)->default(0)->change();
            $table->decimal('reserved_quantity', 14, 3)->default(0)->change();
            $table->decimal('qc_hold_quantity', 14, 3)->default(0)->change();
        });
    }
};
