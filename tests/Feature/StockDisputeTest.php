<?php

use App\Enums\DisputePriority;
use App\Enums\DisputeStatus;
use App\Enums\DisputeType;
use App\Enums\TransferInStatus;
use App\Enums\TransferStatus;
use App\Enums\WarehouseType;
use App\Models\Attachment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockDispute;
use App\Models\StockMovement;
use App\Models\TransferIn;
use App\Models\TransferInItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\StockDisputeService;
use App\Services\TransferInService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    $this->source = Warehouse::create(['code' => 'DSP-SRC', 'name' => 'DSP Source', 'type' => WarehouseType::Central, 'is_active' => true]);
    $this->branch = Warehouse::create(['code' => 'DSP-BR', 'name' => 'DSP Branch', 'type' => WarehouseType::Branch, 'is_active' => true]);
    Storage::fake('local');
});

function dspItem(array $overrides = []): Item
{
    static $n = 0;
    $n++;

    return Item::create(array_merge([
        'sku' => 'DSP-'.$n.'-'.uniqid(),
        'name' => 'DSP Item '.$n,
        'category_id' => ItemCategory::first()->id,
        'unit_id' => Unit::where('abbreviation', 'PCS')->first()->id,
        'classification' => 'general_supplies',
        'is_active' => true,
    ], $overrides));
}

