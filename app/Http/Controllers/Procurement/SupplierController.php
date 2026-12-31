<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\SupplierType;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Currency;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('suppliers.view'), 403);

        $search = trim((string) $request->input('search', ''));
        $type = $request->input('type');
        $status = $request->input('status');

        $suppliers = Supplier::query()
            ->with(['city', 'currency'])
            ->withCount(['assignments', 'supplierItems', 'purchaseOrders'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('legal_name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('procurement.suppliers.index', [
            'suppliers' => $suppliers,
            'types' => SupplierType::options(),
            'filters' => compact('search', 'type', 'status'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('suppliers.create'), 403);

        return view('procurement.suppliers.form', [
            'supplier' => new Supplier(['type' => SupplierType::Other, 'is_active' => true]),
            ...$this->formData(),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('suppliers.create'), 403);

        $validated = $this->validateSupplier($request);
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['created_by'] = $request->user()->id;
        $validated['updated_by'] = $request->user()->id;

        if (blank($validated['code'] ?? null)) {
            $validated['code'] = $this->nextCode();
        } else {
            $validated['code'] = strtoupper(trim($validated['code']));
        }

        $supplier = Supplier::create($validated);
        $logger->log('suppliers', 'create', "Created supplier {$supplier->code} — {$supplier->name}.", $supplier);

        return redirect()->route('procurement.suppliers.show', $supplier)->with('success', "Supplier {$supplier->name} created successfully.");
    }

    public function show(Request $request, Supplier $supplier): View
    {
        abort_unless($request->user()->can('suppliers.view'), 403);

        $supplier->load([
            'city',
            'currency',
            'assignments.warehouse',
            'assignments.category',
            'supplierItems.item.unit',
            'supplierItems.currency',
            'creator',
            'updater',
        ]);

        // MariaDB 10.6 cannot run constrained eager loads (window functions);
        // fetch the latest 20 POs with a plain LIMIT instead.
        $supplier->setRelation(
            'purchaseOrders',
            $supplier->purchaseOrders()->with(['warehouse', 'currency'])->latest()->limit(20)->get()
        );

        return view('procurement.suppliers.show', compact('supplier'));
    }

    public function edit(Request $request, Supplier $supplier): View
    {
        abort_unless($request->user()->can('suppliers.edit'), 403);

        return view('procurement.suppliers.form', [
            'supplier' => $supplier,
            ...$this->formData(),
        ]);
    }

    public function update(Request $request, Supplier $supplier, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('suppliers.edit'), 403);

        $validated = $this->validateSupplier($request, $supplier);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['updated_by'] = $request->user()->id;

        if (filled($validated['code'] ?? null)) {
            $validated['code'] = strtoupper(trim($validated['code']));
        } else {
            unset($validated['code']);
        }

        $supplier->update($validated);
        $logger->log('suppliers', 'update', "Updated supplier {$supplier->code} — {$supplier->name}.", $supplier);

        return redirect()->route('procurement.suppliers.show', $supplier)->with('success', 'Supplier updated successfully.');
    }

    public function toggleStatus(Request $request, Supplier $supplier, ActivityLogger $logger): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('suppliers.edit'), 403);

        $newState = $request->has('is_active') ? $request->boolean('is_active') : ! $supplier->is_active;
        $supplier->update(['is_active' => $newState, 'updated_by' => $request->user()->id]);

        $logger->log('suppliers', 'status_change', ($newState ? 'Activated' : 'Deactivated')." supplier {$supplier->code}.", $supplier);

        if ($request->expectsJson()) {
            return response()->json(['is_active' => $newState, 'message' => 'Status updated.']);
        }

        return back()->with('success', "Supplier {$supplier->name} status updated.");
    }

    public function destroy(Request $request, Supplier $supplier, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('suppliers.delete'), 403);

        if ($supplier->isReferenced()) {
            return back()->with('error', "Supplier {$supplier->code} cannot be deleted because it is referenced by assignments, sourcing records, or purchase orders.");
        }

        $code = $supplier->code;
        $supplier->delete();
        $logger->log('suppliers', 'delete', "Deleted supplier {$code}.");

        return redirect()->route('procurement.suppliers.index')->with('success', "Supplier {$code} deleted successfully.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSupplier(Request $request, ?Supplier $supplier = null): array
    {
        return $request->validate([
            'code' => ['nullable', 'string', 'max:30', Rule::unique('suppliers', 'code')->ignore($supplier?->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:180'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'type' => ['required', Rule::enum(SupplierType::class)],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'alt_phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'string', 'max:200'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'business_registration_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city_id' => ['nullable', 'exists:cities,id'],
            'country' => ['nullable', 'string', 'max:100'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'payment_terms' => ['nullable', 'string', 'max:120'],
            'credit_period_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function nextCode(): string
    {
        $latest = Supplier::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'SUP-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'types' => SupplierType::options(),
            'cities' => City::query()->active()->orderBy('name')->pluck('name', 'id'),
            'currencies' => Currency::query()->active()->orderBy('code')->pluck('code', 'id'),
        ];
    }
}
