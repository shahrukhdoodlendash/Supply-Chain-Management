---
name: scm-development
description: Permanent model-independent development skill for the Laravel Supply Chain Management System (SCM). Activate for every task involving UI, backend, database, new modules, bug fixes, refactoring, testing, or performance optimization in this repository.
---

# SCM Development Skill (Permanent Project Rules)

This skill governs all development in this repository regardless of which AI model or coding assistant is used. Always read and follow both this file and `docs/AI_PROJECT_GUIDELINES.md` before planning or modifying code.

---

## 1. Project Identity & Verified Stack

- **Project:** Supply Chain Management System (SCM)
- **Architecture:** Laravel monolithic application (streamlined Laravel 11+ structure using `bootstrap/app.php`)
- **PHP:** `8.4.29` (composer constraint `^8.3`)
- **Framework:** `laravel/framework` `13.48.0` (`^13.17`)
- **Frontend:** Laravel Blade + HTML5 + CSS3 + **Bootstrap 5** + Bootstrap Icons + **Vanilla JavaScript** (`fetch()` AJAX)
- **Database:** MySQL (default connection `mysql`)
- **Authorization:** `spatie/laravel-permission` `^8.6` (installed `8.6.5`) + Laravel Policies/Gates/Middleware
- **Testing:** Pest `^5.5` (`pestphp/pest-plugin-laravel` `^5.0`)
- **Formatting:** Laravel Pint (`vendor/bin/pint --format agent`)
- **Developer Tooling:** Laravel Boost (`laravel/boost` `^2.2`), Laravel Pail

---

## 2. Frontend Restrictions (Mandatory)

