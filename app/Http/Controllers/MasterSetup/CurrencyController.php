<?php

namespace App\Http\Controllers\MasterSetup;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Services\ActivityLogger;
use App\Services\CurrencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CurrencyController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('currencies.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $sort = in_array($request->input('sort'), ['code', 'name', 'exchange_rate', 'is_active', 'created_at'], true)
            ? $request->input('sort')
            : 'code';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $currencies = Currency::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('symbol', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('is_default')
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        return view('master-setup.currencies.index', compact('currencies', 'search', 'status', 'sort', 'direction'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('currencies.create'), 403);

        return view('master-setup.currencies.form', ['currency' => new Currency(['decimal_precision' => 2, 'exchange_rate' => 1, 'is_active' => true])]);
    }

    public function store(Request $request, CurrencyService $currencyService, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('currencies.create'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10', 'alpha_num', Rule::unique('currencies', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:15'],
            'decimal_precision' => ['required', 'integer', 'min:0', 'max:6'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $validated['is_active'] = $request->boolean('is_active', true);
        $makeDefault = $request->boolean('is_default');
        $validated['is_default'] = false;

        if ($makeDefault) {
            $validated['is_active'] = true;
        }

        $currency = Currency::create($validated);

        if ($makeDefault) {
            $currencyService->setDefault($currency);
        } else {
            $logger->log('currencies', 'create', "Created currency {$currency->code} ({$currency->name}).", $currency);
        }

        return redirect()->route('currencies.index')->with('success', "Currency {$currency->code} created successfully.");
    }

    public function show(Request $request, Currency $currency): View
    {
        abort_unless($request->user()->can('currencies.view'), 403);

        return view('master-setup.currencies.show', compact('currency'));
    }

    public function edit(Request $request, Currency $currency): View
    {
        abort_unless($request->user()->can('currencies.edit'), 403);

        return view('master-setup.currencies.form', compact('currency'));
    }

    public function update(Request $request, Currency $currency, CurrencyService $currencyService, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('currencies.edit'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10', 'alpha_num', Rule::unique('currencies', 'code')->ignore($currency->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:15'],
            'decimal_precision' => ['required', 'integer', 'min:0', 'max:6'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $validated['is_active'] = $currency->is_default ? true : $request->boolean('is_active');
        $makeDefault = $request->boolean('is_default');

        $currency->update(collect($validated)->except('is_default')->all());

        if ($makeDefault && ! $currency->is_default) {
            $currencyService->setDefault($currency);
        }

        $logger->log('currencies', 'update', "Updated currency {$currency->code}.", $currency);

        return redirect()->route('currencies.index')->with('success', "Currency {$currency->code} updated successfully.");
    }

    public function setDefault(Request $request, Currency $currency, CurrencyService $currencyService): RedirectResponse
    {
        abort_unless($request->user()->can('currencies.edit'), 403);

        $currencyService->setDefault($currency);

        return back()->with('success', "{$currency->code} is now the default currency.");
    }

    public function toggleStatus(Request $request, Currency $currency, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('currencies.edit'), 403);

        if ($currency->is_default) {
            $message = 'The default currency cannot be deactivated.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $currency->is_active;
        $currency->update(['is_active' => $newState]);

        $logger->log('currencies', 'status_change', ($newState ? 'Activated' : 'Deactivated')." currency {$currency->code}.", $currency);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Currency {$currency->code} status updated.");
    }

    public function destroy(Request $request, Currency $currency, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('currencies.delete'), 403);

        if ($currency->isReferenced()) {
            return back()->with('error', "Currency {$currency->code} cannot be deleted because it is set as default or referenced by the system.");
        }

        $code = $currency->code;
        $currency->delete();
        $logger->log('currencies', 'delete', "Deleted currency {$code}.");

        return redirect()->route('currencies.index')->with('success', "Currency {$code} deleted successfully.");
    }
}
