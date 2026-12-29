<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_disputes', function (Blueprint $table): void {
            $table->id();
            $table->string('dispute_number')->unique();
            $table->foreignId('transfer_in_id')->constrained('transfer_ins')->restrictOnDelete();
            $table->foreignId('transfer_in_item_id')->constrained('transfer_in_items')->restrictOnDelete();
            $table->foreignId('warehouse_transfer_id')->nullable()->constrained('warehouse_transfers')->nullOnDelete();
            $table->foreignId('warehouse_transfer_item_id')->nullable()->constrained('warehouse_transfer_items')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('status', 30)->default('open')->index();
            $table->string('priority', 20)->default('normal')->index();
            $table->decimal('claimed_quantity', 16, 4)->default(0);
            $table->text('description');
            $table->foreignId('claimed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_type', 40)->nullable();
            $table->text('resolution_notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['warehouse_id', 'status']);
            $table->index(['transfer_in_id', 'transfer_in_item_id', 'type']);
        });

        Schema::create('stock_dispute_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_dispute_id')->constrained('stock_disputes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note');
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table): void {
            $table->id();
            $table->morphs('attachable');
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('stock_dispute_notes');
        Schema::dropIfExists('stock_disputes');
    }
};
