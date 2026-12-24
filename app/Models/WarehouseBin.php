<?php

namespace App\Models;

use App\Enums\BinType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarehouseBin extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warehouse_id',
        'warehouse_zone_id',
        'warehouse_rack_id',
        'code',
        'name',
        'capacity',
        'capacity_unit_id',
        'bin_type',
        'description',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity' => 'decimal:3',
            'bin_type' => BinType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<WarehouseBin>  $query
     * @return Builder<WarehouseBin>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<WarehouseZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(WarehouseZone::class, 'warehouse_zone_id');
    }

    /**
     * @return BelongsTo<WarehouseRack, $this>
     */
    public function rack(): BelongsTo
    {
        return $this->belongsTo(WarehouseRack::class, 'warehouse_rack_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function capacityUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'capacity_unit_id');
    }

    /**
     * @return HasMany<StockBalance, $this>
     */
    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function fullCode(): string
    {
        return trim("{$this->zone?->code}-{$this->rack?->code}-{$this->code}", '-');
    }

    public function isReferenced(): bool
    {
        return $this->stockBalances()->exists()
            || $this->putaways()->exists();
    }

    /**
     * @return HasMany<Putaway, $this>
     */
    public function putaways(): HasMany
    {
        return $this->hasMany(Putaway::class);
    }
}
