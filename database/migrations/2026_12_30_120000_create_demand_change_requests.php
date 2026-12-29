<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_demand_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('change_number', 30)->unique();
            $table->foreignId('branch_demand_id')->constrained('branch_demands')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('pending')->index();
            $table->json('original_payload');
            $table->json('proposed_payload')->nullable();
            $table->text('reason');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_demand_id', 'type', 'status'], 'bdcr_demand_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_demand_change_requests');
    }
};
