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
        Schema::table('transfer_in_items', function (Blueprint $table) {
            $table->text('expiry_exception_reason')->nullable()->after('discrepancy_note');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transfer_in_items', function (Blueprint $table) {
            $table->dropColumn('expiry_exception_reason');
        });
    }
};
