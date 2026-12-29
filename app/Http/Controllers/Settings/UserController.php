<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AccessScope;
use App\Enums\WarehouseType;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('users.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $role = $request->input('role');
        $status = $request->input('status');
        $scope = $request->input('access_scope');

        $users = User::query()
            ->with(['roles', 'warehouses'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($role, fn ($q) => $q->role($role))
            ->when($scope, fn ($q) => $q->where('access_scope', $scope))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $roles = Role::query()->orderBy('name')->pluck('name', 'name');
        $scopes = AccessScope::options();

        return view('settings.users.index', compact('users', 'roles', 'scopes', 'search', 'role', 'status', 'scope'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('users.create'), 403);

        return view('settings.users.form', [
            'user' => new User(['access_scope' => AccessScope::Warehouse, 'is_active' => true]),
            'roles' => Role::query()->where('is_active', true)->orderBy('name')->pluck('name', 'name'),
            'scopes' => AccessScope::options(),
            'warehouses' => Warehouse::query()->active()->orderBy('name')->get(),
            'assignedWarehouseIds' => [],
            'assignedRole' => null,
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('users.create'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:100', Rule::unique('users', 'username')->whereNull('deleted_at')],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'access_scope' => ['required', Rule::enum(AccessScope::class)],
            'warehouse_ids' => ['nullable', 'array'],
            'warehouse_ids.*' => ['integer', 'exists:warehouses,id', $this->branchWarehouseRule($request)],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validated['role'] === 'Super Admin' && ! $request->user()->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can assign the Super Admin role.');
        }

        $imagePath = null;
        if ($request->hasFile('profile_image')) {
            $imagePath = $request->file('profile_image')->store('avatars', 'public');
        }

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => $validated['password'],
            'profile_image' => $imagePath,
            'access_scope' => $validated['access_scope'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        $user->syncRoles([$validated['role']]);

        if (in_array($validated['access_scope'], [AccessScope::Warehouse->value, AccessScope::Branch->value], true)) {
            $user->warehouses()->sync($this->syncableWarehouseIds($request, $validated['warehouse_ids'] ?? []));
        }

        $logger->log('users', 'create', "Created user {$user->name} ({$user->email}) with role {$validated['role']}.", $user);

        return redirect()->route('users.index')->with('success', "User {$user->name} created successfully.");
    }

    public function show(Request $request, User $user): View
    {
        abort_unless($request->user()->can('users.view'), 403);

        $user->load(['roles.permissions', 'warehouses', 'managedWarehouses']);

        return view('settings.users.show', compact('user'));
    }

    public function edit(Request $request, User $user): View
    {
        abort_unless($request->user()->can('users.edit'), 403);

        return view('settings.users.form', [
            'user' => $user,
            'roles' => Role::query()->orderBy('name')->pluck('name', 'name'),
            'scopes' => AccessScope::options(),
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
            'assignedWarehouseIds' => $user->warehouses()->pluck('warehouses.id')->all(),
            'assignedRole' => $user->roles->first()?->name,
        ]);
    }

    public function update(Request $request, User $user, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('users.edit'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:100', Rule::unique('users', 'username')->ignore($user->id)->whereNull('deleted_at')],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)->whereNull('deleted_at')],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'access_scope' => ['required', Rule::enum(AccessScope::class)],
            'warehouse_ids' => ['nullable', 'array'],
            'warehouse_ids.*' => ['integer', 'exists:warehouses,id', $this->branchWarehouseRule($request)],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validated['role'] === 'Super Admin' && ! $request->user()->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can assign the Super Admin role.');
        }

        $isActive = $request->user()->id === $user->id ? true : $request->boolean('is_active');

        $payload = [
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'access_scope' => $validated['access_scope'],
            'is_active' => $isActive,
        ];

        if ($request->hasFile('profile_image')) {
            if ($user->profile_image) {
                Storage::disk('public')->delete($user->profile_image);
            }
            $payload['profile_image'] = $request->file('profile_image')->store('avatars', 'public');
        }

        $user->update($payload);
        $user->syncRoles([$validated['role']]);

        if (in_array($validated['access_scope'], [AccessScope::Warehouse->value, AccessScope::Branch->value], true)) {
            $user->warehouses()->sync($this->syncableWarehouseIds($request, $validated['warehouse_ids'] ?? []));
        } else {
            $user->warehouses()->detach();
        }

        $logger->log('users', 'update', "Updated user {$user->name} ({$user->email}).", $user);

        return redirect()->route('users.index')->with('success', "User {$user->name} updated successfully.");
    }

    /**
     * Validation rule restricting warehouse_ids to branch-type warehouses
     * when the branch access scope is selected.
     */
    private function branchWarehouseRule(Request $request): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request): void {
            if ($request->input('access_scope') !== AccessScope::Branch->value) {
                return;
            }

            $isBranch = Warehouse::query()
                ->whereKey((int) $value)
                ->where('type', WarehouseType::Branch->value)
                ->exists();

            if (! $isBranch) {
                $fail('Branch access can only be assigned to warehouses of type Branch.');
            }
        };
    }

    /**
     * Warehouse IDs safe to sync for the chosen scope. Branch scope is
     * additionally restricted to branch-type warehouses server-side.
     *
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function syncableWarehouseIds(Request $request, array $ids): array
    {
        $ids = array_map('intval', $ids);

        if ($request->input('access_scope') === AccessScope::Branch->value) {
            $ids = Warehouse::query()
                ->whereIn('id', $ids)
                ->where('type', WarehouseType::Branch->value)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $ids;
    }

    public function resetPassword(Request $request, User $user, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('users.edit'), 403);

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user->update(['password' => $validated['password']]);
        $logger->log('users', 'password_reset', "Reset password for user {$user->name}.", $user);

        return back()->with('success', "Password reset successfully for {$user->name}.");
    }

    public function toggleStatus(Request $request, User $user, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('users.edit'), 403);

        if ($request->user()->id === $user->id) {
            $message = 'You cannot deactivate your own account.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $user->is_active;
        $user->update(['is_active' => $newState]);

        $logger->log('users', 'status_change', ($newState ? 'Activated' : 'Deactivated')." user {$user->name}.", $user);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "User {$user->name} status updated.");
    }

    public function destroy(Request $request, User $user, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('users.delete'), 403);

        if ($request->user()->id === $user->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->isSuperAdmin() && ! $request->user()->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can delete a Super Admin account.');
        }

        $name = $user->name;
        $user->delete();
        $logger->log('users', 'delete', "Deleted user {$name}.");

        return redirect()->route('users.index')->with('success', "User {$name} deleted successfully.");
    }

    public function impersonate(Request $request, User $user, ActivityLogger $logger): RedirectResponse
    {
        $impersonator = $request->user();

        abort_unless($impersonator->can('users.impersonate'), 403);

        if ($request->session()->has('impersonator_id')) {
            return back()->with('error', 'You are already impersonating another user. Leave the current session first.');
        }

        if ($impersonator->id === $user->id) {
            return back()->with('error', 'You cannot impersonate your own account.');
        }

        if (! $user->is_active) {
            return back()->with('error', 'You cannot impersonate an inactive user.');
        }

        if ($user->isSuperAdmin() && ! $impersonator->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can impersonate a Super Admin account.');
        }

        $logger->log(
            'users',
            'impersonate_start',
            "{$impersonator->name} started impersonating {$user->name} ({$user->email}).",
            $user,
            ['impersonator_id' => $impersonator->id]
        );

        $request->session()->put('impersonator_id', $impersonator->id);
        $request->session()->put('impersonator_name', $impersonator->name);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('warning', "You are now impersonating {$user->name}.");
    }

    public function leaveImpersonation(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $impersonatorId = $request->session()->get('impersonator_id');

        if (! $impersonatorId) {
            return redirect()->route('dashboard');
        }

        $impersonatedUser = $request->user();
        $impersonator = User::query()->find($impersonatorId);

        $request->session()->forget(['impersonator_id', 'impersonator_name']);

        if (! $impersonator || ! $impersonator->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['login' => 'Original admin account is no longer active.']);
        }

        Auth::login($impersonator);
        $request->session()->regenerate();

        $logger->log(
            'users',
            'impersonate_end',
            "{$impersonator->name} stopped impersonating ".($impersonatedUser?->name ?? 'user').'.',
            $impersonatedUser
        );

        return redirect()->route('users.index')->with('success', "Returned to {$impersonator->name}'s session.");
    }
}
