<?php

namespace App\Models;

use App\Enums\AllocationLineStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchDemandAllocationLine extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_demand_allocation_id',
        'stock_balance_id',
        'item_id',
        'unit_id',
        'warehouse_bin_id',
        'inventory_batch_id',
        'allocated_quantity',
        'base_quantity',
        'reserved_quantity',
        'released_quantity',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AllocationLineStatus::class,
            'allocated_quantity' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
            'released_quantity' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<BranchDemandAllocation, $this>
     */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(BranchDemandAllocation::class, 'branch_demand_allocation_id');
    }

    /**
     * @return BelongsTo<StockBalance, $this>
     */
    public function stockBalance(): BelongsTo
    {
        return $this->belongsTo(StockBalance::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<WarehouseBin, $this>
     */
    public function bin(): BelongsTo
    {
        return $this->belongsTo(WarehouseBin::class, 'warehouse_bin_id');
    }

    /**
     * @return BelongsTo<InventoryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }
}
