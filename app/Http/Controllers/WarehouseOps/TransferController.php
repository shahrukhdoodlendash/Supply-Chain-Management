<?php

namespace App\Http\Controllers\WarehouseOps;

use App\Enums\TransferStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseBin;
use App\Models\WarehouseTransfer;
use App\Services\ActivityLogger;
use App\Services\TransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TransferController extends Controller
{
    use AuthorizesWarehouseAccess;

    public function __construct(private readonly TransferService $transfers) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('transfers.view'), 403);

        $accessibleIds = $this->accessibleWarehouseIds();

        $transfers = WarehouseTransfer::query()
            ->with(['sourceWarehouse', 'destinationWarehouse', 'requester', 'items.item'])
            ->withCount('items')
            ->when($accessibleIds !== null, fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('source_warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds)
                ->orWhereIn('destination_warehouse_id', $accessibleIds === [] ? [0] : $accessibleIds)))
            ->when($request->input('search'), fn ($q, $s) => $q->where('transfer_number', 'like', "%{$s}%"))
            ->when($request->integer('source_warehouse_id'), fn ($q, $id) => $q->where('source_warehouse_id', $id))
            ->when($request->integer('destination_warehouse_id'), fn ($q, $id) => $q->where('destination_warehouse_id', $id))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('warehouse.transfers.index', [
            'transfers' => $transfers,
            'statuses' => TransferStatus::options(),
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'filters' => $request->only(['search', 'source_warehouse_id', 'destination_warehouse_id', 'status']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('transfers.create'), 403);

        return view('warehouse.transfers.form', [
            'transfer' => new WarehouseTransfer,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->get(['id', 'sku', 'name'])->keyBy('id'),
            'units' => Unit::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.create'), 403);
        $this->abortUnlessWarehouseAccess($request, $request->integer('source_warehouse_id') ?: null);
        $this->abortUnlessWarehouseAccess($request, $request->integer('destination_warehouse_id') ?: null);

        $validated = $request->validate([
            'source_warehouse_id' => ['required', 'exists:warehouses,id', 'different:destination_warehouse_id'],
            'destination_warehouse_id' => ['required', 'exists:warehouses,id'],
            'transfer_date' => ['required', 'date'],
            'expected_arrival_date' => ['nullable', 'date', 'after_or_equal:transfer_date'],
            'reason' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.unit_id' => ['nullable', 'exists:units,id'],
            'items.*.inventory_batch_id' => ['nullable', 'exists:inventory_batches,id'],
            'items.*.source_bin_id' => ['nullable', 'exists:warehouse_bins,id'],
            'items.*.requested_quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $transfer = DB::transaction(function () use ($validated, $request): WarehouseTransfer {
            $transfer = WarehouseTransfer::create([
                'transfer_number' => $this->transfers->nextTransferNumber(),
                'source_warehouse_id' => $validated['source_warehouse_id'],
                'destination_warehouse_id' => $validated['destination_warehouse_id'],
                'transfer_date' => $validated['transfer_date'],
                'expected_arrival_date' => $validated['expected_arrival_date'] ?? null,
                'reason' => $validated['reason'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => TransferStatus::Draft,
                'requested_by' => $request->user()->id,
            ]);

            foreach ($validated['items'] as $line) {
                $transfer->items()->create([
                    'item_id' => $line['item_id'],
                    'unit_id' => $line['unit_id'] ?? null,
                    'inventory_batch_id' => $line['inventory_batch_id'] ?? null,
                    'source_bin_id' => $line['source_bin_id'] ?? null,
                    'requested_quantity' => $line['requested_quantity'],
                ]);
            }

            return $transfer;
        });

        $logger->log('transfers', 'create', "Created transfer {$transfer->transfer_number}.", $transfer);

        return redirect()->route('warehouse.transfers.show', $transfer)->with('success', "Transfer {$transfer->transfer_number} created as draft.");
    }

    public function show(Request $request, WarehouseTransfer $transfer): View
    {
        abort_unless($request->user()->can('transfers.view'), 403);
        $this->abortUnlessTransferPartyAccess($request, $transfer);

        $transfer->load([
            'sourceWarehouse', 'destinationWarehouse', 'requester', 'approver',
            'dispatcher', 'receiver',
            'items.item.unit', 'items.batch', 'items.sourceBin.rack.zone',
        ]);

        // Available qty per line at source
        $lines = $transfer->items->map(function ($item) {
            $item->available_at_source = $this->transfers->availableFor($item);

            return $item;
        });

        return view('warehouse.transfers.show', ['transfer' => $transfer, 'lines' => $lines]);
    }

    public function edit(Request $request, WarehouseTransfer $transfer): View|RedirectResponse
    {
        abort_unless($request->user()->can('transfers.create'), 403);
        $this->abortUnlessTransferPartyAccess($request, $transfer);

        if (! $transfer->isEditable()) {
            return redirect()->route('warehouse.transfers.show', $transfer)->with('error', 'Only draft transfers can be edited.');
        }

        $transfer->load('items');

        return view('warehouse.transfers.form', [
            'transfer' => $transfer,
            'warehouses' => $this->scopeWarehouseOptionsQuery(Warehouse::query()->active()->orderBy('name'))->pluck('name', 'id'),
            'items' => Item::query()->active()->orderBy('sku')->limit(500)->get(['id', 'sku', 'name'])->keyBy('id'),
            'units' => Unit::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.create'), 403);
        $this->abortUnlessTransferPartyAccess($request, $transfer);
        $this->abortUnlessWarehouseAccess($request, $request->integer('source_warehouse_id') ?: null);
        $this->abortUnlessWarehouseAccess($request, $request->integer('destination_warehouse_id') ?: null);
        abort_if(! $transfer->isEditable(), 403);

        $validated = $request->validate([
            'source_warehouse_id' => ['required', 'exists:warehouses,id', 'different:destination_warehouse_id'],
            'destination_warehouse_id' => ['required', 'exists:warehouses,id'],
            'transfer_date' => ['required', 'date'],
            'expected_arrival_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.unit_id' => ['nullable', 'exists:units,id'],
            'items.*.inventory_batch_id' => ['nullable', 'exists:inventory_batches,id'],
            'items.*.source_bin_id' => ['nullable', 'exists:warehouse_bins,id'],
            'items.*.requested_quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        DB::transaction(function () use ($transfer, $validated): void {
            $transfer->update(collect($validated)->except('items')->all());
            $transfer->items()->delete();

            foreach ($validated['items'] as $line) {
                $transfer->items()->create([
                    'item_id' => $line['item_id'],
                    'unit_id' => $line['unit_id'] ?? null,
                    'inventory_batch_id' => $line['inventory_batch_id'] ?? null,
                    'source_bin_id' => $line['source_bin_id'] ?? null,
                    'requested_quantity' => $line['requested_quantity'],
                ]);
            }
        });

        return redirect()->route('warehouse.transfers.show', $transfer)->with('success', 'Transfer updated.');
    }

    public function submit(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.create'), 403);
        $this->abortUnlessTransferPartyAccess($request, $transfer);
        abort_unless($transfer->status === TransferStatus::Draft, 403);

        $transfer->update(['status' => TransferStatus::Submitted]);

        return back()->with('success', 'Transfer submitted for approval.');
    }

    public function approve(Request $request, WarehouseTransfer $transfer, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.approve'), 403);
        $this->abortUnlessTransferPartyAccess($request, $transfer);
        abort_unless($transfer->status === TransferStatus::Submitted, 403);

        $transfer->update(['status' => TransferStatus::Approved, 'approved_by' => $request->user()->id]);
        $logger->log('transfers', 'approve', "Approved transfer {$transfer->transfer_number}.", $transfer);

        return back()->with('success', 'Transfer approved.');
    }

    public function dispatch(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.dispatch'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $transfer->source_warehouse_id);

        $this->transfers->dispatch($transfer, $request->user());

        return redirect()->route('warehouse.transfers.show', $transfer)->with('success', "Transfer {$transfer->transfer_number} dispatched — stock is in transit.");
    }

    public function receive(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.receive'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $transfer->destination_warehouse_id);

        if (! empty($request->input('destination_bin_id'))) {
            $binWarehouseId = WarehouseBin::query()->whereKey((int) $request->input('destination_bin_id'))->value('warehouse_id');
            $this->abortUnlessWarehouseAccess($request, $binWarehouseId === null ? null : (int) $binWarehouseId);
        }

        $validated = $request->validate([
            'receipts' => ['required', 'array'],
            'receipts.*.received' => ['nullable', 'numeric', 'min:0'],
            'receipts.*.shortage' => ['nullable', 'numeric', 'min:0'],
            'receipts.*.damaged' => ['nullable', 'numeric', 'min:0'],
            'destination_bin_id' => ['nullable', 'exists:warehouse_bins,id'],
        ]);

        $this->transfers->receive($transfer, $validated['receipts'], $request->user(), $validated['destination_bin_id'] ?? null);

        return redirect()->route('warehouse.transfers.show', $transfer->fresh())->with('success', 'Receipt recorded.');
    }

    public function cancel(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.create'), 403);
        $this->abortUnlessTransferPartyAccess($request, $transfer);

        $this->transfers->cancel($transfer, $request->user());

        return redirect()->route('warehouse.transfers.index')->with('success', "Transfer {$transfer->transfer_number} cancelled.");
    }

    public function destroy(Request $request, WarehouseTransfer $transfer, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->can('transfers.create'), 403);
        $this->abortUnlessTransferPartyAccess($request, $transfer);
        abort_unless($transfer->status === TransferStatus::Draft, 403);

        $transfer->delete();
        $logger->log('transfers', 'delete', "Deleted draft transfer {$transfer->transfer_number}.", $transfer);

        return redirect()->route('warehouse.transfers.index')->with('success', 'Draft transfer deleted.');
    }

    /**
     * JSON: available stock lines for the source warehouse (for the form).
     */
    public function availableStock(Request $request, Warehouse $warehouse)
    {
        abort_unless($request->user()->can('transfers.view'), 403);
        $this->abortUnlessWarehouseAccess($request, (int) $warehouse->id);

        $rows = StockBalance::query()
            ->with(['item', 'bin.rack.zone', 'batch'])
            ->where('warehouse_id', $warehouse->id)
            ->where('on_hand_quantity', '>', 0)
            ->get()
            ->map(fn ($b) => [
                'item_id' => $b->item_id,
                'sku' => $b->item->sku,
                'name' => $b->item->name,
                'bin_id' => $b->warehouse_bin_id,
                'location' => $b->bin?->fullCode() ?? 'Unlocated',
                'batch_id' => $b->inventory_batch_id,
                'batch_number' => $b->batch?->batch_number,
                'expires_at' => $b->batch?->expires_at?->toDateString(),
                'available' => $b->availableQuantity(),
            ]);

        return response()->json($rows);
    }

    /**
     * A transfer is visible/actionable when the user can access at least
     * one of its two warehouses.
     */
    private function abortUnlessTransferPartyAccess(Request $request, WarehouseTransfer $transfer): void
    {
        $user = $request->user();
        abort_unless(
            $user?->canAccessWarehouse((int) $transfer->source_warehouse_id)
                || $user?->canAccessWarehouse((int) $transfer->destination_warehouse_id),
            403,
        );
    }
}
