<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('permissions.view'), 403);

        $roles = Role::query()->with('permissions')->orderByDesc('is_system')->orderBy('name')->get();
        $selectedRole = $request->filled('role_id')
            ? $roles->firstWhere('id', (int) $request->input('role_id'))
            : $roles->firstWhere('name', '!=', 'Super Admin') ?? $roles->first();

        $permissionsByModule = Permission::query()
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->groupBy('module');

        $assignedPermissions = $selectedRole
            ? $selectedRole->permissions->pluck('name')->all()
            : [];

        return view('settings.permissions.index', compact('roles', 'selectedRole', 'permissionsByModule', 'assignedPermissions'));
    }

    public function sync(Request $request, Role $role, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('permissions.assign'), 403);

        if ($role->is_system) {
            return back()->with('error', 'Super Admin always retains full system permissions.');
        }

        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ]);

        $role->syncPermissions($validated['permissions'] ?? []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $logger->log('permissions', 'assign', "Updated permissions for role {$role->name}.", $role);

        return redirect()
            ->route('permissions.index', ['role_id' => $role->id])
            ->with('success', "Permissions updated for {$role->name}.");
    }
}
