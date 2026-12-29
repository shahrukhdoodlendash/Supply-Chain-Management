<?php

namespace App\Models;

use App\Enums\AccessScope;
use App\Enums\WarehouseType;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'password',
        'profile_image',
        'access_scope',
        'is_active',
        'last_login_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'access_scope' => AccessScope::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return BelongsToMany<Warehouse, $this>
     */
    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'user_warehouse_access')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Warehouse, $this>
     */
    public function managedWarehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class, 'manager_id');
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin');
    }

    /**
     * Warehouse IDs this user may access, or null for unrestricted
     * (organization-wide) access. Branch-scoped users are limited to
     * assigned warehouses of type "branch"; warehouse-scoped users to
     * all assigned warehouses.
     *
     * @return list<int>|null
     */
    public function accessibleWarehouseIds(): ?array
    {
        // access_scope is NOT NULL DEFAULT 'organization' in the database,
        // but a freshly created (not yet refreshed) model instance can hold
        // null. Treat null the same as Organization, matching the DB default.
        if ($this->access_scope === null || $this->access_scope === AccessScope::Organization) {
            return null;
        }

        return $this->warehouses()
            ->when($this->access_scope === AccessScope::Branch, fn ($q) => $q->where('warehouses.type', WarehouseType::Branch->value))
            ->pluck('warehouses.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Whether the user may access the given warehouse. A null warehouse
     * id means "no warehouse context" and is always allowed.
     */
    public function canAccessWarehouse(?int $warehouseId): bool
    {
        if ($warehouseId === null) {
            return true;
        }

        $ids = $this->accessibleWarehouseIds();

        return $ids === null || in_array($warehouseId, $ids, true);
    }

    public function getProfileImageUrlAttribute(): ?string
    {
        if (! $this->profile_image) {
            return null;
        }

        return Storage::disk('public')->url($this->profile_image);
    }
}
