<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class QcChecklistTemplate extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'description',
        'item_category_id',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<QcChecklistTemplate>  $query
     * @return Builder<QcChecklistTemplate>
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
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /**
     * @return HasMany<QcChecklistTemplateItem, $this>
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(QcChecklistTemplateItem::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<QcChecklistTemplateAssignment, $this>
     */
    public function itemAssignments(): HasMany
    {
        return $this->hasMany(QcChecklistTemplateAssignment::class);
    }

    /**
     * @return HasMany<QcInspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(QcInspection::class);
    }

    /**
     * Resolve the applicable template for an item: explicit item assignment
     * first, then category match, then null.
     */
    public static function resolveFor(Item $item): ?self
    {
        $assigned = static::active()
            ->whereHas('itemAssignments', fn (Builder $q) => $q->where('item_id', $item->id))
            ->with('checklistItems')
            ->first();

        if ($assigned) {
            return $assigned;
        }

        if ($item->category_id) {
            return static::active()
                ->where('item_category_id', $item->category_id)
                ->with('checklistItems')
                ->first();
        }

        return null;
    }
}
