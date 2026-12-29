<?php

namespace App\Models;

use App\Enums\DemandStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BranchDemand extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'demand_number',
        'warehouse_id',
        'demand_template_id',
        'period',
        'status',
        'requested_by',
        'submitted_by',
        'submitted_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DemandStatus::class,
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<BranchDemand>  $query
     * @return Builder<BranchDemand>
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', DemandStatus::Draft);
    }

    public function isEditable(): bool
    {
        return $this->status === DemandStatus::Draft;
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<DemandTemplate, $this>
     */
    public function demandTemplate(): BelongsTo
    {
        return $this->belongsTo(DemandTemplate::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return HasMany<BranchDemandItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BranchDemandItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<BranchDemandAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(BranchDemandAllocation::class);
    }

    /**
     * @return HasMany<BranchDemandChangeRequest, $this>
     */
    public function changeRequests(): HasMany
    {
        return $this->hasMany(BranchDemandChangeRequest::class);
    }

    /**
     * @return MorphMany<ActivityLog, $this>
     */
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('id');
    }
}
