<?php

namespace App\Models;

use App\Enums\TransferStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarehouseTransfer extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'transfer_number',
        'source_warehouse_id',
        'destination_warehouse_id',
        'transfer_date',
        'expected_arrival_date',
        'reason',
        'status',
        'notes',
        'requested_by',
        'approved_by',
        'dispatched_by',
        'received_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'expected_arrival_date' => 'date',
            'status' => TransferStatus::class,
        ];
    }

    /**
     * @param  Builder<WarehouseTransfer>  $query
     * @return Builder<WarehouseTransfer>
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', TransferStatus::Draft);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<WarehouseTransferItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WarehouseTransferItem::class);
    }

    /**
     * Transfer In documents receiving this transfer at a branch.
     *
     * @return HasMany<TransferIn, $this>
     */
    public function transferIns(): HasMany
    {
        return $this->hasMany(TransferIn::class);
    }

    public function isEditable(): bool
    {
        return $this->status === TransferStatus::Draft;
    }
}
