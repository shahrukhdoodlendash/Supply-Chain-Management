<?php

namespace App\Models;

use App\Enums\AllocationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BranchDemandAllocation extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'allocation_number',
        'branch_demand_id',
        'branch_demand_item_id',
        'item_id',
        'source_warehouse_id',
        'unit_id',
        'revision',
        'allocated_quantity',
        'reserved_quantity',
        'picked_quantity',
        'released_quantity',
        'dispatched_quantity',
        'status',
        'created_by',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AllocationStatus::class,
            'allocated_quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
            'picked_quantity' => 'decimal:4',
            'released_quantity' => 'decimal:4',
            'dispatched_quantity' => 'decimal:4',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<BranchDemandAllocation>  $query
     * @return Builder<BranchDemandAllocation>
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', AllocationStatus::Draft);
    }

    public function isEditable(): bool
    {
        return $this->status === AllocationStatus::Draft;
    }

    /**
     * @return BelongsTo<BranchDemand, $this>
     */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(BranchDemand::class, 'branch_demand_id');
    }

    /**
     * Historical link to the demand line. withTrashed: demand items are
     * soft-deleted when an amendment removes a line, but allocation
     * history must keep resolving the original line.
     *
     * @return BelongsTo<BranchDemandItem, $this>
     */
    public function demandItem(): BelongsTo
    {
        return $this->belongsTo(BranchDemandItem::class, 'branch_demand_item_id')->withTrashed();
    }

    /**
     * Item snapshot captured at allocation time — survives demand-line
     * removal (soft delete) and item re-pointing via amendments.
     *
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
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
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /**
     * @return HasMany<BranchDemandAllocationLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BranchDemandAllocationLine::class)->orderBy('id');
    }

    /**
     * @return MorphMany<ActivityLog, $this>
     */
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('id');
    }
}
