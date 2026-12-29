<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_counters', function (Blueprint $table): void {
            $table->id();
            $table->string('counter_key', 50)->unique();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('branch_demand_allocations', function (Blueprint $table): void {
            $table->id();
            $table->string('allocation_number', 30)->unique();
            $table->foreignId('branch_demand_id')->constrained('branch_demands')->restrictOnDelete();
            $table->foreignId('branch_demand_item_id')->constrained('branch_demand_items')->restrictOnDelete();
            $table->foreignId('source_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->unsignedSmallInteger('revision')->default(1);
            $table->decimal('allocated_quantity', 16, 4);
            $table->decimal('reserved_quantity', 16, 4)->default(0);
            $table->decimal('picked_quantity', 16, 4)->default(0);
            $table->decimal('released_quantity', 16, 4)->default(0);
            $table->decimal('dispatched_quantity', 16, 4)->default(0);
            $table->string('status', 30)->default('draft')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_demand_item_id', 'source_warehouse_id', 'revision'], 'bda_item_wh_revision_unique');
            $table->index(['branch_demand_id', 'status']);
            $table->index(['source_warehouse_id', 'status']);
        });

        Schema::create('branch_demand_allocation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_demand_allocation_id')->constrained('branch_demand_allocations', indexName: 'bdal_alloc_fk')->cascadeOnDelete();
            $table->foreignId('stock_balance_id')->nullable()->constrained('stock_balances', indexName: 'bdal_balance_fk')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items', indexName: 'bdal_item_fk')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units', indexName: 'bdal_unit_fk')->restrictOnDelete();
            $table->foreignId('warehouse_bin_id')->nullable()->constrained('warehouse_bins', indexName: 'bdal_bin_fk')->nullOnDelete();
            $table->foreignId('inventory_batch_id')->nullable()->constrained('inventory_batches', indexName: 'bdal_batch_fk')->nullOnDelete();
            $table->decimal('allocated_quantity', 16, 4);
            $table->decimal('base_quantity', 16, 4);
            $table->decimal('reserved_quantity', 16, 4)->default(0);
            $table->decimal('released_quantity', 16, 4)->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();

            $table->index(['branch_demand_allocation_id', 'status'], 'bdal_alloc_status_idx');
            $table->index('stock_balance_id', 'bdal_balance_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_demand_allocation_lines');
        Schema::dropIfExists('branch_demand_allocations');
        Schema::dropIfExists('document_counters');
    }
};
