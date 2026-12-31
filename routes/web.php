<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BranchOps\AllocationController;
use App\Http\Controllers\BranchOps\AttachmentController;
use App\Http\Controllers\BranchOps\BranchController;
use App\Http\Controllers\BranchOps\BranchDemandController;
use App\Http\Controllers\BranchOps\DemandChangeController;
use App\Http\Controllers\BranchOps\DemandTemplateController;
use App\Http\Controllers\BranchOps\StockDisputeController;
use App\Http\Controllers\BranchOps\TransferInController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterSetup\CityController;
use App\Http\Controllers\MasterSetup\CurrencyController;
use App\Http\Controllers\MasterSetup\ItemCategoryController;
use App\Http\Controllers\MasterSetup\ItemController;
use App\Http\Controllers\MasterSetup\ParTargetController;
use App\Http\Controllers\MasterSetup\UnitController;
use App\Http\Controllers\MasterSetup\WarehouseController;
use App\Http\Controllers\Procurement\ProcurementTeamController;
use App\Http\Controllers\Procurement\PurchaseOrderController;
use App\Http\Controllers\Procurement\ReplenishmentController;
use App\Http\Controllers\Procurement\SupplierAssignmentController;
use App\Http\Controllers\Procurement\SupplierController;
use App\Http\Controllers\Procurement\SupplierItemController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Settings\PermissionController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\SiteSettingController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\WarehouseOps\BarcodeController;
use App\Http\Controllers\WarehouseOps\BatchController;
use App\Http\Controllers\WarehouseOps\ExpiredStockReportController;
use App\Http\Controllers\WarehouseOps\GrnController;
use App\Http\Controllers\WarehouseOps\LabelController;
use App\Http\Controllers\WarehouseOps\LocationController;
use App\Http\Controllers\WarehouseOps\PickSuggestionController;
use App\Http\Controllers\WarehouseOps\PutawayController;
use App\Http\Controllers\WarehouseOps\QcInspectionController;
use App\Http\Controllers\WarehouseOps\QcTemplateController;
use App\Http\Controllers\WarehouseOps\StockAdjustmentController;
use App\Http\Controllers\WarehouseOps\StockController;
use App\Http\Controllers\WarehouseOps\StockCountController;
use App\Http\Controllers\WarehouseOps\SupplierReturnController;
use App\Http\Controllers\WarehouseOps\TransferController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/impersonation/leave', [UserController::class, 'leaveImpersonation'])->name('impersonation.leave');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Authenticated user profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Master Setup
    Route::prefix('master-setup')->group(function (): void {
        Route::patch('currencies/{currency}/set-default', [CurrencyController::class, 'setDefault'])->name('currencies.set-default');
        Route::patch('currencies/{currency}/toggle-status', [CurrencyController::class, 'toggleStatus'])->name('currencies.toggle-status');
        Route::resource('currencies', CurrencyController::class);

        Route::patch('units/{unit}/toggle-status', [UnitController::class, 'toggleStatus'])->name('units.toggle-status');
        Route::resource('units', UnitController::class);

        Route::resource('item-categories', ItemCategoryController::class)->except(['show']);

        Route::get('items/export', [ItemController::class, 'exportCsv'])->name('items.export');
        Route::get('items/import-template', [ItemController::class, 'importTemplate'])->name('items.import-template');
        Route::patch('items/{item}/toggle-status', [ItemController::class, 'toggleStatus'])->name('items.toggle-status');
        Route::resource('items', ItemController::class);

        Route::patch('par-targets/{par_target}/toggle-status', [ParTargetController::class, 'toggleStatus'])->name('par-targets.toggle-status');
        Route::resource('par-targets', ParTargetController::class);

        Route::patch('warehouses/{warehouse}/toggle-status', [WarehouseController::class, 'toggleStatus'])->name('warehouses.toggle-status');
        Route::resource('warehouses', WarehouseController::class);

        Route::patch('cities/{city}/toggle-status', [CityController::class, 'toggleStatus'])->name('cities.toggle-status');
        Route::resource('cities', CityController::class);
    });

    // Procurement
    Route::prefix('procurement')->name('procurement.')->group(function (): void {
        Route::get('replenishment', [ReplenishmentController::class, 'index'])->name('replenishment.index');
        Route::post('replenishment/refresh', [ReplenishmentController::class, 'refresh'])->name('replenishment.refresh');
        Route::post('replenishment/draft-po', [ReplenishmentController::class, 'createDraftPo'])->name('replenishment.draft-po');
        Route::patch('replenishment/{suggestion}', [ReplenishmentController::class, 'update'])->name('replenishment.update');
        Route::post('replenishment/{suggestion}/dismiss', [ReplenishmentController::class, 'dismiss'])->name('replenishment.dismiss');
        Route::post('replenishment/{suggestion}/restore', [ReplenishmentController::class, 'restore'])->name('replenishment.restore');

        Route::patch('procurement-teams/{procurement_team}/toggle-status', [ProcurementTeamController::class, 'toggleStatus'])->name('procurement-teams.toggle-status');
        Route::resource('procurement-teams', ProcurementTeamController::class)->parameters(['procurement-teams' => 'procurement_team']);

        Route::patch('suppliers/{supplier}/toggle-status', [SupplierController::class, 'toggleStatus'])->name('suppliers.toggle-status');
        Route::post('suppliers/{supplier}/assignments', [SupplierAssignmentController::class, 'store'])->name('suppliers.assignments.store');
        Route::patch('suppliers/{supplier}/assignments/{assignment}', [SupplierAssignmentController::class, 'update'])->name('suppliers.assignments.update');
        Route::delete('suppliers/{supplier}/assignments/{assignment}', [SupplierAssignmentController::class, 'destroy'])->name('suppliers.assignments.destroy');
        Route::post('suppliers/{supplier}/items', [SupplierItemController::class, 'store'])->name('suppliers.items.store');
        Route::patch('suppliers/{supplier}/items/{supplier_item}', [SupplierItemController::class, 'update'])->name('suppliers.items.update');
        Route::delete('suppliers/{supplier}/items/{supplier_item}', [SupplierItemController::class, 'destroy'])->name('suppliers.items.destroy');
        Route::resource('suppliers', SupplierController::class);

        Route::get('purchase-orders/drafts', [PurchaseOrderController::class, 'index'])->name('purchase-orders.drafts');
        Route::post('purchase-orders/{purchase_order}/duplicate', [PurchaseOrderController::class, 'duplicate'])->name('purchase-orders.duplicate');
        Route::post('purchase-orders/{purchase_order}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
        Route::resource('purchase-orders', PurchaseOrderController::class)->parameters(['purchase-orders' => 'purchase_order']);
    });

    // Warehouse Operations
    Route::prefix('warehouse')->name('warehouse.')->group(function (): void {
        // Zones, Racks & Bins
        Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
        Route::get('locations/zones/create', [LocationController::class, 'createZone'])->name('locations.zones.create');
        Route::post('locations/zones', [LocationController::class, 'storeZone'])->name('locations.zones.store');
        Route::get('locations/zones/{zone}/edit', [LocationController::class, 'editZone'])->name('locations.zones.edit');
        Route::put('locations/zones/{zone}', [LocationController::class, 'updateZone'])->name('locations.zones.update');
        Route::delete('locations/zones/{zone}', [LocationController::class, 'destroyZone'])->name('locations.zones.destroy');
        Route::patch('locations/zones/{zone}/toggle', [LocationController::class, 'toggleZone'])->name('locations.zones.toggle');
        Route::get('locations/zones/{zone}/racks/create', [LocationController::class, 'createRack'])->name('locations.racks.create');
        Route::post('locations/zones/{zone}/racks', [LocationController::class, 'storeRack'])->name('locations.racks.store');
        Route::get('locations/racks/{rack}/edit', [LocationController::class, 'editRack'])->name('locations.racks.edit');
        Route::put('locations/racks/{rack}', [LocationController::class, 'updateRack'])->name('locations.racks.update');
        Route::delete('locations/racks/{rack}', [LocationController::class, 'destroyRack'])->name('locations.racks.destroy');
        Route::get('locations/racks/{rack}/bins/create', [LocationController::class, 'createBin'])->name('locations.bins.create');
        Route::post('locations/racks/{rack}/bins', [LocationController::class, 'storeBin'])->name('locations.bins.store');
        Route::get('locations/bins/{bin}/edit', [LocationController::class, 'editBin'])->name('locations.bins.edit');
        Route::put('locations/bins/{bin}', [LocationController::class, 'updateBin'])->name('locations.bins.update');
        Route::delete('locations/bins/{bin}', [LocationController::class, 'destroyBin'])->name('locations.bins.destroy');
        Route::get('locations/api/zones/{zone}/racks', [LocationController::class, 'racksForZone'])->name('locations.api.racks');
        Route::get('locations/api/racks/{rack}/bins', [LocationController::class, 'binsForRack'])->name('locations.api.bins');

        // GRN / Receiving
        Route::get('grn', [GrnController::class, 'index'])->name('grn.index');
        Route::get('grn/create', [GrnController::class, 'create'])->name('grn.create');
        Route::post('grn', [GrnController::class, 'store'])->name('grn.store');
        Route::get('grn/{grn}', [GrnController::class, 'show'])->name('grn.show');
        Route::get('grn/{grn}/edit', [GrnController::class, 'edit'])->name('grn.edit');
        Route::put('grn/{grn}', [GrnController::class, 'update'])->name('grn.update');
        Route::post('grn/{grn}/confirm', [GrnController::class, 'confirm'])->name('grn.confirm');
        Route::post('grn/{grn}/cancel', [GrnController::class, 'cancel'])->name('grn.cancel');
        Route::delete('grn/{grn}', [GrnController::class, 'destroy'])->name('grn.destroy');

        // QC
        Route::get('qc', [QcInspectionController::class, 'index'])->name('qc.index');
        Route::get('qc/receipt-items/{receiptItem}/inspect', [QcInspectionController::class, 'create'])->name('qc.create');
        Route::post('qc/receipt-items/{receiptItem}/inspect', [QcInspectionController::class, 'store'])->name('qc.store');
        Route::get('qc/inspections/{inspection}', [QcInspectionController::class, 'show'])->name('qc.show');
        Route::get('qc/receipt-items/{receiptItem}/history', [QcInspectionController::class, 'history'])->name('qc.history');
        Route::get('qc-templates', [QcTemplateController::class, 'index'])->name('qc.templates.index');
        Route::get('qc-templates/create', [QcTemplateController::class, 'create'])->name('qc.templates.create');
        Route::post('qc-templates', [QcTemplateController::class, 'store'])->name('qc.templates.store');
        Route::get('qc-templates/{template}', [QcTemplateController::class, 'show'])->name('qc.templates.show');
        Route::get('qc-templates/{template}/edit', [QcTemplateController::class, 'edit'])->name('qc.templates.edit');
        Route::put('qc-templates/{template}', [QcTemplateController::class, 'update'])->name('qc.templates.update');
        Route::patch('qc-templates/{template}/toggle', [QcTemplateController::class, 'toggleStatus'])->name('qc.templates.toggle');
        Route::delete('qc-templates/{template}', [QcTemplateController::class, 'destroy'])->name('qc.templates.destroy');

        // Putaway
        Route::get('putaway', [PutawayController::class, 'index'])->name('putaway.index');
        Route::post('putaway/receipt-items/{receiptItem}', [PutawayController::class, 'store'])->name('putaway.store');
        Route::get('putaway/history', [PutawayController::class, 'history'])->name('putaway.history');
        Route::get('putaway/api/warehouses/{warehouse}/bins', [PutawayController::class, 'binsForWarehouse'])->name('putaway.api.bins');

        // Stock
        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('stock/movements', [StockController::class, 'movements'])->name('stock.movements');
        Route::get('stock/summary', [StockController::class, 'summary'])->name('stock.summary');

        // Batches & Expiry
        Route::get('batches', [BatchController::class, 'index'])->name('batches.index');
        Route::get('batches/{batch}', [BatchController::class, 'show'])->name('batches.show');

        // Expired Stock Report
        Route::get('expired-stock', [ExpiredStockReportController::class, 'index'])->name('expired-stock.index');
        Route::get('expired-stock/export', [ExpiredStockReportController::class, 'exportCsv'])->name('expired-stock.export');

        // Barcodes & Labels
        Route::get('barcodes', [BarcodeController::class, 'index'])->name('barcodes.index');
        Route::post('barcodes', [BarcodeController::class, 'store'])->name('barcodes.store');
        Route::put('barcodes/{barcode}', [BarcodeController::class, 'update'])->name('barcodes.update');
        Route::delete('barcodes/{barcode}', [BarcodeController::class, 'destroy'])->name('barcodes.destroy');
        Route::get('barcodes/lookup', [BarcodeController::class, 'search'])->name('barcodes.lookup');
        Route::get('barcodes/api/lookup', [BarcodeController::class, 'lookup'])->name('barcodes.api.lookup');
        Route::get('barcodes/api/form-data', [BarcodeController::class, 'createFormData'])->name('barcodes.api.form-data');
        Route::get('labels', [LabelController::class, 'index'])->name('labels.index');
        Route::post('labels/print', [LabelController::class, 'print'])->name('labels.print');

        // Picking
        Route::get('picking', [PickSuggestionController::class, 'index'])->name('picking.index');

        // Cycle counts & adjustments
        Route::get('counts', [StockCountController::class, 'index'])->name('counts.index');
        Route::get('counts/create', [StockCountController::class, 'create'])->name('counts.create');
        Route::post('counts', [StockCountController::class, 'store'])->name('counts.store');
        Route::get('counts/{count}', [StockCountController::class, 'show'])->name('counts.show');
        Route::put('counts/{count}/counts', [StockCountController::class, 'updateCounts'])->name('counts.update');
        Route::post('counts/{count}/verify', [StockCountController::class, 'verify'])->name('counts.verify');
        Route::post('counts/{count}/adjustment', [StockCountController::class, 'createAdjustment'])->name('counts.adjustment');
        Route::delete('counts/{count}', [StockCountController::class, 'destroy'])->name('counts.destroy');

        Route::get('adjustments', [StockAdjustmentController::class, 'index'])->name('adjustments.index');
        Route::get('adjustments/create', [StockAdjustmentController::class, 'create'])->name('adjustments.create');
        Route::post('adjustments', [StockAdjustmentController::class, 'store'])->name('adjustments.store');
        Route::get('adjustments/{adjustment}', [StockAdjustmentController::class, 'show'])->name('adjustments.show');
        Route::post('adjustments/{adjustment}/approve', [StockAdjustmentController::class, 'approve'])->name('adjustments.approve');
        Route::post('adjustments/{adjustment}/reject', [StockAdjustmentController::class, 'reject'])->name('adjustments.reject');

        // Transfers
        Route::get('transfers', [TransferController::class, 'index'])->name('transfers.index');
        Route::get('transfers/create', [TransferController::class, 'create'])->name('transfers.create');
        Route::post('transfers', [TransferController::class, 'store'])->name('transfers.store');
        Route::get('transfers/{transfer}', [TransferController::class, 'show'])->name('transfers.show');
        Route::get('transfers/{transfer}/edit', [TransferController::class, 'edit'])->name('transfers.edit');
        Route::put('transfers/{transfer}', [TransferController::class, 'update'])->name('transfers.update');
        Route::post('transfers/{transfer}/submit', [TransferController::class, 'submit'])->name('transfers.submit');
        Route::post('transfers/{transfer}/approve', [TransferController::class, 'approve'])->name('transfers.approve');
        Route::post('transfers/{transfer}/dispatch', [TransferController::class, 'dispatch'])->name('transfers.dispatch');
        Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])->name('transfers.receive');
        Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');
        Route::delete('transfers/{transfer}', [TransferController::class, 'destroy'])->name('transfers.destroy');
        Route::get('transfers/api/warehouses/{warehouse}/stock', [TransferController::class, 'availableStock'])->name('transfers.api.stock');

        // Supplier returns & replacements
        Route::get('returns', [SupplierReturnController::class, 'index'])->name('returns.index');
        Route::get('returns/create', [SupplierReturnController::class, 'create'])->name('returns.create');
        Route::post('returns', [SupplierReturnController::class, 'store'])->name('returns.store');
        Route::get('returns/{return}', [SupplierReturnController::class, 'show'])->name('returns.show');
        Route::post('returns/{return}/submit', [SupplierReturnController::class, 'submit'])->name('returns.submit');
        Route::post('returns/{return}/approve', [SupplierReturnController::class, 'approve'])->name('returns.approve');
        Route::post('returns/{return}/dispatch', [SupplierReturnController::class, 'dispatch'])->name('returns.dispatch');
        Route::post('returns/{return}/complete', [SupplierReturnController::class, 'complete'])->name('returns.complete');
        Route::post('returns/{return}/reject', [SupplierReturnController::class, 'reject'])->name('returns.reject');
        Route::post('returns/{return}/cancel', [SupplierReturnController::class, 'cancel'])->name('returns.cancel');
        Route::post('returns/{return}/replacements', [SupplierReturnController::class, 'storeReplacement'])->name('returns.replacements.store');
        Route::delete('returns/{return}', [SupplierReturnController::class, 'destroy'])->name('returns.destroy');
    });

    // Branch Operations
    Route::prefix('branches')->name('branches.')->group(function (): void {
        Route::get('/', [BranchController::class, 'index'])->name('index');
        Route::get('create', [BranchController::class, 'create'])->name('create');
        Route::post('/', [BranchController::class, 'store'])->name('store');
        Route::get('{branch}', [BranchController::class, 'show'])->name('show');
        Route::get('{branch}/edit', [BranchController::class, 'edit'])->name('edit');
        Route::put('{branch}', [BranchController::class, 'update'])->name('update');
        Route::patch('{branch}/toggle-status', [BranchController::class, 'toggleStatus'])->name('toggle-status');
        Route::post('{branch}/employees', [BranchController::class, 'assignEmployee'])->name('employees.store');
        Route::delete('{branch}/employees/{user}', [BranchController::class, 'removeEmployee'])->name('employees.destroy');
        Route::delete('{branch}', [BranchController::class, 'destroy'])->name('destroy');
    });

    // Demand Templates & Branch Demands (branch operations)
    Route::prefix('demand-templates')->name('demand-templates.')->group(function (): void {
        Route::get('/', [DemandTemplateController::class, 'index'])->name('index');
        Route::get('create', [DemandTemplateController::class, 'create'])->name('create');
        Route::post('/', [DemandTemplateController::class, 'store'])->name('store');
        Route::get('{demandTemplate}/edit', [DemandTemplateController::class, 'edit'])->name('edit');
        Route::put('{demandTemplate}', [DemandTemplateController::class, 'update'])->name('update');
        Route::patch('{demandTemplate}/toggle-status', [DemandTemplateController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('{demandTemplate}', [DemandTemplateController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('branch-demands')->name('branch-demands.')->group(function (): void {
        Route::get('/', [BranchDemandController::class, 'index'])->name('index');
        Route::get('create', [BranchDemandController::class, 'create'])->name('create');
        Route::post('/', [BranchDemandController::class, 'store'])->name('store');
        Route::get('api/templates/{demandTemplate}/lines', [BranchDemandController::class, 'templateLines'])->name('api.template-lines');
        Route::get('{branchDemand}', [BranchDemandController::class, 'show'])->name('show');
        Route::get('{branchDemand}/edit', [BranchDemandController::class, 'edit'])->name('edit');
        Route::put('{branchDemand}', [BranchDemandController::class, 'update'])->name('update');
        Route::post('{branchDemand}/submit', [BranchDemandController::class, 'submit'])->name('submit');
        Route::delete('{branchDemand}', [BranchDemandController::class, 'destroy'])->name('destroy');
    });

    // Allocations (branch operations — Stage 5b-i draft/submission only)
    Route::prefix('allocations')->name('allocations.')->group(function (): void {
        Route::get('/', [AllocationController::class, 'index'])->name('index');
        Route::get('create', [AllocationController::class, 'create'])->name('create');
        Route::post('/', [AllocationController::class, 'store'])->name('store');
        Route::get('api/demands/{branchDemand}/lines', [AllocationController::class, 'demandLines'])->name('api.demand-lines');
        Route::get('api/availability', [AllocationController::class, 'availability'])->name('api.availability');
        Route::get('{allocation}', [AllocationController::class, 'show'])->name('show');
        Route::get('{allocation}/edit', [AllocationController::class, 'edit'])->name('edit');
        Route::put('{allocation}', [AllocationController::class, 'update'])->name('update');
        Route::post('{allocation}/submit', [AllocationController::class, 'submit'])->name('submit');
        Route::post('{allocation}/approve', [AllocationController::class, 'approve'])->name('approve');
        Route::post('{allocation}/reject', [AllocationController::class, 'reject'])->name('reject');
        Route::delete('{allocation}', [AllocationController::class, 'destroy'])->name('destroy');
    });

    // Demand change requests (branch operations — Stage 5b-iii)
    Route::prefix('demand-changes')->name('demand-changes.')->group(function (): void {
        Route::get('/', [DemandChangeController::class, 'index'])->name('index');
        Route::get('create', [DemandChangeController::class, 'create'])->name('create');
        Route::post('/', [DemandChangeController::class, 'store'])->name('store');
        Route::get('{demandChange}', [DemandChangeController::class, 'show'])->name('show');
        Route::post('{demandChange}/approve', [DemandChangeController::class, 'approve'])->name('approve');
        Route::post('{demandChange}/reject', [DemandChangeController::class, 'reject'])->name('reject');
    });

    // Transfer In (branch receiving)
    Route::prefix('transfer-in')->name('transfer-in.')->group(function (): void {
        Route::get('/', [TransferInController::class, 'index'])->name('index');
        Route::get('create', [TransferInController::class, 'create'])->name('create');
        Route::post('/', [TransferInController::class, 'store'])->name('store');
        Route::get('{transferIn}', [TransferInController::class, 'show'])->name('show');
        Route::get('{transferIn}/edit', [TransferInController::class, 'edit'])->name('edit');
        Route::put('{transferIn}', [TransferInController::class, 'update'])->name('update');
        Route::post('{transferIn}/submit', [TransferInController::class, 'submit'])->name('submit');
        Route::get('{transferIn}/verify', [TransferInController::class, 'verifyForm'])->name('verify-form');
        Route::post('{transferIn}/verify', [TransferInController::class, 'verify'])->name('verify');
        Route::post('{transferIn}/cancel', [TransferInController::class, 'cancel'])->name('cancel');
        Route::delete('{transferIn}', [TransferInController::class, 'destroy'])->name('destroy');

        // Lookup APIs
        Route::get('api/items', [TransferInController::class, 'itemSearch'])->name('api.items');
        Route::get('api/branches/{branch}/transfers', [TransferInController::class, 'eligibleTransfers'])->name('api.transfers');
        Route::get('api/branches/{branch}/bins', [TransferInController::class, 'branchBins'])->name('api.bins');
        Route::get('api/transfers/{transfer}/lines', [TransferInController::class, 'transferLines'])->name('api.transfer-lines');
    });

    // Stock Disputes (branch operations)
    Route::prefix('stock-disputes')->name('stock-disputes.')->group(function (): void {
        Route::get('/', [StockDisputeController::class, 'index'])->name('index');
        Route::get('create', [StockDisputeController::class, 'create'])->name('create');
        Route::post('/', [StockDisputeController::class, 'store'])->name('store');
        Route::get('{stockDispute}', [StockDisputeController::class, 'show'])->name('show');
        Route::post('{stockDispute}/assign', [StockDisputeController::class, 'assign'])->name('assign');
        Route::post('{stockDispute}/priority', [StockDisputeController::class, 'updatePriority'])->name('priority');
        Route::post('{stockDispute}/status', [StockDisputeController::class, 'updateStatus'])->name('status');
        Route::post('{stockDispute}/notes', [StockDisputeController::class, 'storeNote'])->name('notes.store');
        Route::post('{stockDispute}/resolve', [StockDisputeController::class, 'resolve'])->name('resolve');
        Route::post('{stockDispute}/close', [StockDisputeController::class, 'close'])->name('close');
    });

    // Private attachments (evidence) — polymorphic parents
    Route::prefix('attachments')->name('attachments.')->group(function (): void {
        Route::post('{parentType}/{parentId}', [AttachmentController::class, 'store'])->whereNumber('parentId')->name('store');
        Route::get('{attachment}/download', [AttachmentController::class, 'download'])->name('download');
        Route::delete('{attachment}', [AttachmentController::class, 'destroy'])->name('destroy');
    });

    // System Settings
    Route::prefix('settings')->group(function (): void {
        Route::put('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::post('users/{user}/impersonate', [UserController::class, 'impersonate'])->name('users.impersonate');
        Route::resource('users', UserController::class);

        Route::resource('roles', RoleController::class);

        Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::put('permissions/{role}', [PermissionController::class, 'sync'])->name('permissions.sync');

        Route::get('site', [SiteSettingController::class, 'index'])->name('settings.index');
        Route::put('site', [SiteSettingController::class, 'update'])->name('settings.update');
    });
});
