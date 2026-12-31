<?php

use App\Enums\GrnStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Models\GoodsReceipt;
use App\Models\InventoryBatch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ReceivingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
 * No RefreshDatabase/DatabaseMigrations trait on purpose: the test spawns
 * real PHP processes that confirm GRNs on separate DB connections, so the
 * fixtures must be committed. The schema is rebuilt with migrate:fresh
 * inside the test (and again in `finally`) instead of relying on a
 * per-test rollback transaction that child processes cannot see.
 */

it('confirms two GRNs sharing one batch concurrently without duplicates', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrent batch-resolution verification requires the MySQL test database.');
    }

    Artisan::call('migrate:fresh', ['--force' => true]);
    $this->seed(DatabaseSeeder::class);

    try {
        $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
        $warehouse = Warehouse::create([
            'code' => 'WH-RACE',
            'name' => 'Race Warehouse',
            'type' => 'central',
            'is_active' => true,
        ]);

        $item = Item::create([
            'sku' => 'RACE-'.uniqid(),
            'name' => 'Race Item',
            'category_id' => ItemCategory::first()->id,
            'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
            'classification' => 'general_supplies',
            'is_active' => true,
        ]);

        $grns = collect([1, 2])->map(function () use ($item, $warehouse, $admin): GoodsReceipt {
            $supplier = Supplier::create([
                'code' => 'SUP-RACE-'.uniqid(),
                'name' => 'Race Supplier',
                'type' => 'manufacturer',
                'is_active' => true,
            ]);

            $po = PurchaseOrder::create([
                'po_number' => 'PO-RACE-'.uniqid(),
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'order_date' => now()->toDateString(),
                'status' => PurchaseOrderStatus::Submitted,
                'subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0,
                'shipping_charges' => 0, 'other_charges' => 0, 'grand_total' => 0,
            ]);

            $poItem = PurchaseOrderItem::create([
                'purchase_order_id' => $po->id,
                'item_id' => $item->id,
                'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
                'quantity' => 10,
                'unit_price' => 10,
                'line_total' => 100,
            ]);

            return app(ReceivingService::class)->createDraft($po, [
                'warehouse_id' => $warehouse->id,
                'received_date' => now()->toDateString(),
            ], [
                $poItem->id => [
                    'received_quantity' => 10,
                    'batch_number' => 'RACE-BATCH-1',
                    'expires_at' => now()->addDays(300)->toDateString(),
                ],
            ], $admin);
        });

        // Two real OS processes confirm their GRN simultaneously against
        // the same (item, warehouse, batch_number) triple.
        $base = str_replace('\\', '/', base_path());
        $script = tempnam(sys_get_temp_dir(), 'grn-confirm-').'.php';
        file_put_contents($script, <<<PHP
            <?php
            require '{$base}/vendor/autoload.php';
            \$app = require '{$base}/bootstrap/app.php';
            \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            \$grn = App\Models\GoodsReceipt::findOrFail((int) \$argv[1]);
            \$user = App\Models\User::findOrFail((int) \$argv[2]);

            try {
                app(App\Services\ReceivingService::class)->confirm(\$grn, \$user);
                echo 'OK';
            } catch (Throwable \$e) {
                echo 'FAIL: '.\$e->getMessage();
            }
            PHP);

        $jobs = [];

        foreach ($grns as $grn) {
            $pipes = [];
            $process = proc_open(
                [PHP_BINARY, $script, (string) $grn->id, (string) $admin->id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );

            expect($process)->not->toBeFalse();
            fclose($pipes[0]);
            $jobs[] = [$process, $pipes];
        }

        $outputs = [];

        foreach ($jobs as [$process, $pipes]) {
            $outputs[] = trim((string) stream_get_contents($pipes[1]));
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        @unlink($script);

        expect($outputs)->each->toBe('OK');

        // Exactly one batch row, quantity accumulated from both receipts.
        $batch = InventoryBatch::where('item_id', $item->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('batch_number', 'RACE-BATCH-1')
            ->sole();

        expect((float) $batch->received_quantity)->toBe(20.0);
        expect($grns->every(fn (GoodsReceipt $g) => $g->fresh()->status !== GrnStatus::Draft))->toBeTrue();
        expect(StockMovement::where('type', StockMovementType::GoodsReceipt)->count())->toBe(2);
    } finally {
        Artisan::call('migrate:fresh', ['--force' => true]);
    }
});
