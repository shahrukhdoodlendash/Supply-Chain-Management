<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseTransferItem extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warehouse_transfer_id',
        'item_id',
        'unit_id',
        'inventory_batch_id',
        'source_bin_id',
        'requested_quantity',
        'dispatched_quantity',
        'received_quantity',
        'shortage_quantity',
        'damaged_quantity',
        'rejected_quantity',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_quantity' => 'decimal:3',
            'dispatched_quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'shortage_quantity' => 'decimal:3',
            'damaged_quantity' => 'decimal:3',
            'rejected_quantity' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<WarehouseTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransfer::class, 'warehouse_transfer_id');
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
     * @return BelongsTo<InventoryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    /**
     * @return BelongsTo<WarehouseBin, $this>
     */
    public function sourceBin(): BelongsTo
    {
        return $this->belongsTo(WarehouseBin::class, 'source_bin_id');
    }

    public function inTransitQuantity(): float
    {
        return max(0.0, (float) $this->dispatched_quantity - (float) $this->received_quantity - (float) $this->shortage_quantity - (float) $this->damaged_quantity - (float) $this->rejected_quantity);
    }
}
