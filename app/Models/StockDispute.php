<?php

namespace App\Models;

use App\Enums\DisputePriority;
use App\Enums\DisputeResolution;
use App\Enums\DisputeStatus;
use App\Enums\DisputeType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockDispute extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'dispute_number',
        'transfer_in_id',
        'transfer_in_item_id',
        'warehouse_transfer_id',
        'warehouse_transfer_item_id',
        'item_id',
        'warehouse_id',
        'type',
        'status',
        'priority',
        'claimed_quantity',
        'description',
        'claimed_by',
        'assigned_to',
        'resolution_type',
        'resolution_notes',
        'resolved_by',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DisputeType::class,
            'status' => DisputeStatus::class,
            'priority' => DisputePriority::class,
            'resolution_type' => DisputeResolution::class,
            'claimed_quantity' => 'decimal:4',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<StockDispute>  $query
     * @return Builder<StockDispute>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [DisputeStatus::Resolved, DisputeStatus::Closed]);
    }

    public function transferIn(): BelongsTo
    {
        return $this->belongsTo(TransferIn::class);
    }

    public function transferInItem(): BelongsTo
    {
        return $this->belongsTo(TransferInItem::class);
    }

    public function warehouseTransfer(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransfer::class, 'warehouse_transfer_id');
    }

    public function warehouseTransferItem(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransferItem::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function claimant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return HasMany<StockDisputeNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(StockDisputeNote::class)->latest();
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    /**
     * @return MorphMany<ActivityLog, $this>
     */
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest();
    }

    public function isTerminal(): bool
    {
        return $this->status === DisputeStatus::Closed;
    }
}
