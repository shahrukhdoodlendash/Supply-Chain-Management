<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class TransferInItem extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'transfer_in_id',
        'warehouse_transfer_item_id',
        'item_id',
        'received_item_id',
        'unit_id',
        'bin_id',
        'batch_number',
        'manufactured_at',
        'expires_at',
        'expected_quantity',
        'physical_quantity',
        'accepted_quantity',
        'damaged_quantity',
        'rejected_quantity',
        'missing_quantity',
        'discrepancy_note',
        'expiry_exception_reason',
        'over_received',
        'over_receive_reason',
        'ledger_posted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'manufactured_at' => 'date',
            'expires_at' => 'date',
            'expected_quantity' => 'decimal:4',
            'physical_quantity' => 'decimal:4',
            'accepted_quantity' => 'decimal:4',
            'damaged_quantity' => 'decimal:4',
            'rejected_quantity' => 'decimal:4',
            'missing_quantity' => 'decimal:4',
            'over_received' => 'boolean',
            'ledger_posted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TransferIn, $this>
     */
    public function transferIn(): BelongsTo
    {
        return $this->belongsTo(TransferIn::class);
    }

    /**
     * @return BelongsTo<WarehouseTransferItem, $this>
     */
    public function warehouseTransferItem(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransferItem::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function receivedItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'received_item_id');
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
        return $this->belongsTo(WarehouseBin::class, 'bin_id');
    }

    /**
     * The branch batch this line posted into (set during verification).
     *
     * @return HasOne<InventoryBatch, $this>
     */
    public function postedBatch(): HasOne
    {
        return $this->hasOne(InventoryBatch::class, 'transfer_in_item_id');
    }

    /**
     * @return HasMany<StockDispute, $this>
     */
    public function disputes(): HasMany
    {
        return $this->hasMany(StockDispute::class);
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    /**
     * Quantity that must still arrive per the linked transfer line.
     */
    public function accountedQuantity(): float
    {
        return (float) $this->accepted_quantity + (float) $this->damaged_quantity
            + (float) $this->rejected_quantity + (float) $this->missing_quantity;
    }

    public function stockedItemId(): int
    {
        return (int) ($this->received_item_id ?? $this->item_id);
    }
}
