@extends('layouts.app')

@section('title', $team->exists ? 'Edit Procurement Team' : 'Add Procurement Team')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Procurement</li>
    <li class="breadcrumb-item"><a href="{{ route('procurement.procurement-teams.index') }}" class="text-decoration-none text-muted">Procurement Teams</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $team->exists ? 'Edit' : 'Create' }}</li>
@endsection

@section('content')
<x-page-header :title="$team->exists ? 'Edit Team: '.$team->name : 'Add Procurement Team'" description="Define team membership and warehouse/category procurement responsibilities." />

<div class="scm-card p-3 p-md-4" style="max-width: 960px;">
    <form method="POST" action="{{ $team->exists ? route('procurement.procurement-teams.update', $team) : route('procurement.procurement-teams.store') }}">
        @csrf
        @if ($team->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-4">
                <x-form-input name="code" label="Team Code" :value="$team->code" placeholder="e.g. PRC-01" required maxlength="30" />
            </div>
            <div class="col-md-8">
                <x-form-input name="name" label="Team Name" :value="$team->name" placeholder="e.g. Central Procurement" required />
            </div>
            <div class="col-12">
                <div class="mb-3">
                    <label for="description" class="form-label">Description</label>
                    <textarea name="description" id="description" rows="2" class="form-control @error('description') is-invalid @enderror">{{ old('description', $team->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="col-md-6">
                <x-form-select name="team_lead_id" label="Team Lead" :options="$users->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->email.')'])" :value="$team->team_lead_id" placeholder="Select team lead" help="The lead is automatically kept as a team member." />
            </div>
        </div>

        <hr class="my-3">
        <h6 class="fw-semibold mb-1">Responsibilities</h6>
        <p class="text-muted small mb-3">Assign warehouses and item categories this team is responsible for procuring.</p>
        <div class="row">
            <div class="col-md-6">
                <div class="mb-3">
                    <label class="form-label">Warehouses</label>
                    <div class="border rounded p-2" style="max-height: 180px; overflow-y: auto;">
                        @forelse ($warehouses as $id => $name)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="warehouse_ids[]" value="{{ $id }}" id="wh_{{ $id }}" @checked(in_array($id, $warehouseIds))>
                                <label class="form-check-label small" for="wh_{{ $id }}">{{ $name }}</label>
                            </div>
                        @empty
                            <div class="text-muted small">No warehouses available.</div>
                        @endforelse
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="mb-3">
                    <label class="form-label">Item Categories</label>
                    <div class="border rounded p-2" style="max-height: 180px; overflow-y: auto;">
                        @forelse ($categories as $id => $name)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="category_ids[]" value="{{ $id }}" id="cat_{{ $id }}" @checked(in_array($id, $categoryIds))>
                                <label class="form-check-label small" for="cat_{{ $id }}">{{ $name }}</label>
                            </div>
                        @empty
                            <div class="text-muted small">No categories available.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <hr class="my-3">
        <h6 class="fw-semibold mb-1">Team Members</h6>
        <p class="text-muted small mb-3">Users who can prepare and manage purchase orders for this team.</p>
        <div class="mb-3">
            <div class="border rounded p-2" style="max-height: 220px; overflow-y: auto;">
                @foreach ($users as $user)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="member_ids[]" value="{{ $user->id }}" id="member_{{ $user->id }}" @checked(in_array($user->id, $memberIds))>
                        <label class="form-check-label small" for="member_{{ $user->id }}">
                            {{ $user->name }} <span class="text-muted">({{ $user->email }})</span>
                        </label>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $team->is_active))>
            <label class="form-check-label small fw-medium" for="is_active">Active</label>
        </div>

        <div class="d-flex gap-2 pt-2 border-top">
            <button type="submit" class="btn btn-primary btn-sm px-3">{{ $team->exists ? 'Update Team' : 'Create Team' }}</button>
            <a href="{{ route('procurement.procurement-teams.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
