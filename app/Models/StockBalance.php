<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'item_id',
        'warehouse_id',
        'warehouse_bin_id',
        'inventory_batch_id',
        'on_hand_quantity',
        'reserved_quantity',
        'qc_hold_quantity',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'on_hand_quantity' => 'decimal:3',
            'reserved_quantity' => 'decimal:3',
            'qc_hold_quantity' => 'decimal:3',
        ];
    }

    /**
     * @param  Builder<StockBalance>  $query
     * @return Builder<StockBalance>
     */
    public function scopeWithStock(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->where('on_hand_quantity', '>', 0)
                ->orWhere('reserved_quantity', '>', 0)
                ->orWhere('qc_hold_quantity', '>', 0);
        });
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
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

    public function availableQuantity(): float
    {
        return (float) $this->on_hand_quantity - (float) $this->reserved_quantity;
    }
}
