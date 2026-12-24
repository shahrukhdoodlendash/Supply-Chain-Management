<?php

namespace App\Models;

use App\Enums\ItemClassification;
use App\Enums\ItemLifecycleStatus;
use App\Enums\ItemRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Item extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'sku',
        'name',
        'description',
        'category_id',
        'unit_id',
        'classification',
        'image_path',
        'barcode',
        'brand',
        'item_role',
        'parent_item_id',
        'parent_unit_factor',
        'packaging_content_item_id',
        'pack_break_quantity',
        'pack_size_quantity',
        'pack_size_unit_id',
        'net_weight',
        'gross_weight',
        'weight_unit_id',
        'purchase_unit_id',
        'purchase_conversion_factor',
        'default_sale_price',
        'lifecycle_status',
        'min_stock_level',
        'reorder_level',
        'max_stock_level',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'classification' => ItemClassification::class,
            'item_role' => ItemRole::class,
            'lifecycle_status' => ItemLifecycleStatus::class,
            'parent_unit_factor' => 'decimal:6',
            'pack_break_quantity' => 'decimal:6',
            'pack_size_quantity' => 'decimal:3',
            'net_weight' => 'decimal:3',
            'gross_weight' => 'decimal:3',
            'purchase_conversion_factor' => 'decimal:6',
            'default_sale_price' => 'decimal:4',
            'min_stock_level' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'max_stock_level' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<ItemCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function parentItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'parent_item_id');
    }

    /**
     * @return HasMany<Item, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Item::class, 'parent_item_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function packagingContentItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'packaging_content_item_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function packSizeUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'pack_size_unit_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function weightUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'weight_unit_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    /**
     * @return HasMany<ItemParTarget, $this>
     */
    public function parTargets(): HasMany
    {
        return $this->hasMany(ItemParTarget::class);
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
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return MorphMany<ActivityLog, $this>
     */
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest();
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return Storage::disk('public')->url($this->image_path);
    }

    public function isReferenced(): bool
    {
        return $this->parTargets()->withTrashed()->exists();
    }
}
