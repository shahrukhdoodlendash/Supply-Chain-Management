@extends('layouts.app')

@section('title', $branch->exists ? 'Edit Branch' : 'Add Branch')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Branch Operations</li>
    <li class="breadcrumb-item"><a href="{{ route('branches.index') }}" class="text-decoration-none text-muted">Branches</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $branch->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$branch->exists ? 'Edit Branch: '.$branch->code : 'Add Branch'" description="Configure branch identity, contact information, and optional manager. Employee access is managed on the branch details page." />

<div class="scm-card p-3 p-md-4">
    <form method="POST" action="{{ $branch->exists ? route('branches.update', $branch) : route('branches.store') }}">
        @csrf
        @if ($branch->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-4">
                <x-form-input name="code" label="Branch Code" :value="$branch->code" placeholder="e.g., BR-001" required maxlength="30" />
            </div>
            <div class="col-md-8">
                <x-form-input name="name" label="Branch Name" :value="$branch->name" required />
            </div>
            <div class="col-md-6">
                <x-form-select name="manager_id" label="Branch Manager (Optional)" :options="$managers" :value="$branch->manager_id" placeholder="Unassigned" />
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label class="form-label">Branch Type</label>
                    <div class="form-control-plaintext small text-muted">Branch — fixed for records managed here.</div>
                </div>
            </div>
            <div class="col-md-4">
                <x-form-input name="contact_person" label="Contact Person" :value="$branch->contact_person" />
            </div>
            <div class="col-md-4">
                <x-form-input name="contact_number" label="Contact Number" :value="$branch->contact_number" />
            </div>
            <div class="col-md-4">
                <x-form-input name="email" label="Email Address" type="email" :value="$branch->email" />
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="address" class="form-label">Address</label>
                    <textarea name="address" id="address" rows="2" class="form-control">{{ old('address', $branch->address) }}</textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label for="description" class="form-label">Description</label>
                    <textarea name="description" id="description" rows="2" class="form-control">{{ old('description', $branch->description) }}</textarea>
                </div>
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $branch->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $branch->exists ? 'Update Branch' : 'Create Branch' }}</button>
            <a href="{{ $branch->exists ? route('branches.show', $branch) : route('branches.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
