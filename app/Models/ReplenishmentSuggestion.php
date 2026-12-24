<?php

namespace App\Models;

use App\Enums\ReplenishmentPriority;
use App\Enums\ReplenishmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ReplenishmentSuggestion extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'item_id',
        'warehouse_id',
        'par_target_id',
        'procurement_team_id',
        'preferred_supplier_id',
        'purchase_order_id',
        'par_target',
        'min_quantity',
        'reorder_threshold',
        'on_hand_quantity',
        'reserved_quantity',
        'incoming_quantity',
        'projected_quantity',
        'suggested_quantity',
        'adjusted_quantity',
        'priority',
        'status',
        'dismiss_reason',
        'dismissed_by',
        'dismissed_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'par_target' => 'decimal:3',
            'min_quantity' => 'decimal:3',
            'reorder_threshold' => 'decimal:3',
            'on_hand_quantity' => 'decimal:3',
            'reserved_quantity' => 'decimal:3',
            'incoming_quantity' => 'decimal:3',
            'projected_quantity' => 'decimal:3',
            'suggested_quantity' => 'decimal:3',
            'adjusted_quantity' => 'decimal:3',
            'priority' => ReplenishmentPriority::class,
            'status' => ReplenishmentStatus::class,
            'dismissed_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<ReplenishmentSuggestion>  $query
     * @return Builder<ReplenishmentSuggestion>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ReplenishmentStatus::Pending);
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
     * @return BelongsTo<ItemParTarget, $this>
     */
    public function parTarget(): BelongsTo
    {
        return $this->belongsTo(ItemParTarget::class);
    }

    /**
     * @return BelongsTo<ProcurementTeam, $this>
     */
    public function procurementTeam(): BelongsTo
    {
        return $this->belongsTo(ProcurementTeam::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dismissedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dismissed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return MorphMany<ActivityLog, $this>
     */
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest();
    }
}
