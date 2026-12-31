<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\WarehouseType;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Services\ExpiredStockReportService;
use App\Services\StockLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpiredStockReportController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly ExpiredStockReportService $report) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('stock.view'), 403);

        $filters = $request->only([
            'warehouse_id', 'warehouse_type', 'item_id', 'category_id',
            'batch', 'expiry_from', 'expiry_to',
            'days_overdue_min', 'days_overdue_max', 'bucket', 'bin_id',
        ]);

        $accessibleIds = $this->accessibleWarehouseIds();

        $rows = $this->report->paginate($filters, $request->user(), 25);
        $summary = $this->report->summary($filters, $request->user());

        return view('warehouse.expired-stock.index', [
            'rows' => $rows,
            'summary' => $summary,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'warehouseTypes' => WarehouseType::options(),
            'items' => Item::query()->orderBy('sku')->limit(500)->pluck('name', 'id'),
            'categories' => ItemCategory::query()->orderBy('name')->pluck('name', 'id'),
            'bins' => WarehouseBin::query()->with('rack.zone', 'warehouse')
                ->when($accessibleIds !== null, fn ($q) => $q->whereIn('warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds))
                ->get()
                ->mapWithKeys(fn ($b) => [$b->id => $b->warehouse->code.' / '.$b->fullCode()]),
            'buckets' => [
                StockLedgerService::BUCKET_ON_HAND => 'On Hand',
                StockLedgerService::BUCKET_QC_HOLD => 'QC Hold',
            ],
            'filters' => $filters,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('stock.view'), 403);

        $filters = $request->only([
            'warehouse_id', 'warehouse_type', 'item_id', 'category_id',
            'batch', 'expiry_from', 'expiry_to',
            'days_overdue_min', 'days_overdue_max', 'bucket', 'bin_id',
        ]);

        // Enforce warehouse access on the requested warehouse filter.
        $this->abortUnlessRequestWarehouseAccess($request, 'warehouse_id');

        $filename = 'expired-stock-'.now()->format('Y-m-d').'.csv';

        return Response::streamDownload(function () use ($filters, $request): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'SKU', 'Item', 'Category', 'Batch', 'Expiry Date', 'Days Overdue',
                'Warehouse', 'Warehouse Type', 'Bin', 'Bucket',
                'Physical Qty', 'Reserved Qty', 'Available Qty', 'Unit',
                'Source Reference', 'Item Status', 'Batch Status',
                'Warehouse Status', 'Bin Status',
            ]);

            foreach ($this->report->exportRows($filters, $request->user()) as $row) {
                fputcsv($handle, [
                    $row['sku'],
                    $row['item_name'],
                    $row['category'],
                    $row['batch_number'],
                    $row['expiry_date'],
                    $row['days_overdue'],
                    $row['warehouse'],
                    $row['warehouse_type'],
                    $row['bin'],
                    $row['bucket'],
                    $row['physical_quantity'],
                    $row['reserved_quantity'],
                    $row['available_quantity'],
                    $row['unit'],
                    $row['source_reference'],
                    $row['item_status'],
                    $row['batch_status'],
                    $row['warehouse_status'],
                    $row['bin_status'],
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
