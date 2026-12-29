@extends('layouts.app')

@section('title', $user->exists ? 'Edit User' : 'Add User')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">System Settings</li>
    <li class="breadcrumb-item"><a href="{{ route('users.index') }}" class="text-decoration-none text-muted">User Access</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $user->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$user->exists ? 'Edit User: '.$user->name : 'Add User'" description="Assign role, access scope, and optional warehouse-level access." />

<div class="scm-card p-3 p-md-4" style="max-width: 820px;">
    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($user->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-6">
                <x-form-input name="name" label="Full Name" :value="$user->name" required />
            </div>
            <div class="col-md-6">
                <x-form-input name="username" label="Username" :value="$user->username" required />
            </div>
            <div class="col-md-6">
                <x-form-input name="email" label="Email Address" type="email" :value="$user->email" required />
            </div>
            <div class="col-md-6">
                <x-form-input name="phone" label="Phone Number" :value="$user->phone" />
            </div>

            @unless ($user->exists)
                <div class="col-md-6">
                    <x-form-input name="password" label="Password" type="password" required help="Minimum 8 characters." />
                </div>
                <div class="col-md-6">
                    <x-form-input name="password_confirmation" label="Confirm Password" type="password" required />
                </div>
            @endunless

            <div class="col-md-6">
                <x-form-select name="role" label="Role" :options="$roles" :value="$assignedRole" required placeholder="Select role" />
            </div>
            <div class="col-md-6">
                <x-form-select name="access_scope" label="Access Scope" :options="$scopes" :value="$user->access_scope?->value ?? $user->access_scope" required placeholder="" />
            </div>
            <div class="col-12">
                <div id="warehouseAccessPanel" class="mb-3 p-3 rounded border bg-light {{ in_array(old('access_scope', $user->access_scope?->value ?? $user->access_scope), ['warehouse', 'branch'], true) ? '' : 'd-none' }}">
                    <label class="form-label mb-2">Assigned Warehouses</label>
                    <div class="row g-2">
                        @forelse ($warehouses as $wh)
                            <div class="col-md-6 col-lg-4">
                                <div class="form-check">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        name="warehouse_ids[]"
                                        value="{{ $wh->id }}"
                                        id="wh_{{ $wh->id }}"
                                        data-wh-type="{{ $wh->type?->value ?? $wh->type }}"
                                        @checked(in_array($wh->id, old('warehouse_ids', $assignedWarehouseIds), true))
                                    >
                                    <label class="form-check-label small" for="wh_{{ $wh->id }}">{{ $wh->code }} — {{ $wh->name }}</label>
                                </div>
                            </div>
                        @empty
                            <div class="col-12 text-muted small">No warehouses available yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="profile_image" class="form-label">Profile Image (Optional)</label>
                    <input type="file" name="profile_image" id="profile_image" class="form-control @error('profile_image') is-invalid @enderror" accept="image/*">
                    @error('profile_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $user->is_active)) @disabled($user->exists && auth()->id() === $user->id)>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
            @if ($user->exists && auth()->id() === $user->id)
                <input type="hidden" name="is_active" value="1">
            @endif
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $user->exists ? 'Update User' : 'Create User' }}</button>
            <a href="{{ route('users.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
