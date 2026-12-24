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
        Schema::create('procurement_teams', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->foreignId('team_lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('is_active');
        });

        Schema::create('procurement_team_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_team_id')->constrained('procurement_teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['procurement_team_id', 'user_id'], 'ptu_team_user_unique');
        });

        Schema::create('procurement_team_warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_team_id')->constrained('procurement_teams')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['procurement_team_id', 'warehouse_id'], 'ptw_team_warehouse_unique');
        });

        Schema::create('procurement_team_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_team_id')->constrained('procurement_teams')->cascadeOnDelete();
            $table->foreignId('item_category_id')->constrained('item_categories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['procurement_team_id', 'item_category_id'], 'ptc_team_category_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procurement_team_categories');
        Schema::dropIfExists('procurement_team_warehouses');
        Schema::dropIfExists('procurement_team_user');
        Schema::dropIfExists('procurement_teams');
    }
};