- **NEVER** introduce React, Vue, Next.js, Angular, Svelte, Alpine, Livewire, EJS, or any Node.js-based frontend framework without explicit user approval.
- Use **Laravel Blade** for every frontend page.
- Use **Bootstrap 5** for layouts, grid, forms, tables, navigation, modals, toasts, and components.
- Do **NOT** use Tailwind CSS inside SCM application views (even though Laravel's skeleton `package.json` still lists `@tailwindcss/vite`).
- Use **Vanilla JavaScript** (`public/js/scm.js`) and `fetch()` for interactive behaviors.
- **Prefer locally hosted assets over CDN dependencies** for new or refactored assets (note: Phase 1 currently references Bootstrap 5.3.3, Bootstrap Icons 1.11.3, and Inter font via CDN in `layouts/app.blade.php` and `layouts/guest.blade.php`; keep them consistent or migrate them together to `public/vendor/` when approved).

---

## 3. UI/UX Design System

### Philosophy
- Minimalistic, modern, professional **enterprise SaaS** appearance.
- Clean, organized, scannable, functionality over decoration.

### Strictly Avoid
- Excessive gradients, glassmorphism, unnecessary animations, oversized headings, loud color palettes, unnecessary cards, cluttered dashboards, and inconsistent spacing.

### Canonical Design Tokens (`public/css/scm.css`)
- App background: `--scm-bg: #f5f7fa`
- Surface (cards, sidebar, topbar): `--scm-surface: #ffffff`
- Border: `--scm-border: #e2e8f0`
- Primary text: `--scm-text: #0f172a`
- Muted text: `--scm-muted: #64748b`
- Primary accent: `--scm-primary: #1d4ed8` (hover `#1e40af`, soft `#eff6ff`)
- Sidebar width: `260px`, Topbar height: `60px`
- Font family: `'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif`

### Consistent Application Layout
- **Sidebar** (`resources/views/layouts/partials/sidebar.blade.php`): company logo/name, Dashboard link, grouped collapsible sections (`Master Setup`, `System Settings`), active state highlighting, responsive mobile drawer (`#scmSidebar` + backdrop).
- **Topbar** (`resources/views/layouts/partials/topbar.blade.php`): breadcrumb slot (`@yield('breadcrumb')`), global search bar, notifications button foundation, user profile dropdown (My Profile, Sign Out).
- **Impersonation Banner** (`layouts/app.blade.php`): shown only when `session()->has('impersonator_id')`, with **Return to Admin** POST button.
- **Main Content** (`@yield('content')`): page header with short description + primary action button, search/filter toolbar inside `.scm-card`, `.scm-table`, pagination, empty state.

### Existing Reusable Blade Components (`resources/views/components/`)
Reuse these before creating new markup:
- `<x-page-header>` — page title, short description, `actions` slot
- `<x-status-badge>` — Active / Inactive pill badge (supports AJAX `target`)
- `<x-alert>` — inline blocking error alerts (`session('error')`)
- `<x-toast-container>` — non-blocking Bootstrap 5 toasts (`session('success')`, `session('warning')`, and `window.scmToast(message, type)`)
- `<x-confirm-modal>` — reusable confirmation modal for destructive/sensitive actions (`data-confirm-action`, `data-confirm-method`, `data-confirm-title`, `data-confirm-message`, `data-confirm-button`, `data-confirm-class`)
- `<x-empty-state>` — standardized empty table/list state
- `<x-form-input>` — labeled input with validation feedback and help text
- `<x-form-select>` — labeled select with validation feedback and help text

When introducing a new shared UI pattern (e.g., data table wrapper, button variant, dropdown, breadcrumb, or modal), extract it as a reusable Blade component so every module stays identical.

### Feedback Pattern
- **Success / warning / AJAX status toggle feedback:** Bootstrap 5 Toast (`window.scmToast(...)`). Never use native browser `alert()` or `confirm()`.
- **Blocking errors / validation failures:** Inline `<x-alert>` or `.invalid-feedback`.
- **Destructive or sensitive confirmations (delete, impersonate):** `<x-confirm-modal>`.

### Design Consistency Rule
Every new module MUST reuse the existing application layout, CSS tokens, Blade components, spacing, typography, colors, and interaction patterns. Never independently redesign an individual module.

---

## 4. Backend Architecture Conventions

- **Controllers** (`app/Http/Controllers/{Domain}/`): keep thin — HTTP handling, authorization check, delegation, response.
- **Form Requests** (`app/Http/Requests/`): use Form Requests for complex/reusable validation rules.
- **Models** (`app/Models/`): Eloquent relationships, query scopes (`scopeActive`), `casts()` method, reference-check helpers (`isReferenced()`).
- **Services** (`app/Services/`): business logic and multi-step transactions (`CurrencyService`, `SettingService`, `ActivityLogger`, `SkuGeneratorService`).
- **Enums** (`app/Enums/`): PHP backed enums with `label()` and `options()` helpers (`ItemClassification`, `WarehouseType`, `AccessScope`).
- **Policies & Middleware** (`app/Policies/`, `app/Http/Middleware/`): backend enforcement (`EnsureUserIsActive` aliased as `active`, Spatie middleware aliases).
- **Routes** (`routes/web.php`): grouped by prefix and middleware (`guest`, `['auth', 'active']`). Prefer named routes and `route()`.
- **Migrations & Seeders** (`database/migrations/`, `database/seeders/`): idempotent seeders using `updateOrCreate`.

Avoid:
- Massive controllers or duplicated business logic.
- Unnecessary architectural abstractions.
- Raw SQL where Eloquent is appropriate.
- Hardcoded permissions, roles, or organizational data.

---

## 5. Database Rules

- Strict relational design with foreign keys and appropriate indexes.
- Use `decimal` columns for financial values (`exchange_rate` `decimal(18,6)`) and quantities — document quantities `decimal(14,3)`; ledger/balance quantities `decimal(16,4)` to preserve 4dp normalized base units.
- Wrap multi-step writes in `DB::transaction()`.
- Prevent deletion of records referenced by operational/dependent data (`restrictOnDelete()` + `isReferenced()` guard with user-friendly error message).
- Use `softDeletes()` where appropriate.
- Never mix master records with operational or transactional balances (e.g., `items` holds catalog specs only; `item_par_targets` holds planning targets only).
- Keep clear separation between: **Master Data**, **Operational Data**, **Transactional Data**, **System Configuration** (`settings`), and **Access Control** (`users`, `roles`, `permissions`, `user_warehouse_access`).
- Keep migrations compatible with both MySQL and SQLite test conventions where possible.

---

## 6. Authorization Rules

- Use **Spatie Laravel Permission** with granular, module-scoped permissions (`{module}.{action}`, e.g., `items.view`, `items.create`, `items.edit`, `items.delete`, `users.impersonate`).
- Enforce authorization on the **backend** (`$request->user()->can(...)`, Policies, Middleware, `abort_unless(..., 403)`).
- Blade `@can` directives are strictly UX — never the security boundary.
- Never assume an authenticated user has unrestricted access.
- `Super Admin` retains unrestricted access via `Gate::before` and is protected from accidental deletion/deactivation or non-Super Admin impersonation.
- Preserve compatibility with `access_scope` (`organization`, `warehouse`, `branch`) and `user_warehouse_access`.

---

## 7. Mandatory Development Workflow

For every task (UI, backend, database, new module, bug fix, refactor, test, performance):

1. Understand the requested feature and scope.
2. Inspect the existing implementation and sibling files.
3. Identify affected files, routes, permissions, and dependencies.
4. Briefly outline the proposed implementation.
5. Implement in small, logical stages.
6. Reuse existing layouts, CSS tokens, JS helpers, and Blade components.
7. Validate behavior, authorization boundaries, and edge cases.
8. Run relevant Pest tests (and check PHP formatting with `vendor/bin/pint --format agent`).
9. Fix all errors before declaring completion.
10. Summarize changed files and verification results.

**Never:**
- Rewrite working modules unnecessarily.
- Replace existing architecture without approval.
- Introduce new Composer/npm dependencies without justification and approval.
- Remove existing functionality or tests to simplify implementation.
- Claim something works without running verification.

---

## 8. Procurement Module (Phase 2 — Implemented)

Routes: `/procurement/*`, named `procurement.*` (always use the `procurement.` prefix in `route()`).

- **Replenishment**: `App\Services\ReplenishmentService` computes `Suggested = max(0, PAR - (OnHand - Reserved + Incoming))` from `item_par_targets`. Stock comes from `App\Services\Inventory\StockBalanceProvider`; until real inventory exists, `UnavailableStockBalanceProvider` returns `null` — suggestions then have null quantities/priority (distinct from zero stock). Never fabricate stock numbers. Refresh upserts pending suggestions only; dismissed/converted records are preserved.
- **Teams**: `ProcurementTeam` pivots to users, warehouses, and item categories.
- **Suppliers**: `Supplier` + `SupplierWarehouseCategory` (warehouse/category eligibility, duplicate-safe) + `SupplierItem` sourcing + `SupplierItemPriceHistory` (price changes archive history — never overwrite). Inactive suppliers are excluded from new POs; referenced suppliers cannot be deleted.
- **Purchase Orders**: `PurchaseOrder`/`PurchaseOrderItem` via `PurchaseOrderService` + `PoNumberGeneratorService`. Lifecycle `draft → submitted` only (approval/receiving are future phases — no fake actions). Drafts never touch inventory. Totals are always recalculated server-side; header+items save in `DB::transaction()`.
- Permissions: `replenishment.*`, `procurement_teams.*`, `suppliers.*`, `supplier_assignments.manage`, `supplier_sourcing.manage`, `purchase_orders.*` — all enforced server-side.

---

## 9. Warehouse Operations Module (Phase 3 — Implemented)

Routes: `/warehouse/*`, named `warehouse.*`. Controllers in `App\Http\Controllers\WarehouseOps\`.

- **Stock ledger (source of truth)**: `App\Services\StockLedgerService::record()` is the ONLY way to change inventory — atomic transaction, writes `stock_movements`/`stock_movement_items` audit rows (morph reference to source doc), updates `stock_balances` projection with locking. Lines use positive quantities + `bucket` (`on_hand`/`reserved`/`qc_hold`, constants `BUCKET_*`) + `direction` (`in`/`out`); insufficient `out` → `ValidationException`. Never edit balances directly.
- **Unit normalization (mandatory)**: `items.unit_id` must be a base unit (`units.base_unit_id IS NULL`). `stock_balances` + `stock_movement_items.base_quantity` are always in the item's stock unit; `quantity`+`unit_id` on movement lines preserve the original transaction. `UnitConversionService::toBase()` does all conversion with **bcmath only — never PHP floats as source of truth**. Ledger normalizes centrally in `applyLine()`; services must not pre-convert. Services allocating against balances (transfer dispatch, supplier returns) compare/allocate in base units, then post ledger lines in the stock unit. Run `php artisan inventory:normalize-units` after deploying this change to backfill/audit.
- **Availability API**: use `availableInWarehouse()` / `availableAtLocation()` / `availableInBatch()` / `allocatableBalances()` — never the legacy point-lookup `available()` for aggregates. Pass `excludeUnavailable: true` where expired batches/inactive bins must be excluded.
- **Balance uniqueness**: `stock_balances` unique key uses generated `bin_key`/`batch_key` columns (COALESCE→0) — never put nullable dims in a unique index; `StockBalance::saving` syncs the keys.
- **Warehouse access enforcement**: every `WarehouseOps` and warehouse-scoped Procurement controller uses the `AuthorizesWarehouseAccess` trait (`scopeQueryToAccessibleWarehouses`, `abortUnlessWarehouseAccess`, `scopeWarehouseOptionsQuery`). Organization scope = unrestricted; warehouse/branch scope = assigned warehouses only (branch → `type=branch` warehouses). Server-side only — `@can`/sidebar hiding is not security. `access_scope` NULL on a model instance means Organization (matches DB default).
- **Movement types** (`StockMovementType`): goods_receipt, qc_acceptance, qc_rejection, putaway, stock_adjustment, transfer_out, transfer_in, manual_receipt, supplier_return, reservation, reservation_release, damage, expiry.
- **Stock provider**: `LedgerStockBalanceProvider` (App\Services\Inventory) feeds Phase 2 replenishment from the ledger — on_hand/reserved from `stock_balances`, incoming = submitted PO qty − GRN received. `UnavailableStockBalanceProvider` kept for tests.
- **Locations**: Warehouse→Zone→Rack→Bin; unique codes per scope; bin types + capacity; delete blocked when referenced; inactive excluded.
- **GRN**: `ReceivingService`; receivable only for eligible (non-draft/non-cancelled) POs; partial receiving; over-receipt rejected; stock lands in `qc_hold` unless QC not required; batches created at receiving.
- **QC**: templates (checklist items, response types, category/item assignment) + inspections; accepted+rejected+quarantined = inspected ≤ qc_hold; accepted → on_hand eligible; snapshots are immutable.
- **Putaway**: `PutawayService` moves accepted qc_hold → on_hand at bin; split across bins allowed.
- **Stock/batches/barcodes/labels/picking**: read-only stock overview + movement history; `InventoryBatch` with expiry alerts (FEFO > FIFO); `ItemBarcode` multi-type lookup; Code128 labels print client-side via `public/js/scm.js`; `PickSuggestionService` suggests only (no dispatch), excludes expired/quarantined/rejected/inactive.
- **Expiry enforcement (Stages 6A/6B-i)**: expired stock can never become sellable. `InventoryBatch::expiryDatePassed()` (expires_at < today; the expiry date is the last valid day — aligned with ledger availability) is the ONLY canonical sellability check — `isExpired()`/`isPast()` were removed; do not reintroduce them. GRN confirm blocks expired/expiry-before-received-date lines unless `grn.receive_expired` + mandatory `expiry_exception_reason` (logged via `ActivityLogger` action `confirm_expired`); even then stock only enters `qc_hold`. `QcService::inspect` rejects `accepted > 0` on expired batches (rejected/quarantined still allowed); `putawayEligibleQuantity` returns 0 and `PutawayService::putaway` re-validates expiry inside the transaction. `StockLedgerService::availableInWarehouse/AtLocation/InBatch` now default `excludeUnavailable=true` — pass `false` only for physical-total reporting. `PickSuggestionService` and `TransferInService::verify` use the same canonical rule (a batch expiring today is still valid; the expired-batch TI override only triggers once the date has passed).
- **GRN batch resolution (6B-i)**: `ReceivingService::resolveBatch` resolves/creates per `(item_id, warehouse_id, batch_number)` inside the confirm transaction. Existence is checked with a NON-locking read (a `lockForUpdate` on a missing row takes gap locks and deadlocks concurrent first-time inserts); creators race on the unique index — the loser catches SQLSTATE 23000 and re-reads the winner under a record lock. Existing batches are locked by primary key; `reconcileBatchDates` fills missing `manufactured_at`/`expires_at` (first-known wins, audit-logged as `inventory_batch/dates_filled`), preserves matching dates, and rejects conflicting non-null dates with a `ValidationException` that rolls back the whole confirmation. `confirm()` retries the transaction up to 3× on InnoDB deadlock (40001/1213).
- **Counts/adjustments**: counts record system vs physical; adjustments need reason + approval → `stock_adjustment` ledger entry; no self-approval.
- **Transfers**: `TransferService`; draft→submitted→approved→dispatched→in transit→partially received→received/cancelled; dispatch reduces source on-hand, receipt adds destination on-hand; partial receipt + shortage/damage supported.
- **Supplier returns**: `SupplierReturnService`; dispatch posts `supplier_return` removing stock; replacements reference a replacement GRN that flows through normal GRN+QC — never direct stock.
- Permissions: `grn.*` (incl. `grn.receive_expired` — Warehouse Manager + admins only), `qc.*`, `qc_templates.manage`, `putaway.*`, `locations.*`, `stock.view`, `batches.*`, `barcode.manage`, `labels.print`, `picking.view`, `cycle_counts.*`, `adjustments.approve`, `transfers.*`, `supplier_returns.*`, `branches.*`.

## 9a. Branch Operations & Transfer In (Phase 4 — In Progress)

Routes: `/branches/*` (`branches.*`) and `/transfer-in/*` (`transfer-in.*`). Controllers in `App\Http\Controllers\BranchOps\` return HTML views for browsers and JSON when `expectsJson()` — all mutations branch on it, so API-style tests (`postJson`/`getJson`) keep working.

- **Branches** are `warehouses.type = 'branch'` — never a separate table. `BranchController` forces type server-side; employee assignment uses the existing `user_warehouse_access` pivot (`Warehouse::users()`), manager via `warehouses.manager_id`.
- **Transfer In (`TransferIn`/`TransferInItem`)** is the ONLY receiving path for branch-destined transfers — `TransferService::receive()` rejects `destinationWarehouse.type === Branch`. Manual TIs (no linked transfer) post `StockMovementType::ManualReceipt`; linked TIs post `TransferIn`.
- **Quantity semantics on `warehouse_transfer_items`**: `received_quantity` = accepted qty posted to stock; `damaged` = arrived unsellable; `shortage` = never arrived; `rejected` = arrived but refused. `inTransitQuantity() = dispatched − received − damaged − shortage − rejected`. TI line quantities (`accepted`/`damaged`/`rejected`/`missing`) accumulate onto these fields at verify.
- **Lifecycle**: draft (editable) → submitted (immutable) → verified (posts stock) / cancelled. No return-to-draft. Permissions split: `transfer_in.receive` captures/submits, `transfer_in.verify` posts; `verify_override` and `over_receive` are sensitive and granted narrowly (Branch Manager + admins only).
- **Verify concurrency**: single `DB::transaction`; `lockForUpdate` on the TI header, the linked `WarehouseTransfer`, and all referenced `WarehouseTransferItem` rows; remaining quantities are ALWAYS recomputed from locked rows — never trust draft snapshots. Over-receipt (`physical > remaining`) is blocked unless `transfer_in.over_receive` + per-line `over_receive_reasons` + `over_received` flag.
- **Hard blocks at verify**: negative qty; `accepted+damaged+rejected > physical`; `missing > remaining − physical`; bin not in destination branch or inactive; unconvertible unit; wrong-transfer line refs.
- **Override-gated** (need `transfer_in.verify_override` + `discrepancy_note`): incorrect item (`received_item_id ≠ item_id` — posts the RECEIVED item), expired batch accepted, scanned batch ≠ source batch.
- **Batches**: unique per `(item_id, warehouse_id, batch_number)` (migration `2026_12_25_100003` — it aborts with a clear error if legacy duplicates exist). TI resolves/creates a DESTINATION-warehouse batch (`inventory_batches.transfer_in_item_id` FK; `goods_receipt_item_id` untouched) — never attaches the source warehouse's batch. `GoodsReceiptItem::resolveBatch()` falls back to the identity triple because GRN batches are now shared across receipts of the same batch number (`ReceivingService::createBatch` resolves-or-creates + accumulates `received_quantity`).
- **TI schema**: `transfer_ins` (ti_number unique, warehouse=destination branch, nullable warehouse_transfer_id for manual, invoice_number reference-only) + `transfer_in_items` (decimal(16,4) qtys, `unique(transfer_in_id, warehouse_transfer_item_id)` — NULLs allowed for manual lines, `ledger_posted_at` anti-double-post marker).
- **TI UI (Stage 3)**: Blade screens under `resources/views/branch-ops/transfer-ins/` — index (filters + pagination), create (tabbed: transfer-linked picker vs manual with barcode/item-search line entry), edit (draft receiving form, PUT full-line replacement), verify (read-only reconciliation + over-receipt reason inputs keyed `over_receive_reasons[line_id]`), show (details + `activityLogs` morphMany). Shared JS is `public/js/ti-receive.js` (`window.TiReceive.init(config)`) — renders `lines[i][field]` rows, USB-scanner barcode lookup (Enter key), debounced item search, per-branch bin loading, live reconciliation hints. It is input-only; all rules stay server-side.
- **TI lookup APIs**: `GET transfer-in/api/branches/{b}/transfers` (eligible: in_transit/partially_received with remaining), `api/transfers/{t}/lines` (server-computed `inTransitQuantity()` remaining — never recompute in JS), `api/items?q=`, `api/branches/{b}/bins` (active only). `TransferInService::createForTransfer()` accepts an optional `warehouse_transfer_item_ids` selection and validates membership.
- **Barcode lookup reuse**: `GET warehouse/barcodes/api/lookup` now also accepts `transfer_in.create|receive` (previously `barcode.manage` only) and returns `item.unit_id`/`unit`/`is_active` + `batch.manufactured_at` for receiving prefill. Do NOT build a second lookup.

## 9b. Stock Disputes & Private Attachments (Phase 4 — Stage 4)

Routes: `/stock-disputes/*` (`stock-disputes.*`) and `/attachments/*` (`attachments.*`), controllers in `BranchOps\`. Disputes are investigation records anchored to VERIFIED TI lines — they NEVER mutate stock, TI lines or transfer quantities; any correction needs a separate authorized workflow.

- **Dispute schema**: `stock_disputes` (dispute_number `DSP-NNNNN`, required `transfer_in_id`/`transfer_in_item_id`/`item_id`/`warehouse_id`, denormalized transfer refs, `claimed_quantity` decimal(16,4)) + `stock_disputes.notes` (investigation notes as first-class rows). Enums: `DisputeType` (missing/damaged/rejected/incorrect_item), `DisputeStatus` (open→investigating/awaiting_response→resolved→closed; `allowedTransitions()` on the enum is the single source of truth), `DisputePriority`, `DisputeResolution`.
- **`StockDisputeService`** owns all transitions: `openFromTransferInItem()` (requires verified TI + matching discrepancy + no active duplicate per line+type), `assign()`, `setPriority()`, `transition()` (non-terminal only — resolve/close have dedicated methods), `resolve()` (requires resolution_type + notes), `close()` (resolved-only, terminal), `addNote()`. All actions `ActivityLogger`-logged with from/to values.
- **Discrepancy candidates** are computed on the verified TI show page via `discrepancyCandidates()`/`existingDisputeTypes()` — suggestions only, never auto-created.
- **Attachments**: polymorphic `attachments` table (`attachable` morphTo TransferIn/TransferInItem/StockDispute), private `local` disk under `attachments/{transfer-ins|transfer-in-items|stock-disputes}/`, UUID filenames, real-MIME validation (PDF/JPG/PNG/WEBP, 5 MB max via `getMimeType()` not extension). NEVER public URLs — downloads go through `GET attachments/{id}/download` which re-checks `attachments.view` + parent warehouse access.
- **Deletion rules** (`Attachment::deletionAllowed()`): draft TI/TI-item attachments deletable (follow TI edit rules); submitted+verified TI evidence is add-only; closed-dispute attachments immutable. Controller additionally requires uploader-or-`attachments.manage`.
- **Upload rules**: draft TIs and open disputes accept uploads; submitted TIs and closed disputes reject them.

## 9c. Demand Templates & Branch Demands (Phase 4 — Stage 5a)

Routes: `/demand-templates/*` (`demand-templates.*`) and `/branch-demands/*` (`branch-demands.*`), controllers in `BranchOps\`. Demands are requirement documents only — **zero stock effects**; allocation/reservation/picking arrive in later stages.

- **Schema**: `demand_templates` + `demand_template_items` (org-wide presets, `is_active`, soft deletes) and `branch_demands` (`demand_number` `DEM-NNNNN`, `warehouse_id` = branch warehouse, nullable `demand_template_id` `nullOnDelete` so template deletion preserves history, `period`, `status`) + `branch_demand_items` (`requested_quantity` decimal(16,4), `required_date`, `notes`). Same item may appear on multiple lines (different dates/purposes) — no uniqueness constraint.
- **Lifecycle**: `draft → submitted` only (`DemandStatus` enum). Submitted demands are immutable server-side: `edit`/`update`/`submit`/`destroy` all gate on `isEditable()`; deletion is draft-only. Amendment/cancellation is a future Stage 5b workflow — do not add transitions ad hoc.
- **Services**: `DemandTemplateService` (CRUD + `syncItems` line replacement) and `BranchDemandService` (`createDraft`, `updateDraft` full-line replacement, `submit`, `deleteDraft`, `nextDemandNumber`). Both validate every line server-side: active item, active unit, `UnitConversionService::toBase()` compatibility, qty > 0.
- **Numbering**: `DEM-NNNNN` via `withTrashed()->lockForUpdate()->max('id')` inside the creation transaction — same convention as PO/TI. Rolled-back transactions consume auto-increment ids so test environments can show gaps; production sequence is contiguous.
- **Template independence**: demands copy template lines as ordinary form rows (`lines[i][...]`); `demand_template_id` is a reference only. `GET branch-demands/api/templates/{t}/lines` feeds client-side prefill — the server re-validates all lines on store, so template edits/deletion never affect existing demands.
- **Authorization**: `demand_templates.{view,create,edit,delete}` (org-level, no warehouse scope) and `branch_demands.{view,create,edit,submit}`. Every demand action enforces permission + `abortUnlessWarehouseAccess` on `warehouse_id` + `abortUnlessBranchWarehouse` (type=branch only, abort 422). Branch-scoped users see only their branches' demands.
- **UI**: `branch-ops/demand-templates/{index,form}` and `branch-ops/branch-demands/{index,form,show}`; dynamic line rows via vanilla JS `<template>` option lists (same pattern as PO form); sidebar order: Branches → Demand Templates → Branch Demands → Transfer In → Stock Disputes.
- **Stage 5b boundaries**: `branch_demands.warehouse_id` is the requesting branch; allocations reference demand + items via `branch_demand_allocations` tables. Do NOT add reservation fields or stock effects here.

## 9d. Allocations — Draft Core (Phase 4 — Stage 5b-i)

Routes: `/allocations/*` (`allocations.*`), controller `BranchOps\AllocationController`, views `branch-ops/allocations/{index,form,show}`. Sidebar order: Branches → Demand Templates → Branch Demands → Allocation Approvals → Amendment / Cancellation → Transfer In → Stock Disputes.

- **Schema**: `document_counters` (`counter_key` unique + `last_number`) backs `DocumentNumberService::next($key,$prefix)` — row-locked `lockForUpdate()` counter inside the caller's transaction; used for NEW doc types only (`AL-`, future `CR-`). Existing DEM/PO/TI numbering untouched. `branch_demand_allocations` = one header per (demand line × source warehouse × revision): `allocation_number` unique, `allocated_quantity` in the **demand line's transaction unit**, lifecycle counters (`reserved/picked/released/dispatched` decimal(16,4) default 0), approval metadata columns reserved for 5b-ii, soft deletes. `UNIQUE(branch_demand_item_id, source_warehouse_id, revision)` — revisions preserve history; `nextRevision()` uses `withTrashed()` because soft-deleted drafts still occupy a revision slot. `branch_demand_allocation_lines` = exact stock-row breakdown: `stock_balance_id` (nullOnDelete) + `warehouse_bin_id`/`inventory_batch_id`/`item_id`/`unit_id` snapshots, `allocated_quantity`/`base_quantity` in **stock (base) units**, status active/released/consumed/cancelled. FK/index names on the lines table are shortened (`bdal_*`) — MySQL 64-char identifier limit.
- **Lifecycle**: `draft → pending_approval` only (`AllocationStatus`). `isEditable()` = draft; edit rebuilds lines, submit stamps actor. Approval/rejection/reservations are Stage 5b-ii — **no `StockLedgerService` calls exist in this stage** (verified by inventory-isolation test).
- **AllocationService rules**: demand must be `submitted`; source warehouse must be active + non-branch (`type != branch`); item re-checked `active()`; one non-terminal allocation per (demand item, source warehouse) enforced under the demand-row lock; allocated qty ≤ requested remainder; qty converted once via `UnitConversionService::toBase()` then split across `StockLedgerService::allocatableBalances()` rows (bin/batch ordered — deterministic, NOT FEFO) in base units with bcmath. Eligible stock = active batch + unexpired + active bin + `availableQuantity() > 0` (QC-hold is a separate bucket, never counted).
- **Lock order** (canonical, all allocation ops): `branch_demands` → `branch_demand_items` (ORDER BY id) → `branch_demand_allocations` → `stock_balances`.
- **Authorization**: `allocations.{view,create,edit,submit,delete}`. Mutations require access to BOTH the demand's branch warehouse AND each `source_warehouse_id`. NOTE: `access_scope=branch` users can only reach branch-type warehouses (`User::accessibleWarehouseIds()` filters by type), so branch-scoped users are effectively view-only for allocations. Approve/reject permissions intentionally NOT created yet (5b-ii).
- **API**: `GET allocations/api/demands/{d}/lines` (lines + remaining qty), `GET allocations/api/availability?item_id&warehouse_id` (eligible balances breakdown) — hints only; server re-validates everything.

### 9d-i. Approval & Reservations (Stage 5b-ii)

Lifecycle extended to `draft → pending_approval → approved | rejected`. `approve()`/`reject()` on `AllocationService`; routes `allocations/{a}/approve|reject`; permissions `allocations.approve`/`allocations.reject` granted to **SCM + Warehouse Manager only**.

- **Reservation semantics** (verified ledger behavior): per allocation line, `StockLedgerService::record(StockMovementType::Reservation, warehouseId, [line], reference: $allocationLine, ...)` with `bucket=reserved`, `direction=in`, `quantity = line->base_quantity` (base units; `unit_id` = item stock unit so `toBase` is identity). **Never** `transferBucket()` and never touch `stock_balances` directly. `on_hand` unchanged; `reserved` rises; available falls. One `stock_movements` row per allocation line, polymorphic `reference` = the exact `BranchDemandAllocationLine`.
- **Approval transaction**: lock demand → items → allocation → balance rows (`WHERE IN ... ORDER BY id FOR UPDATE`) → revalidate EVERY line (balance exists & matches item/warehouse, bin active+same warehouse, batch active+unexpired, `availableQuantity() >= base_quantity`) → post reservations in `stock_balance_id` order → set line `reserved_quantity = base_quantity`, header `reserved_quantity = allocated_quantity` (doc units; reserved==allocated since approval is all-or-nothing) + `approved_by/at` → `AllocationStatus::Approved`. Any failure rolls back everything — status stays `pending_approval`, zero movements.
- **Rejection**: `reason` required (stored in `rejection_reason`, added by `2026_12_30_110000` migration); sets `rejected_by/at` + status; no stock effects; terminal — frees the (item, warehouse) pair for a new revision.
- **Concurrency**: double-approve blocked by status check under row lock; competing allocations serialize on balance rows — second approval sees reduced `availableQuantity()` and fails cleanly. `lockBalance()` inside `record()` re-locks already-held rows (same tx, no deadlock).
- **Future stages**: release/reallocate (5b-iii amendments will post `ReservationRelease` per line), picking consumes `picked_quantity`, dispatch posts `TransferOut` with `on_hand`+`reserved` out lines per balance row.

### 9d-ii. Amendments & Cancellations (Stage 5b-iii)

Routes `/demand-changes/*` (`demand-changes.*`), controller `BranchOps\DemandChangeController`, views `branch-ops/demand-changes/{index,form,show}`, service `DemandChangeService`. Sidebar: Allocation Approvals → **Amendment / Cancellation** → Transfer In.

- **Schema**: `branch_demand_change_requests` — `change_number` (`CR-` via `document_counters` key `change_request`), `type` (`amendment|cancellation`), `status` (`pending|approved|rejected`), immutable `original_payload`/`proposed_payload` JSON snapshots, `reason`, requester + reviewer metadata, soft deletes. `branch_demand_items` gained `deleted_at` (soft deletes) — removed lines are soft-deleted because `branch_demand_allocations.branch_demand_item_id` is `restrictOnDelete` and allocation history must survive. `DemandStatus::Cancelled` added.
- **Snapshots**: `original_payload` = `{header:{period,notes,status}, lines:[{id,item_id,unit_id,requested_quantity,required_date,notes,item,unit}]}`. Proposed lines carry `id` for existing demand items, no `id` for additions; absent ids = removals. **MySQL JSON columns reorder object keys** — drift comparison MUST canonicalize (recursive `ksort`) before `!==`.
- **Lifecycle**: `pending → approved|rejected`, terminal. One pending request per demand enforced under the demand-row lock at request time. Branch Managers (`demand_changes.request`) submit for their accessible branches; SCM + Warehouse Manager (`demand_changes.approve`/`reject`) review — Branch Managers can never approve.
- **Amendment reconciliation** (all inside one tx, canonical lock order demand → items → allocations → balances → change-request-last):
  - qty decrease → release `held − new` proportionally across approved allocations by `reserved_quantity` (last absorbs rounding); within an allocation, lines release from **highest id downward** (earliest-picked rows stay reserved).
  - qty increase / date / notes only → no releases, no movements; remainder awaits normal allocation flow.
  - item or unit change → release ALL reservations on that demand item, cancel its allocations, apply new identity — reservations never transfer between items.
  - line removal → release all + cancel allocations + **soft-delete** the demand item.
  - header `allocated_quantity`/line `allocated_quantity`+`base_quantity` stay immutable history; `reserved_quantity` = currently held, `released_quantity` = cumulative.
- **Release ledger**: per touched allocation line, `record(ReservationRelease, sourceWarehouse, [{item, quantity=base_qty, unit_id=stock unit, bucket=reserved, direction=out, bin, batch}], reference: $allocationLine)`. `on_hand` unchanged; `reserved` falls; available rises. Ledger stores `out` quantities **negative** in `base_quantity`. Line `reserved_quantity` decremented, `released_quantity` incremented, status → `released` at zero; allocation mirrors in doc units and → `cancelled` when fully released.
- **Cancellation**: releases every outstanding reservation, cancels all non-terminal allocations (incl. pending/draft which hold no stock), sets demand `cancelled`. Guard `assertNoDownstreamActivity()` checks `picked_quantity`/`dispatched_quantity` — **future picking/dispatch stages MUST populate these counters for the guard to work**; until then it validates persisted state only.
- **Gotcha**: never column-constrain eager loads (`items.item:id,sku,name`) on models later used for unit conversion — missing `unit_id` breaks `toBase()`. Load full relations in snapshots.
- **Historical relationships**: `branch_demand_items` is soft-deleted. `BranchDemand::items()` stays scoped (active lines only — forms, allocation creation, snapshots). `BranchDemandAllocation::demandItem()` uses `->withTrashed()` so cancelled allocations still resolve their original line. `branch_demand_allocations.item_id` (added `2026_12_30_140000`) snapshots the item at allocation time — display item identity via `$allocation->item` (fallback `demandItem->item`), NEVER via `demandItem->item` alone, because amendments can re-point the demand line to a different item. `BranchDemandItem::allocations()` works from trashed parents for per-line history.

### 9d-iii. Hardening invariants (Stage 5b-iv)

Verified by `tests/Feature/BranchDemandAllocationLifecycleTest.php` + existing suites. Treat these as regression contracts:

- **Reconciliation invariant** (per allocation line, once its reservation exists): `base allocated_quantity == base reserved_quantity + base released_quantity` — released is *cumulative*; `reserved_quantity` is *currently held*. Header quantities are doc-unit and are NOT directly comparable to line base-unit quantities — convert once via `UnitConversionService::toBase()`.
- **Ledger contract**: every `Reservation`/`ReservationRelease` movement must have `reference` = the exact `BranchDemandAllocationLine`, `bucket=reserved`, base-unit quantity, `unit_id` = item stock unit. `on_hand` is never touched by reserve/release; `out` directions are stored negative. No path may mutate `stock_balances` except `StockLedgerService`.
- **Downstream guard contract**: `DemandChangeService::assertNoDownstreamActivity()` reads `picked_quantity`/`dispatched_quantity` on demand items (and allocation-level equivalents where defined). **Stage 5c picking and later dispatch MUST increment these persisted counters** for cancellation protection to be real — until then the guard only validates zero-valued state. Any new consumption path must either populate the counters or extend the guard.
- **Authorization matrix**: `branch_demands.*`/`demand_changes.request` → branch-scoped roles on their accessible branch warehouses; `allocations.*` mutations → access to BOTH demand branch warehouse AND every `source_warehouse_id`; `allocations.{approve,reject}` + `demand_changes.{approve,reject}` → SCM + Warehouse Manager only; Branch Manager can request but never approve change requests. Warehouse Officers have no approve/reject grants.
- **Concurrency**: canonical lock order `branch_demands → branch_demand_items → branch_demand_allocations → stock_balances`, with `branch_demand_change_requests` locked LAST (never before demand/allocations — would invert order). Status is re-checked after locking; balances re-locked `ORDER BY id FOR UPDATE`; availability recomputed under lock. Deterministic duplicate/serial scenarios are tested; true parallel races rely on InnoDB row locks — see deployment notes for a manual concurrency procedure.
- **Numbering**: `document_counters` rows are `lockForUpdate()`'d inside the creation transaction for `AL-`/`CR-`; unique `allocation_number`/`change_number` columns backstop duplicates; rollbacks do not consume counter values (auto-increment gaps possible in tests, contiguous in production).

---

## 10. Future Module Compatibility

Planned future modules (DO NOT implement prematurely unless requested):
- Purchase Requisitions, PO approval workflow, Stock Issuance
- Branch Operations, Inventory Auditing, Reporting and Analytics

When designing new changes, preserve clean foreign keys, `isReferenced()` hooks, `activity_logs` auditing, `access_scope`, and modular route/controller/view grouping. All inventory mutations must go through `StockLedgerService`.

---

## 11. Documentation Maintenance

Whenever a new design decision, component, package, or architectural convention is approved by the user, update **both** `docs/AI_PROJECT_GUIDELINES.md` and `.ai/skills/scm-development/SKILL.md` so future AI models stay aligned.
