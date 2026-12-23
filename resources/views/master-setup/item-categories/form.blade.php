@extends('layouts.app')

@section('title', $category->exists ? 'Edit Category' : 'Add Category')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item"><a href="{{ route('item-categories.index') }}" class="text-decoration-none text-muted">Item Categories</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $category->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$category->exists ? 'Edit Category: '.$category->name : 'Add Category'" description="Configure item category and optional parent hierarchy." />

<div class="scm-card p-3 p-md-4" style="max-width: 680px;">
    <form method="POST" action="{{ $category->exists ? route('item-categories.update', $category) : route('item-categories.store') }}">
        @csrf
        @if ($category->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-4">
                <x-form-input name="code" label="Category Code" :value="$category->code" placeholder="e.g., ELEC" required maxlength="30" />
            </div>
            <div class="col-md-8">
                <x-form-input name="name" label="Category Name" :value="$category->name" required />
            </div>
            <div class="col-md-12">
                <x-form-select name="parent_id" label="Parent Category (Optional)" :options="$parents" :value="$category->parent_id" placeholder="Top-level category" />
            </div>
        </div>

        <div class="mb-3">
            <label for="description" class="form-label">Description</label>
            <textarea name="description" id="description" rows="2" class="form-control">{{ old('description', $category->description) }}</textarea>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $category->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $category->exists ? 'Update Category' : 'Create Category' }}</button>
            <a href="{{ route('item-categories.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
