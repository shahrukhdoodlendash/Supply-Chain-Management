<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qc_checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('qc_checklist_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qc_checklist_template_id')->constrained('qc_checklist_templates', indexName: 'qcti_template_fk')->cascadeOnDelete();
            $table->text('question');
            $table->text('description')->nullable();
            $table->string('response_type', 30)->default('pass_fail');
            $table->boolean('is_required')->default(true);
            $table->text('acceptance_criteria')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('qc_checklist_template_id', 'qcti_template_index');
        });

        Schema::create('qc_checklist_template_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qc_checklist_template_id')->constrained('qc_checklist_templates', indexName: 'qcta_template_fk')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['qc_checklist_template_id', 'item_id'], 'qcta_template_item_unique');
        });

        Schema::create('qc_inspections', function (Blueprint $table) {
            $table->id();
            $table->string('inspection_number', 40)->unique();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('qc_checklist_template_id')->nullable()->constrained('qc_checklist_templates')->nullOnDelete();
            $table->json('template_snapshot')->nullable();
            $table->json('responses')->nullable();
            $table->date('inspection_date');
            $table->foreignId('inspector_id')->constrained('users')->restrictOnDelete();
            $table->decimal('inspected_quantity', 14, 3);
            $table->decimal('accepted_quantity', 14, 3)->default(0);
            $table->decimal('rejected_quantity', 14, 3)->default(0);
            $table->decimal('quarantined_quantity', 14, 3)->default(0);
            $table->string('result', 30)->default('pending');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'result']);
            $table->index(['goods_receipt_item_id', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_inspections');
        Schema::dropIfExists('qc_checklist_template_assignments');
        Schema::dropIfExists('qc_checklist_template_items');
        Schema::dropIfExists('qc_checklist_templates');
    }
};
