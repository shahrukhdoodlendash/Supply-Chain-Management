<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Warehouse/branch access enforcement for controllers.
 *
 * Organization-scoped users are unrestricted. Warehouse- and
 * branch-scoped users may only touch records belonging to their
 * assigned warehouses (see User::accessibleWarehouseIds()).
 *
 * Use scopeQueryToAccessibleWarehouses() on list queries and
 * abortUnlessWarehouseAccess() on record-level actions. These checks
 * are additive to permission checks — they never replace them.
 */
trait AuthorizesWarehouseAccess
{
    /**
     * Constrain a query to warehouses the current user may access.
     * No-op for organization-scoped users.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function scopeQueryToAccessibleWarehouses(Builder $query, string $column = 'warehouse_id'): Builder
    {
        $ids = $this->accessibleWarehouseIds();

        if ($ids === null) {
            return $query;
        }

        return $query->whereIn($column, $ids === [] ? [0] : $ids);
    }

    /**
     * Constrain a Warehouse-model query to accessible warehouses.
     *
     * @param  Builder<Warehouse>  $query
     * @return Builder<Warehouse>
     */
    protected function scopeWarehouseOptionsQuery(Builder $query): Builder
    {
        $ids = $this->accessibleWarehouseIds();

        if ($ids === null) {
            return $query;
        }

        return $query->whereIn('id', $ids === [] ? [0] : $ids);
    }

    /**
     * Abort with 403 when the user may not access the given warehouse.
     */
    protected function abortUnlessWarehouseAccess(Request $request, ?int $warehouseId): void
    {
        abort_unless($request->user()?->canAccessWarehouse($warehouseId) ?? false, 403);
    }

    /**
     * Abort unless the user may access the warehouse(s) referenced by
     * the request input (e.g. a warehouse_id filter or form field).
     * When no warehouse is supplied, nothing is enforced.
     */
    protected function abortUnlessRequestWarehouseAccess(Request $request, string $input = 'warehouse_id'): void
    {
        $warehouseId = $request->input($input);

        if ($warehouseId === null || $warehouseId === '') {
            return;
        }

        $this->abortUnlessWarehouseAccess($request, (int) $warehouseId);
    }

    /**
     * @return list<int>|null
     */
    protected function accessibleWarehouseIds(): ?array
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->accessibleWarehouseIds();
    }
}
