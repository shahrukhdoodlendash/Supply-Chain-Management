<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsReceiptItem extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'goods_receipt_id',
        'purchase_order_item_id',
        'item_id',
        'unit_id',
        'ordered_quantity',
        'received_quantity',
        'damaged_quantity',
        'rejected_quantity',
        'accepted_quantity',
        'batch_number',
        'manufactured_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordered_quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'damaged_quantity' => 'decimal:3',
            'rejected_quantity' => 'decimal:3',
            'accepted_quantity' => 'decimal:3',
            'manufactured_at' => 'date',
            'expires_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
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
     * @return HasMany<QcInspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(QcInspection::class)->latest();
    }

    /**
     * @return HasMany<Putaway, $this>
     */
    public function putaways(): HasMany
    {
        return $this->hasMany(Putaway::class);
    }

    /**
     * @return HasOne<InventoryBatch, $this>
     */
    public function batch(): HasOne
    {
        return $this->hasOne(InventoryBatch::class, 'goods_receipt_item_id');
    }

    /**
     * The batch this receipt line posted into. Batches are unique per
     * (item, warehouse, batch_number), so a batch created by an earlier
     * GRN for the same batch number is shared — in that case the
     * goods_receipt_item_id link points at the first receipt and we
     * fall back to resolving by the batch identity triple.
     */
    public function resolveBatch(): ?InventoryBatch
    {
        $batch = $this->batch;

        if ($batch !== null) {
            return $batch;
        }

        $batchNumber = $this->batch_number
            ?: 'LOT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);

        return InventoryBatch::query()
            ->where('item_id', $this->item_id)
            ->where('warehouse_id', $this->goodsReceipt?->warehouse_id)
            ->where('batch_number', $batchNumber)
            ->first();
    }

    public function remainingQuantity(): float
    {
        return max(0.0, (float) $this->received_quantity - (float) $this->accepted_quantity - (float) $this->rejected_quantity);
    }
}
