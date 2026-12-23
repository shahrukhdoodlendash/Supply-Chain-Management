@extends('layouts.app')

@section('title', 'My Profile')

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">My Profile</li>
@endsection

@section('content')
<x-page-header title="My Profile" description="Manage your personal information and account password." />

<div class="row g-3">
    <div class="col-lg-7">
        <div class="scm-card p-3 p-md-4">
            <h6 class="fw-semibold mb-3">Account Information</h6>
            <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="row">
                    <div class="col-md-6">
                        <x-form-input name="name" label="Full Name" :value="$user->name" required />
                    </div>
                    <div class="col-md-6">
                        <x-form-input name="email" label="Email Address" type="email" :value="$user->email" required />
                    </div>
                    <div class="col-md-6">
                        <x-form-input name="phone" label="Phone Number" :value="$user->phone" />
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="profile_image" class="form-label">Profile Image</label>
                            <input type="file" name="profile_image" id="profile_image" class="form-control @error('profile_image') is-invalid @enderror" accept="image/*">
                            @error('profile_image')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                    <div class="small text-muted">
                        Role: <span class="fw-medium text-dark">{{ $user->roles->pluck('name')->join(', ') ?: 'None' }}</span>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm px-3">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="scm-card p-3 p-md-4">
            <h6 class="fw-semibold mb-3">Change Password</h6>
            <form action="{{ route('profile.password') }}" method="POST">
                @csrf
                @method('PUT')
                <x-form-input name="current_password" label="Current Password" type="password" required />
                <x-form-input name="password" label="New Password" type="password" required help="Minimum 8 characters." />
                <x-form-input name="password_confirmation" label="Confirm New Password" type="password" required />
                <button type="submit" class="btn btn-outline-primary btn-sm px-3">Update Password</button>
            </form>
        </div>
    </div>
</div>
@endsection
