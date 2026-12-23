@extends('layouts.app')

@section('title', 'Currencies')

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">Master Setup</li>
    <li class="breadcrumb-item active" aria-current="page">Currencies</li>
@endsection

@section('content')
<x-page-header title="Currencies" description="Maintain currencies, precision, exchange rates, and the system default currency.">
    <x-slot:actions>
        @can('currencies.create')
            <a href="{{ route('currencies.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Currency
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="scm-card">
    <div class="p-3 border-bottom">
        <form method="GET" action="{{ route('currencies.index') }}" class="row g-2 align-items-center">
            <div class="col-md-5 col-lg-4">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search code, name, or symbol...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                @if ($search !== '' || $status)
                    <a href="{{ route('currencies.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table scm-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Symbol</th>
                    <th>Precision</th>
                    <th>Exchange Rate</th>
                    <th>Default</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($currencies as $currency)
                    <tr>
                        <td class="fw-semibold">{{ $currency->code }}</td>
                        <td>{{ $currency->name }}</td>
                        <td>{{ $currency->symbol }}</td>
                        <td>{{ $currency->decimal_precision }}</td>
                        <td class="text-muted">{{ number_format((float) $currency->exchange_rate, 6) }}</td>
                        <td>
                            @if ($currency->is_default)
                                <span class="scm-badge scm-badge-primary">Default</span>
                            @elseif (auth()->user()->can('currencies.edit'))
                                <form action="{{ route('currencies.set-default', $currency) }}" method="POST" class="d-inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Set Default</button>
                                </form>
                            @else
                                <span class="text-muted small">&mdash;</span>
                            @endif
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <x-status-badge :active="$currency->is_active" :target="'currency-'.$currency->id" />
                                @can('currencies.edit')
                                    @unless ($currency->is_default)
                                        <div class="form-check form-switch mb-0">
                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                role="switch"
                                                @checked($currency->is_active)
                                                data-toggle-status-url="{{ route('currencies.toggle-status', $currency) }}"
                                                data-status-target="currency-{{ $currency->id }}"
                                                title="Toggle active status"
                                            >
                                        </div>
                                    @endunless
                                @endcan
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('currencies.show', $currency) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                            @can('currencies.edit')
                                <a href="{{ route('currencies.edit', $currency) }}" class="btn btn-sm btn-light border" title="Edit"><i class="bi bi-pencil"></i></a>
                            @endcan
                            @can('currencies.delete')
                                @unless ($currency->is_default)
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-light border text-danger"
                                        title="Delete"
                                        data-confirm-action="{{ route('currencies.destroy', $currency) }}"
                                        data-confirm-title="Delete Currency"
                                        data-confirm-message="Are you sure you want to delete {{ $currency->code }}?"
                                        data-confirm-button="Delete"
                                    ><i class="bi bi-trash"></i></button>
                                @endunless
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8"><x-empty-state icon="bi-currency-exchange" title="No currencies found" /></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($currencies->hasPages())
        <div class="px-3 py-2 border-top">{{ $currencies->links() }}</div>
    @endif
</div>
@endsection
