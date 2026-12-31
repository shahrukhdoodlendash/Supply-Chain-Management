<?php

namespace App\Services;

use App\Models\GoodsReceiptItem;
use App\Models\StockBalance;
use App\Models\TransferInItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read-only expired stock report.
 *
 * Queries stock_balances (authoritative current position) joined to
 * inventory_batches where the batch expiry date has passed. Expands each
 * balance into per-bucket rows (on_hand, qc_hold) with positive quantity.
 * Reserved quantity is informational only and never added to physical totals.
 */
class ExpiredStockReportService
{
    /**
     * Build the base filtered query of stock_balances with expired batches.
     * Does NOT include select columns — callers add them as needed.
     *
     * @param  array<string, mixed>  $filters
     * @param  User  $user  Authenticated user for warehouse scoping.
     * @return Builder<StockBalance>
     */
    public function baseQuery(array $filters, User $user): Builder
    {
        $accessibleIds = $user->accessibleWarehouseIds();

        return StockBalance::query()
            ->join('inventory_batches', 'inventory_batches.id', '=', 'stock_balances.inventory_batch_id')
            ->join('items', 'items.id', '=', 'stock_balances.item_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
            ->whereNotNull('inventory_batches.expires_at')
            ->where('inventory_batches.expires_at', '<', now()->toDateString())
            ->where(function (Builder $q): void {
                $q->where('stock_balances.on_hand_quantity', '>', 0)
                    ->orWhere('stock_balances.qc_hold_quantity', '>', 0);
            })
            ->whereNull('warehouses.deleted_at')
            ->whereNull('items.deleted_at')
            ->when($accessibleIds !== null, function (Builder $q) use ($accessibleIds): void {
                $q->whereIn('stock_balances.warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds);
            })
            ->when($filters['warehouse_id'] ?? null, fn (Builder $q, $id) => $q->where('stock_balances.warehouse_id', $id))
            ->when($filters['warehouse_type'] ?? null, function (Builder $q, $type): void {
                $q->where('warehouses.type', $type);
            })
            ->when($filters['item_id'] ?? null, fn (Builder $q, $id) => $q->where('stock_balances.item_id', $id))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->where('items.category_id', $id))
            ->when($filters['batch'] ?? null, function (Builder $q, $batch): void {
                $q->where('inventory_batches.batch_number', 'like', "%{$batch}%");
            })
            ->when($filters['expiry_from'] ?? null, fn (Builder $q, $d) => $q->whereDate('inventory_batches.expires_at', '>=', $d))
            ->when($filters['expiry_to'] ?? null, fn (Builder $q, $d) => $q->whereDate('inventory_batches.expires_at', '<=', $d))
            ->when($filters['days_overdue_min'] ?? null, function (Builder $q, $min): void {
                $q->whereDate('inventory_batches.expires_at', '<=', now()->subDays((int) $min)->toDateString());
            })
            ->when($filters['days_overdue_max'] ?? null, function (Builder $q, $max): void {
                $q->whereDate('inventory_batches.expires_at', '>=', now()->subDays((int) $max)->toDateString());
            })
            ->when($filters['bin_id'] ?? null, fn (Builder $q, $id) => $q->where('stock_balances.warehouse_bin_id', $id));
    }

    /**
     * Apply bucket filter to the query.
     *
     * @param  Builder<StockBalance>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<StockBalance>
     */
    public function applyBucketFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['bucket'] ?? null, function (Builder $q, $bucket): void {
                if ($bucket === StockLedgerService::BUCKET_ON_HAND) {
                    $q->where('stock_balances.on_hand_quantity', '>', 0);
                } elseif ($bucket === StockLedgerService::BUCKET_QC_HOLD) {
                    $q->where('stock_balances.qc_hold_quantity', '>', 0);
                }
            });
    }

    /**
     * Build the detail query with all select columns and ordering.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<StockBalance>
     */
    public function detailQuery(array $filters, User $user): Builder
    {
        $query = $this->baseQuery($filters, $user);
        $query = $this->applyBucketFilter($query, $filters);

        return $query
            ->leftJoin('warehouse_bins', 'warehouse_bins.id', '=', 'stock_balances.warehouse_bin_id')
            ->leftJoin('units', 'units.id', '=', 'items.unit_id')
            ->leftJoin('item_categories', 'item_categories.id', '=', 'items.category_id')
            ->select([
                'stock_balances.id',
                'stock_balances.item_id',
                'stock_balances.warehouse_id',
                'stock_balances.warehouse_bin_id',
                'stock_balances.inventory_batch_id',
                'stock_balances.on_hand_quantity',
                'stock_balances.reserved_quantity',
                'stock_balances.qc_hold_quantity',
                'inventory_batches.batch_number',
                'inventory_batches.expires_at',
                'inventory_batches.status as batch_status',
                'inventory_batches.goods_receipt_item_id',
                'inventory_batches.transfer_in_item_id',
                'items.sku',
                'items.name as item_name',
                'items.is_active as item_active',
                'item_categories.name as category_name',
                'warehouses.name as warehouse_name',
                'warehouses.type as warehouse_type',
                'warehouses.is_active as warehouse_active',
                'warehouse_bins.code as bin_code',
                'warehouse_bins.is_active as bin_active',
                'units.abbreviation as unit_abbreviation',
            ])
            ->orderBy('warehouses.name')
            ->orderBy('stock_balances.item_id')
            ->orderBy('inventory_batches.batch_number')
            ->orderBy('stock_balances.warehouse_bin_id');
    }

    /**
     * Paginate the report rows, exploding each balance into per-bucket rows.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator
     */
    public function paginate(array $filters, User $user, int $perPage = 25)
    {
        $query = $this->detailQuery($filters, $user);

        $balances = $query->paginate($perPage)->withQueryString();

        $balances->setCollection(
            $balances->getCollection()->flatMap(fn (StockBalance $balance) => $this->explodeBuckets($balance, $filters['bucket'] ?? null))
        );

        return $balances;
    }

    /**
     * Compute summary metrics respecting filters and warehouse access.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters, User $user): array
    {
        $query = $this->baseQuery($filters, $user);
        $query = $this->applyBucketFilter($query, $filters);

        $totals = $query
            ->selectRaw('
                SUM(stock_balances.on_hand_quantity) as total_on_hand,
                SUM(stock_balances.qc_hold_quantity) as total_qc_hold,
                COUNT(DISTINCT stock_balances.inventory_batch_id) as affected_batches,
                COUNT(DISTINCT stock_balances.item_id) as affected_items,
                COUNT(DISTINCT stock_balances.warehouse_id) as affected_warehouses,
                COUNT(DISTINCT CONCAT(stock_balances.warehouse_id, ":", COALESCE(stock_balances.warehouse_bin_id, 0))) as affected_locations
            ')
            ->first();

        return [
            'total_physical' => (float) ($totals->total_on_hand ?? 0) + (float) ($totals->total_qc_hold ?? 0),
            'total_on_hand' => (float) ($totals->total_on_hand ?? 0),
            'total_qc_hold' => (float) ($totals->total_qc_hold ?? 0),
            'affected_batches' => (int) ($totals->affected_batches ?? 0),
            'affected_items' => (int) ($totals->affected_items ?? 0),
            'affected_warehouses' => (int) ($totals->affected_warehouses ?? 0),
            'affected_locations' => (int) ($totals->affected_locations ?? 0),
        ];
    }

    /**
     * Stream all matching rows for CSV export, chunked to avoid memory issues.
     *
     * @param  array<string, mixed>  $filters
     * @return \Generator<int, array<string, mixed>>
     */
    public function exportRows(array $filters, User $user): \Generator
    {
        $query = $this->detailQuery($filters, $user);

        foreach ($query->cursor() as $balance) {
            foreach ($this->explodeBuckets($balance, $filters['bucket'] ?? null) as $row) {
                yield $this->formatExportRow($row);
            }
        }
    }

    /**
     * Explode a single StockBalance into one row per physical bucket with qty > 0.
     *
     * @param  string|null  $bucketFilter  Optional bucket filter to limit explosion.
     * @return Collection<int, array<string, mixed>>
     */
    private function explodeBuckets(StockBalance $balance, ?string $bucketFilter = null): Collection
    {
        $rows = collect();

        if ((float) $balance->on_hand_quantity > 0 && ($bucketFilter === null || $bucketFilter === StockLedgerService::BUCKET_ON_HAND)) {
            $rows->push($this->buildRow($balance, StockLedgerService::BUCKET_ON_HAND, (float) $balance->on_hand_quantity));
        }

        if ((float) $balance->qc_hold_quantity > 0 && ($bucketFilter === null || $bucketFilter === StockLedgerService::BUCKET_QC_HOLD)) {
            $rows->push($this->buildRow($balance, StockLedgerService::BUCKET_QC_HOLD, (float) $balance->qc_hold_quantity));
        }

        return $rows;
    }

    /**
     * Build a single report row from a balance and bucket.
     *
     * @return array<string, mixed>
     */
    private function buildRow(StockBalance $balance, string $bucket, float $physicalQty): array
    {
        $expiresAt = $balance->expires_at ? Carbon::parse($balance->expires_at) : null;
        $daysOverdue = $expiresAt ? (int) now()->startOfDay()->diffInDays($expiresAt, false) : null;

        return [
            'balance_id' => $balance->id,
            'bucket' => $bucket,
            'physical_quantity' => $physicalQty,
            'reserved_quantity' => $bucket === StockLedgerService::BUCKET_ON_HAND ? (float) $balance->reserved_quantity : null,
            'available_quantity' => 0.0,
            'sku' => $balance->sku,
            'item_name' => $balance->item_name,
            'category_name' => $balance->category_name,
            'batch_number' => $balance->batch_number,
            'expires_at' => $expiresAt,
            'days_overdue' => $daysOverdue !== null ? abs($daysOverdue) : null,
            'warehouse_name' => $balance->warehouse_name,
            'warehouse_type' => $balance->warehouse_type,
            'warehouse_active' => (bool) $balance->warehouse_active,
            'bin_code' => $balance->bin_code,
            'bin_active' => $balance->bin_active === null ? null : (bool) $balance->bin_active,
            'has_bin' => $balance->warehouse_bin_id !== null,
            'unit_abbreviation' => $balance->unit_abbreviation,
            'item_active' => (bool) $balance->item_active,
            'batch_status' => $balance->batch_status,
            'source_reference' => $this->resolveSourceReference($balance),
            'item_id' => $balance->item_id,
            'warehouse_id' => $balance->warehouse_id,
            'batch_id' => $balance->inventory_batch_id,
        ];
    }

    /**
     * Resolve a human-readable source reference for the batch.
     */
    private function resolveSourceReference(StockBalance $balance): ?string
    {
        // GRN source
        if ($balance->goods_receipt_item_id) {
            $grnItem = GoodsReceiptItem::with('goodsReceipt')->find($balance->goods_receipt_item_id);
            if ($grnItem?->goodsReceipt) {
                return 'GRN '.$grnItem->goodsReceipt->grn_number;
            }
        }

        // Transfer In source
        if ($balance->transfer_in_item_id) {
            $tiItem = TransferInItem::with('transferIn')->find($balance->transfer_in_item_id);
            if ($tiItem?->transferIn) {
                return 'TI '.$tiItem->transferIn->ti_number;
            }
        }

        return null;
    }

    /**
     * Format a row for CSV export.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function formatExportRow(array $row): array
    {
        return [
            'sku' => $row['sku'],
            'item_name' => $row['item_name'],
            'category' => $row['category_name'],
            'batch_number' => $row['batch_number'],
            'expiry_date' => $row['expires_at']?->format('Y-m-d'),
            'days_overdue' => $row['days_overdue'],
            'warehouse' => $row['warehouse_name'],
            'warehouse_type' => $row['warehouse_type'],
            'bin' => $row['bin_code'] ?? 'Unlocated',
            'bucket' => $row['bucket'],
            'physical_quantity' => $row['physical_quantity'],
            'reserved_quantity' => $row['reserved_quantity'],
            'available_quantity' => $row['available_quantity'],
            'unit' => $row['unit_abbreviation'],
            'source_reference' => $row['source_reference'],
            'item_status' => $row['item_active'] ? 'Active' : 'Inactive',
            'batch_status' => $row['batch_status'],
            'warehouse_status' => $row['warehouse_active'] ? 'Active' : 'Inactive',
            'bin_status' => $row['bin_active'] === null ? 'N/A' : ($row['bin_active'] ? 'Active' : 'Inactive'),
        ];
    }
}
