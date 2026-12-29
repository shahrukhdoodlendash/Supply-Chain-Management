<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 3 tables were created while the MySQL connection defaulted to
 * MyISAM (the `engine` config fix landed mid-phase). MyISAM ignores
 * transactions, foreign keys and row locks — all of which the stock
 * ledger depends on. Convert every non-InnoDB table to InnoDB.
 *
 * Data is preserved (ENGINE conversion is a table rebuild). Databases
 * where tables are already InnoDB are skipped per-table.
 */
return new class extends Migration
{
    private const TABLES = [
        'goods_receipts',
        'goods_receipt_items',
        'inventory_batches',
        'item_barcodes',
        'putaways',
        'qc_checklist_templates',
        'qc_checklist_template_assignments',
        'qc_checklist_template_items',
        'qc_inspections',
        'stock_adjustments',
        'stock_adjustment_items',
        'stock_balances',
        'stock_counts',
        'stock_count_items',
        'stock_movements',
        'stock_movement_items',
        'supplier_replacements',
        'supplier_returns',
        'supplier_return_items',
        'warehouse_bins',
        'warehouse_racks',
        'warehouse_transfers',
        'warehouse_transfer_items',
        'warehouse_zones',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            $engine = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', $table)
                ->value('ENGINE');

            if ($engine && strtoupper($engine) !== 'INNODB') {
                DB::statement("ALTER TABLE `{$table}` ENGINE = InnoDB");
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: converting back to MyISAM would
        // silently disable transactions and foreign keys again.
    }
};
