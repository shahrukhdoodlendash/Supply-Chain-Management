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
        Schema::table('items', function (Blueprint $table) {
            $table->string('brand', 120)->nullable()->after('barcode');
            $table->enum('item_role', ['standalone', 'parent', 'variant', 'packaging'])->default('standalone')->after('brand');
            $table->foreignId('parent_item_id')->nullable()->constrained('items')->nullOnDelete()->after('item_role');
            $table->decimal('parent_unit_factor', 14, 6)->default(1)->after('parent_item_id');
            $table->foreignId('packaging_content_item_id')->nullable()->constrained('items')->nullOnDelete()->after('parent_unit_factor');
            $table->decimal('pack_break_quantity', 14, 6)->nullable()->after('packaging_content_item_id');
            $table->decimal('pack_size_quantity', 14, 3)->nullable()->after('pack_break_quantity');
            $table->foreignId('pack_size_unit_id')->nullable()->constrained('units')->nullOnDelete()->after('pack_size_quantity');
            $table->decimal('net_weight', 14, 3)->nullable()->after('pack_size_unit_id');
            $table->decimal('gross_weight', 14, 3)->nullable()->after('net_weight');
            $table->foreignId('weight_unit_id')->nullable()->constrained('units')->nullOnDelete()->after('gross_weight');
            $table->foreignId('purchase_unit_id')->nullable()->constrained('units')->nullOnDelete()->after('weight_unit_id');
            $table->decimal('purchase_conversion_factor', 14, 6)->nullable()->after('purchase_unit_id');
            $table->decimal('default_sale_price', 18, 4)->nullable()->after('purchase_conversion_factor');
            $table->enum('lifecycle_status', ['active', 'inactive', 'discontinued'])->default('active')->after('default_sale_price');

            $table->index('item_role');
            $table->index('brand');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['item_role']);
            $table->dropIndex(['brand']);
            $table->dropColumn([
                'brand',
                'item_role',
                'parent_item_id',
                'parent_unit_factor',
                'packaging_content_item_id',
                'pack_break_quantity',
                'pack_size_quantity',
                'pack_size_unit_id',
                'net_weight',
                'gross_weight',
                'weight_unit_id',
                'purchase_unit_id',
                'purchase_conversion_factor',
                'default_sale_price',
                'lifecycle_status',
            ]);
        });
    }
};