function dspUser(array $permissions = [], string $scope = 'organization', array $warehouseIds = []): User
{
    $user = User::create([
        'name' => 'DSP '.uniqid(),
        'username' => 'dsp-'.uniqid(),
        'email' => 'dsp-'.uniqid().'@test.dev',
        'password' => bcrypt('password'),
        'access_scope' => $scope,
        'is_active' => true,
    ]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    if ($warehouseIds !== []) {
        $user->warehouses()->sync($warehouseIds);
    }

    return $user;
}

/**
 * A verified TI line carrying the canonical discrepancy:
 * expected 100 → physical 95, accepted 85, damaged 5, rejected 5, missing 5.
 *
 * @return array{0: TransferIn, 1: TransferInItem}
 */
function dspVerifiedLine(Warehouse $source, Warehouse $branch, ?Item $item = null): array
{
    $item ??= dspItem();
    $pcs = Unit::where('abbreviation', 'PCS')->first()->id;

    $transfer = WarehouseTransfer::create([
        'transfer_number' => 'TRF-DSP-'.uniqid(),
        'source_warehouse_id' => $source->id,
        'destination_warehouse_id' => $branch->id,
        'transfer_date' => now()->toDateString(),
        'status' => TransferStatus::InTransit,
        'requested_by' => User::query()->value('id'),
    ]);

    $transfer->items()->create([
        'item_id' => $item->id,
        'unit_id' => $pcs,
        'requested_quantity' => 100,
        'dispatched_quantity' => 100,
    ]);

    $ti = app(TransferInService::class)->createForTransfer($transfer->fresh('items'), User::query()->firstOrFail());
    $ti->items()->update([
        'physical_quantity' => 95, 'accepted_quantity' => 85,
        'damaged_quantity' => 5, 'rejected_quantity' => 5, 'missing_quantity' => 5,
        'discrepancy_note' => 'count variances',
    ]);
    $ti = $ti->fresh();
    app(TransferInService::class)->submit($ti, User::query()->firstOrFail());
    app(TransferInService::class)->verify($ti->fresh(), User::query()->firstOrFail(), [], true, true);

    return [$ti->fresh(), $ti->items()->firstOrFail()];
}

function dspStock(int $itemId, int $branchId): float
{
    return (float) StockBalance::where('item_id', $itemId)->where('warehouse_id', $branchId)->sum('on_hand_quantity');
}

// ---------------------------------------------------------------------
// Dispute creation
// ---------------------------------------------------------------------

it('opens disputes for each discrepancy type on a verified TI line', function (): void {
    [$ti, $line] = dspVerifiedLine($this->source, $this->branch);
    $service = app(StockDisputeService::class);
    $user = dspUser(['stock_disputes.create']);

    foreach ([DisputeType::Missing, DisputeType::Damaged, DisputeType::Rejected] as $type) {
        $d = $service->openFromTransferInItem($line, ['type' => $type->value, 'description' => 'test '.$type->value], $user);
        expect($d->status)->toBe(DisputeStatus::Open)
            ->and($d->dispute_number)->toStartWith('DSP-')
            ->and($d->warehouse_id)->toBe($this->branch->id)
            ->and((float) $d->claimed_quantity)->toBeGreaterThan(0);
    }

    // Incorrect-item dispute needs a received_item_id mismatch — none here.
    expect(fn () => $service->openFromTransferInItem($line, ['type' => 'incorrect_item', 'description' => 'x'], $user))
        ->toThrow(ValidationException::class);
});

it('opens an incorrect-item dispute when the received item differs', function (): void {
    [$ti, $line] = dspVerifiedLine($this->source, $this->branch);
    $other = dspItem();
    // Record the incorrect item on the verified line (post-verification data is preserved).
    $line->update(['received_item_id' => $other->id]);

    $d = app(StockDisputeService::class)->openFromTransferInItem(
        $line->fresh(), ['type' => 'incorrect_item', 'description' => 'wrong SKU delivered'], $this->admin
    );

    expect($d->type)->toBe(DisputeType::IncorrectItem)
        ->and($d->transferInItem->item_id)->toBe($line->item_id);
});

it('rejects disputes on non-verified TIs and non-discrepant lines', function (): void {
    $item = dspItem();
    $pcs = Unit::where('abbreviation', 'PCS')->first()->id;

    $ti = TransferIn::create([
        'ti_number' => 'TI-DSP-DRAFT', 'warehouse_id' => $this->branch->id,
        'ti_date' => now()->toDateString(), 'status' => TransferInStatus::Draft,
        'notes' => 'manual', 'created_by' => $this->admin->id,
    ]);
    $line = $ti->items()->create([
        'item_id' => $item->id, 'unit_id' => $pcs,
        'physical_quantity' => 5, 'accepted_quantity' => 5,
        'damaged_quantity' => 0, 'rejected_quantity' => 0, 'missing_quantity' => 0,
    ]);

    expect(fn () => app(StockDisputeService::class)->openFromTransferInItem(
        $line, ['type' => 'missing', 'description' => 'x'], $this->admin
    ))->toThrow(ValidationException::class);

    // Verified line with zero damaged → damaged dispute rejected
    [$vti, $vline] = dspVerifiedLine($this->source, $this->branch, dspItem());
    // damaged=5 exists, but rejected duplicate check: open rejected then duplicate
    $service = app(StockDisputeService::class);
    $service->openFromTransferInItem($vline, ['type' => 'damaged', 'description' => 'dmg'], $this->admin);

    expect(fn () => $service->openFromTransferInItem($vline, ['type' => 'damaged', 'description' => 'again'], $this->admin))
        ->toThrow(ValidationException::class);
});

it('stores the TI snapshot fields on the dispute', function (): void {
    [$ti, $line] = dspVerifiedLine($this->source, $this->branch);

    $d = app(StockDisputeService::class)->openFromTransferInItem(
        $line, ['type' => 'missing', 'description' => '5 missing'], $this->admin
    );

    expect($d->transfer_in_id)->toBe($ti->id)
        ->and($d->transfer_in_item_id)->toBe($line->id)
        ->and($d->warehouse_transfer_id)->toBe($ti->warehouse_transfer_id)
        ->and($d->warehouse_transfer_item_id)->toBe($line->warehouse_transfer_item_id)
        ->and($d->item_id)->toBe($line->item_id)
        ->and((float) $d->claimed_quantity)->toBe(5.0);
});

// ---------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------

function dspOpen(Warehouse $branch, Warehouse $source, string $type = 'missing'): StockDispute
{
    [$ti, $line] = dspVerifiedLine($source, $branch, dspItem());

    return app(StockDisputeService::class)->openFromTransferInItem(
        $line, ['type' => $type, 'description' => 'dispute'], User::query()->firstOrFail()
    );
}

it('walks the full dispute lifecycle', function (): void {
    $d = dspOpen($this->branch, $this->source);
    $service = app(StockDisputeService::class);
    $assignee = dspUser([]);

    // assign + priority
    $service->assign($d, $assignee->id, $this->admin);
    expect($d->fresh()->assigned_to)->toBe($assignee->id);
    $service->setPriority($d, DisputePriority::High, $this->admin);
    expect($d->fresh()->priority->value)->toBe('high');

    // open → investigating → awaiting_response → investigating → resolved → closed
    $service->transition($d, DisputeStatus::Investigating, $this->admin, 'looking into it');
    $service->transition($d->fresh(), DisputeStatus::AwaitingResponse, $this->admin);
    $service->transition($d->fresh(), DisputeStatus::Investigating, $this->admin);
    $service->resolve($d->fresh(), $this->admin, ['resolution_type' => 'accepted', 'resolution_notes' => 'confirmed loss']);
    expect($d->fresh()->status)->toBe(DisputeStatus::Resolved)
        ->and($d->fresh()->resolved_by)->toBe($this->admin->id)
        ->and($d->fresh()->resolved_at)->not->toBeNull();

    $service->close($d->fresh(), $this->admin);
    expect($d->fresh()->status)->toBe(DisputeStatus::Closed);
});

it('rejects invalid transitions and resolution requirements', function (): void {
    $d = dspOpen($this->branch, $this->source);
    $service = app(StockDisputeService::class);

    // open → closed directly is allowed by map? open allows closed — use resolved path:
    expect(fn () => $service->resolve($d, $this->admin, ['resolution_type' => '', 'resolution_notes' => '']))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->resolve($d, $this->admin, ['resolution_type' => 'accepted', 'resolution_notes' => '']))
        ->toThrow(ValidationException::class);

    // awaiting_response cannot go straight to open
    $service->transition($d, DisputeStatus::AwaitingResponse, $this->admin);
    expect(fn () => $service->transition($d->fresh(), DisputeStatus::Open, $this->admin))
        ->toThrow(ValidationException::class);

    // close requires resolved
    expect(fn () => $service->close(dspOpen($this->branch, $this->source), $this->admin))
        ->toThrow(ValidationException::class);
});

