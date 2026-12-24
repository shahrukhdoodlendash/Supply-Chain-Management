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
        Schema::create('replenishment_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('par_target_id')->nullable()->constrained('item_par_targets')->nullOnDelete();
            $table->foreignId('procurement_team_id')->nullable()->constrained('procurement_teams')->nullOnDelete();
            $table->foreignId('preferred_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->decimal('par_target', 14, 3)->nullable();
            $table->decimal('min_quantity', 14, 3)->nullable();
            $table->decimal('reorder_threshold', 14, 3)->nullable();
            $table->decimal('on_hand_quantity', 14, 3)->nullable();
            $table->decimal('reserved_quantity', 14, 3)->nullable();
            $table->decimal('incoming_quantity', 14, 3)->nullable();
            $table->decimal('projected_quantity', 14, 3)->nullable();
            $table->decimal('suggested_quantity', 14, 3)->nullable();
            $table->string('priority', 20)->nullable();
            $table->string('status', 20)->default('pending');
            $table->decimal('adjusted_quantity', 14, 3)->nullable();
            $table->text('dismiss_reason')->nullable();
            $table->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dismissed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['item_id', 'warehouse_id']);
            $table->index(['status', 'priority']);
            $table->index('warehouse_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('replenishment_suggestions');
    }
};
