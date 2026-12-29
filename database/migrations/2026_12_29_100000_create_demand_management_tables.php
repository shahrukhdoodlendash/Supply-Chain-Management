<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('demand_template_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('demand_template_id')->constrained('demand_templates')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('quantity', 16, 4);
            $table->date('required_date')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['demand_template_id', 'sort_order']);
        });

        Schema::create('branch_demands', function (Blueprint $table): void {
            $table->id();
            $table->string('demand_number', 30)->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('demand_template_id')->nullable()->constrained('demand_templates')->nullOnDelete();
            $table->string('period', 50)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['warehouse_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('branch_demand_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_demand_id')->constrained('branch_demands')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('requested_quantity', 16, 4);
            $table->date('required_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('branch_demand_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_demand_items');
        Schema::dropIfExists('branch_demands');
        Schema::dropIfExists('demand_template_items');
        Schema::dropIfExists('demand_templates');
    }
};
