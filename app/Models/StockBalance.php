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
     * bin_key / batch_key mirror the nullable dimensions with a 0 sentinel
     * so the composite unique index is NULL-safe. They are derived — never
     * fill them directly.
     */
    protected static function booted(): void
    {
        static::saving(function (StockBalance $balance): void {
            $balance->bin_key = $balance->warehouse_bin_id ?? 0;
            $balance->batch_key = $balance->inventory_batch_id ?? 0;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'on_hand_quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
            'qc_hold_quantity' => 'decimal:4',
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
