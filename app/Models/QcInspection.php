<?php

namespace App\Models;

use App\Enums\QcResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcInspection extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'inspection_number',
        'goods_receipt_item_id',
        'goods_receipt_id',
        'item_id',
        'warehouse_id',
        'qc_checklist_template_id',
        'template_snapshot',
        'responses',
        'inspection_date',
        'inspector_id',
        'inspected_quantity',
        'accepted_quantity',
        'rejected_quantity',
        'quarantined_quantity',
        'result',
        'remarks',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_snapshot' => 'array',
            'responses' => 'array',
            'inspection_date' => 'date',
            'inspected_quantity' => 'decimal:3',
            'accepted_quantity' => 'decimal:3',
            'rejected_quantity' => 'decimal:3',
            'quarantined_quantity' => 'decimal:3',
            'result' => QcResult::class,
        ];
    }

    /**
     * @param  Builder<QcInspection>  $query
     * @return Builder<QcInspection>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('result', QcResult::Pending);
    }

    /**
     * @return BelongsTo<GoodsReceiptItem, $this>
     */
    public function receiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptItem::class, 'goods_receipt_item_id');
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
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
     * @return BelongsTo<QcChecklistTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(QcChecklistTemplate::class, 'qc_checklist_template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }
}
