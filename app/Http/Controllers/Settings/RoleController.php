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

class RoleController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('roles.view'), 403);

        $roles = Role::query()
            ->withCount(['users', 'permissions'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->paginate(20);

        return view('settings.roles.index', compact('roles'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('roles.create'), 403);

        $permissionsByModule = Permission::query()
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->groupBy('module');

        return view('settings.roles.form', [
            'role' => new Role(['is_active' => true]),
            'permissionsByModule' => $permissionsByModule,
            'assignedPermissions' => [],
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('roles.create'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ]);

        $role = Role::create([
            'name' => trim($validated['name']),
            'guard_name' => 'web',
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'is_system' => false,
        ]);

        if ($request->user()->can('permissions.assign')) {
            $role->syncPermissions($validated['permissions'] ?? []);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $logger->log('roles', 'create', "Created role {$role->name}.", $role);

        return redirect()->route('roles.index')->with('success', "Role {$role->name} created successfully.");
    }

    public function show(Request $request, Role $role): View
    {
        abort_unless($request->user()->can('roles.view'), 403);

        $role->load(['permissions', 'users']);
        $permissionsByModule = $role->permissions->groupBy('module');

        return view('settings.roles.show', compact('role', 'permissionsByModule'));
    }

    public function edit(Request $request, Role $role): View
    {
        abort_unless($request->user()->can('roles.edit'), 403);

        $permissionsByModule = Permission::query()
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->groupBy('module');

        return view('settings.roles.form', [
            'role' => $role,
            'permissionsByModule' => $permissionsByModule,
            'assignedPermissions' => $role->permissions->pluck('name')->all(),
        ]);
    }

    public function update(Request $request, Role $role, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('roles.edit'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ]);

        $name = $role->is_system ? $role->name : trim($validated['name']);
        $isActive = $role->is_system ? true : $request->boolean('is_active');

        $role->update([
            'name' => $name,
            'description' => $validated['description'] ?? null,
            'is_active' => $isActive,
        ]);

        if ($request->user()->can('permissions.assign') && ! $role->is_system) {
            $role->syncPermissions($validated['permissions'] ?? []);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $logger->log('roles', 'update', "Updated role {$role->name}.", $role);

        return redirect()->route('roles.index')->with('success', "Role {$role->name} updated successfully.");
    }

    public function destroy(Request $request, Role $role, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('roles.delete'), 403);

        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', "Role {$role->name} cannot be deleted because it is assigned to active users.");
        }

        $name = $role->name;
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $logger->log('roles', 'delete', "Deleted role {$name}.");

        return redirect()->route('roles.index')->with('success', "Role {$name} deleted successfully.");
    }
}