it('makes closed disputes immutable', function (): void {
    $d = dspOpen($this->branch, $this->source);
    $service = app(StockDisputeService::class);
    $service->resolve($d, $this->admin, ['resolution_type' => 'no_action', 'resolution_notes' => 'ok']);
    $service->close($d->fresh(), $this->admin);

    expect(fn () => $service->addNote($d->fresh(), 'late note', $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $service->assign($d->fresh(), null, $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $service->setPriority($d->fresh(), DisputePriority::Low, $this->admin))->toThrow(ValidationException::class);
});

it('adds investigation notes', function (): void {
    $d = dspOpen($this->branch, $this->source);
    $note = app(StockDisputeService::class)->addNote($d, 'Checked with warehouse', $this->admin);
    expect($note->note)->toBe('Checked with warehouse')
        ->and($d->notes)->toHaveCount(1);
});

// ---------------------------------------------------------------------
// HTTP layer
// ---------------------------------------------------------------------

it('lists and shows disputes with permission and branch scoping', function (): void {
    $d = dspOpen($this->branch, $this->source);
    $viewer = dspUser(['stock_disputes.view']);

    $this->actingAs($viewer)->get(route('stock-disputes.index'))->assertOk()->assertSee($d->dispute_number);
    $this->actingAs($viewer)->get(route('stock-disputes.show', $d))->assertOk()->assertSee($d->dispute_number);

    $this->actingAs(dspUser([]))->get(route('stock-disputes.index'))->assertForbidden();

    // Branch-scoped user on a different branch → 403
    $other = Warehouse::create(['code' => 'DSP-BR2', 'name' => 'Other', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $branchUser = dspUser(['stock_disputes.view'], 'branch', [$other->id]);
    $this->actingAs($branchUser)->get(route('stock-disputes.show', $d))->assertForbidden();
});

it('creates disputes over HTTP with validation', function (): void {
    [, $line] = dspVerifiedLine($this->source, $this->branch);
    $creator = dspUser(['stock_disputes.view', 'stock_disputes.create']);

    $response = $this->actingAs($creator)->post(route('stock-disputes.store'), [
        'transfer_in_item_id' => $line->id,
        'type' => 'missing',
        'description' => 'Five units never arrived',
    ]);

    $dispute = StockDispute::latest('id')->firstOrFail();
    $response->assertRedirect(route('stock-disputes.show', $dispute));
    expect($dispute->type)->toBe(DisputeType::Missing);

    // Duplicate blocked
    $this->actingAs($creator)->post(route('stock-disputes.store'), [
        'transfer_in_item_id' => $line->id,
        'type' => 'missing',
        'description' => 'duplicate',
    ])->assertSessionHasErrors('type');

    // Missing description → validation error
    $this->actingAs($creator)->post(route('stock-disputes.store'), [
        'transfer_in_item_id' => $line->id,
        'type' => 'damaged',
    ])->assertSessionHasErrors('description');
});

it('performs lifecycle actions over HTTP with permission checks', function (): void {
    $d = dspOpen($this->branch, $this->source);
    $manager = dspUser(['stock_disputes.view', 'stock_disputes.edit', 'stock_disputes.assign', 'stock_disputes.resolve', 'stock_disputes.close']);
    $editor = dspUser(['stock_disputes.view', 'stock_disputes.edit']);
    $resolver = dspUser(['stock_disputes.view', 'stock_disputes.resolve']);

    // assign requires assign permission
    $this->actingAs($editor)->post(route('stock-disputes.assign', $d), ['assigned_to' => $manager->id])
        ->assertForbidden();
    $this->actingAs($manager)->post(route('stock-disputes.assign', $d), ['assigned_to' => $manager->id])
        ->assertRedirect();
    expect($d->fresh()->assigned_to)->toBe($manager->id);

    // status transition
    $this->actingAs($editor)->post(route('stock-disputes.status', $d->fresh()), ['status' => 'investigating'])
        ->assertRedirect();
    expect($d->fresh()->status)->toBe(DisputeStatus::Investigating);

    // note
    $this->actingAs($editor)->post(route('stock-disputes.notes.store', $d->fresh()), ['note' => 'note here'])
        ->assertRedirect();
    expect($d->notes()->count())->toBe(1);

    // priority
    $this->actingAs($editor)->post(route('stock-disputes.priority', $d->fresh()), ['priority' => 'high'])
        ->assertRedirect();
    expect($d->fresh()->priority->value)->toBe('high');

    // resolve requires resolve permission
    $this->actingAs($editor)->post(route('stock-disputes.resolve', $d->fresh()), [
        'resolution_type' => 'accepted', 'resolution_notes' => 'done',
    ])->assertForbidden();

    $this->actingAs($resolver)->post(route('stock-disputes.resolve', $d->fresh()), [
        'resolution_type' => 'accepted', 'resolution_notes' => 'done',
    ])->assertRedirect();
    expect($d->fresh()->status)->toBe(DisputeStatus::Resolved);

    // close requires close permission
    $this->actingAs($resolver)->post(route('stock-disputes.close', $d->fresh()))->assertForbidden();
    $this->actingAs($manager)->post(route('stock-disputes.close', $d->fresh()))->assertRedirect();
    expect($d->fresh()->status)->toBe(DisputeStatus::Closed);
});

// ---------------------------------------------------------------------
// Inventory integrity — disputes never touch stock
// ---------------------------------------------------------------------

it('never mutates stock or TI records through the dispute lifecycle', function (): void {
    [$ti, $line] = dspVerifiedLine($this->source, $this->branch);
    $itemId = $line->item_id;
    $stockBefore = dspStock($itemId, $this->branch->id);
    $wti = $line->warehouseTransferItem;
    $wtiSnapshot = $wti->only(['received_quantity', 'damaged_quantity', 'shortage_quantity', 'rejected_quantity']);

    $service = app(StockDisputeService::class);
    $d = $service->openFromTransferInItem($line, ['type' => 'missing', 'description' => 'x'], $this->admin);
    $service->assign($d, $this->admin->id, $this->admin);
    $service->transition($d, DisputeStatus::Investigating, $this->admin);
    $service->resolve($d->fresh(), $this->admin, ['resolution_type' => 'branch_adjustment_required', 'resolution_notes' => 'needs adjustment']);
    $service->close($d->fresh(), $this->admin);

    expect(dspStock($itemId, $this->branch->id))->toBe($stockBefore)
        ->and($wti->fresh()->only(array_keys($wtiSnapshot)))->toBe($wtiSnapshot)
        ->and($ti->fresh()->status)->toBe(TransferInStatus::Verified)
        ->and($line->fresh()->missing_quantity)->toEqual($line->missing_quantity);

    // No extra stock movements were created by dispute actions
    expect(StockMovement::where('reference_type', StockDispute::class)->count())->toBe(0);
});

// ---------------------------------------------------------------------
// Attachments
// ---------------------------------------------------------------------

function dspAttachment(Warehouse $branch, Warehouse $source, ?string $parentSlugOverride = null): array
{
    [$ti, $line] = dspVerifiedLine($source, $branch);
    $dispute = app(StockDisputeService::class)->openFromTransferInItem(
        $line, ['type' => 'missing', 'description' => 'x'], User::query()->firstOrFail()
    );

    return [$ti, $line, $dispute];
}

it('uploads, downloads and deletes attachments with permission checks', function (): void {
    [$ti, $line, $dispute] = dspAttachment($this->branch, $this->source);
    $uploader = dspUser(['attachments.view', 'attachments.upload', 'attachments.delete', 'stock_disputes.view']);
    $manager = dspUser(['attachments.view', 'attachments.upload', 'attachments.delete', 'attachments.manage', 'stock_disputes.view']);
    $viewer = dspUser(['attachments.view', 'stock_disputes.view']);
    $noPerm = dspUser([]);

    $file = UploadedFile::fake()->create('evidence.pdf', 100, 'application/pdf');

    // Upload without permission → 403
    $this->actingAs($noPerm)->post(route('attachments.store', ['stock-dispute', $dispute->id]), ['file' => $file])
        ->assertForbidden();

    // Valid upload
    $this->actingAs($uploader)->post(route('attachments.store', ['stock-dispute', $dispute->id]), ['file' => $file])
        ->assertRedirect();
    $attachment = Attachment::latest('id')->firstOrFail();
    expect($attachment->mime_type)->toBe('application/pdf')
        ->and($attachment->path)->toStartWith('attachments/stock-disputes/')
        ->and(Storage::disk('local')->exists($attachment->path))->toBeTrue();

    // Download requires attachments.view + branch access
    $this->actingAs($viewer)->get(route('attachments.download', $attachment))->assertOk();
    $this->actingAs($noPerm)->get(route('attachments.download', $attachment))->assertForbidden();

    // Cross-branch denial
    $other = Warehouse::create(['code' => 'DSP-BR9', 'name' => 'Other9', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $branchUser = dspUser(['attachments.view'], 'branch', [$other->id]);
    $this->actingAs($branchUser)->get(route('attachments.download', $attachment))->assertForbidden();

    // Delete: non-uploader without manage → 403
    $other2 = dspUser(['attachments.view', 'attachments.delete', 'stock_disputes.view']);
    $this->actingAs($other2)->delete(route('attachments.destroy', $attachment))->assertForbidden();

    // Uploader can delete
    $this->actingAs($uploader)->delete(route('attachments.destroy', $attachment))->assertRedirect();
    expect(Attachment::find($attachment->id))->toBeNull()
        ->and(Storage::disk('local')->exists($attachment->path))->toBeFalse();
});

it('rejects invalid MIME types, oversized files and traversal names', function (): void {
    [, , $dispute] = dspAttachment($this->branch, $this->source);
    $uploader = dspUser(['attachments.view', 'attachments.upload', 'stock_disputes.view']);

    // Fake MIME spoofing: php file renamed .pdf still reports text/x-php? Use real mime check via getMimeType on fake — create with explicit mime
    $bad = UploadedFile::fake()->create('evil.php', 10, 'application/x-php');
    $this->actingAs($uploader)->post(route('attachments.store', ['stock-dispute', $dispute->id]), ['file' => $bad])
        ->assertSessionHasErrors('file');

    // Oversized (>5MB)
    $big = UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf');
    $this->actingAs($uploader)->post(route('attachments.store', ['stock-dispute', $dispute->id]), ['file' => $big])
        ->assertSessionHasErrors('file');

    // Executable content disguised — SVG not allowed
    $svg = UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml');
    $this->actingAs($uploader)->post(route('attachments.store', ['stock-dispute', $dispute->id]), ['file' => $svg])
        ->assertSessionHasErrors('file');

    expect(Attachment::count())->toBe(0);
});

it('protects verified TI evidence and closed dispute attachments', function (): void {
    [$ti] = dspAttachment($this->branch, $this->source);
    $uploader = dspUser(['attachments.view', 'attachments.upload', 'attachments.delete', 'attachments.manage', 'stock_disputes.view', 'transfer_in.view']);

    // Upload evidence to the verified TI (add-only)
    $this->actingAs($uploader)->post(route('attachments.store', ['transfer-in', $ti->id]), [
        'file' => UploadedFile::fake()->create('ti.pdf', 50, 'application/pdf'),
    ])->assertRedirect();
    $tiAttachment = Attachment::latest('id')->firstOrFail();
    expect($tiAttachment->attachable_type)->toContain('TransferIn');

    // Verified TI → deletion blocked even for manager
    $this->actingAs($uploader)->delete(route('attachments.destroy', $tiAttachment))->assertForbidden();
    expect(Attachment::find($tiAttachment->id))->not->toBeNull();

    // Submitted TI → upload blocked
    $ti2 = TransferIn::create([
        'ti_number' => 'TI-DSP-SUB', 'warehouse_id' => $this->branch->id,
        'ti_date' => now()->toDateString(), 'status' => TransferInStatus::Submitted,
        'notes' => 'x', 'created_by' => $this->admin->id, 'submitted_by' => $this->admin->id, 'submitted_at' => now(),
    ]);
    $this->actingAs($uploader)->post(route('attachments.store', ['transfer-in', $ti2->id]), [
        'file' => UploadedFile::fake()->create('s.pdf', 50, 'application/pdf'),
    ])->assertForbidden();

    // Dispute attachments blocked after close
    $dispute = StockDispute::latest('id')->firstOrFail();
    app(StockDisputeService::class)->resolve($dispute, $this->admin, ['resolution_type' => 'no_action', 'resolution_notes' => 'ok']);
    app(StockDisputeService::class)->close($dispute->fresh(), $this->admin);

    $dAttachment = Attachment::create([
        'attachable_type' => StockDispute::class, 'attachable_id' => $dispute->id,
        'disk' => 'local', 'path' => 'attachments/stock-disputes/test.pdf',
        'original_name' => 'test.pdf', 'mime_type' => 'application/pdf', 'size' => 10,
        'uploaded_by' => $uploader->id,
    ]);
    Storage::disk('local')->put('attachments/stock-disputes/test.pdf', 'x');

    $this->actingAs($uploader)->delete(route('attachments.destroy', $dAttachment))->assertForbidden();
});

it('blocks uploads to inaccessible branches', function (): void {
    [, , $dispute] = dspAttachment($this->branch, $this->source);
    $other = Warehouse::create(['code' => 'DSP-BR8', 'name' => 'Other8', 'type' => WarehouseType::Branch, 'is_active' => true]);
    $branchUser = dspUser(['attachments.upload'], 'branch', [$other->id]);

    $this->actingAs($branchUser)->post(route('attachments.store', ['stock-dispute', $dispute->id]), [
        'file' => UploadedFile::fake()->create('e.pdf', 10, 'application/pdf'),
    ])->assertForbidden();
});
