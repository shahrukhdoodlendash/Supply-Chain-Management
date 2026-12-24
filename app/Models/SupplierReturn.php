<?php

namespace App\Models;

use App\Enums\SupplierReturnStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupplierReturn extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'return_number',
        'supplier_id',
        'goods_receipt_id',
        'purchase_order_id',
        'warehouse_id',
        'return_date',
        'reason',
        'description',
        'status',
        'created_by',
        'approved_by',
        'dispatched_by',
        'completed_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'status' => SupplierReturnStatus::class,
        ];
    }

    /**
     * @param  Builder<SupplierReturn>  $query
     * @return Builder<SupplierReturn>
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', SupplierReturnStatus::Draft);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<SupplierReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SupplierReturnItem::class);
    }

    /**
     * @return HasMany<SupplierReplacement, $this>
     */
    public function replacements(): HasMany
    {
        return $this->hasMany(SupplierReplacement::class);
    }

    public function isEditable(): bool
    {
        return $this->status === SupplierReturnStatus::Draft;
    }
}
