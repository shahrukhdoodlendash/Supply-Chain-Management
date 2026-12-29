<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_ins', function (Blueprint $table) {
            $table->id();
            $table->string('ti_number', 30)->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('warehouse_transfer_id')->nullable()->constrained('warehouse_transfers')->nullOnDelete();
            $table->foreignId('source_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->date('ti_date');
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->string('invoice_number', 80)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['warehouse_id', 'status']);
            $table->index(['warehouse_transfer_id', 'status']);
        });

        Schema::create('transfer_in_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_in_id')->constrained('transfer_ins')->cascadeOnDelete();
            $table->foreignId('warehouse_transfer_item_id')->nullable()->constrained('warehouse_transfer_items')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('received_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('bin_id')->nullable()->constrained('warehouse_bins')->nullOnDelete();
            $table->string('batch_number', 80)->nullable();
            $table->date('manufactured_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->decimal('expected_quantity', 16, 4)->default(0);
            $table->decimal('physical_quantity', 16, 4)->default(0);
            $table->decimal('accepted_quantity', 16, 4)->default(0);
            $table->decimal('damaged_quantity', 16, 4)->default(0);
            $table->decimal('rejected_quantity', 16, 4)->default(0);
            $table->decimal('missing_quantity', 16, 4)->default(0);
            $table->text('discrepancy_note')->nullable();
            $table->boolean('over_received')->default(false);
            $table->text('over_receive_reason')->nullable();
            $table->timestamp('ledger_posted_at')->nullable();
            $table->timestamps();

            $table->unique(['transfer_in_id', 'warehouse_transfer_item_id'], 'tii_ti_wti_unique');
            $table->index(['item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_in_items');
        Schema::dropIfExists('transfer_ins');
    }
};
