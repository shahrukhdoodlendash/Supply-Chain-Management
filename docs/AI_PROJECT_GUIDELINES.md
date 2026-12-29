# AI Project Guidelines — Supply Chain Management System (SCM)

> **Canonical Reference:** This document is the single source of truth for any AI coding assistant or human developer working on this repository. Keep it synchronized with `.ai/skills/scm-development/SKILL.md`.

---

## 1. Project Overview

The **Supply Chain Management System (SCM)** is a modular, enterprise-grade Laravel monolithic application designed to scale cleanly from Phase 1 (**Master Setup & System Settings**) into full procurement, warehouse operations, inventory control, branch operations, auditing, and reporting.

Current implemented modules (**Phase 1**):
- **Authentication & Profile:** Session auth (email or username), active-user middleware, `last_login_at`, self-profile edit, password change.
- **Dashboard:** Live Master Setup KPIs + Recent Activity (`activity_logs`).
- **Master Setup:** Currencies, Units of Measurement (UOM), Item Categories, Items (catalog, CSV export/import template, item history), Warehouses, Items & PAR Targets.
- **System Settings:** User Access Management (including roles, access scopes, warehouse assignments, password reset, and **user impersonation**), Role Management, Permission Management (matrix), Site Settings.

---

## 2. Technology Stack

| Layer | Technology | Installed / Target |
|---|---|---|
| Language | PHP | `8.4.29` (`^8.3`) |
| Backend Framework | Laravel | `13.48.0` (`^13.17`) |
| Templating | Laravel Blade | Built-in |
| CSS Framework | Bootstrap 5 | `5.3.3` + Bootstrap Icons `1.11.3` + `public/css/scm.css` |
| JavaScript | Vanilla JavaScript | `public/js/scm.js` + `fetch()` AJAX |
| Database | MySQL | Primary configured connection (`mysql`) |
| Authorization / RBAC | Spatie Laravel Permission | `8.6.5` (`^8.6`) |
| Testing | Pest | `5.5.0` (`pestphp/pest-plugin-laravel` `5.0.1`) |
| Code Style | Laravel Pint | `1.33.0` |

### Strict Frontend Restrictions
- Do **NOT** use React, Vue, Next.js, Angular, Svelte, EJS, or Node.js frontend frameworks without explicit approval.
- Do **NOT** use Tailwind CSS in SCM application views.
- Prefer **locally hosted assets over CDN dependencies** for future asset additions (Phase 1 currently loads Bootstrap 5, Bootstrap Icons, and Inter via CDN in `layouts/app.blade.php` and `layouts/guest.blade.php`).

---

## 3. Architecture & Directory Conventions

```text
app/
├── Enums/                    # Backed enums with label() & options()
├── Http/
│   ├── Controllers/
│   │   ├── Auth/             # LoginController
│   │   ├── MasterSetup/      # Currency, Unit, ItemCategory, Item, ParTarget, Warehouse
│   │   ├── Procurement/      # ProcurementTeam, Supplier, SupplierAssignment, SupplierItem, Replenishment, PurchaseOrder
│   │   ├── Settings/         # User, Role, Permission, SiteSetting
│   │   ├── DashboardController.php
│   │   └── ProfileController.php
│   ├── Middleware/           # EnsureUserIsActive ('active')
│   └── Requests/             # Form Request validation classes
├── Models/                   # Eloquent models with relationships, casts(), scopes, isReferenced()
├── Policies/                 # Resource authorization policies
└── Services/                 # Business logic & transactions (ActivityLogger, SettingService, CurrencyService, SkuGeneratorService)

public/
├── css/scm.css               # Design tokens & enterprise UI styles
└── js/scm.js                 # Sidebar drawer, confirm modal, toast helper, AJAX toggles

resources/views/
├── auth/
├── components/               # Reusable Blade components
├── dashboard/
├── layouts/                  # app.blade.php, guest.blade.php, partials/
├── master-setup/
├── procurement/              # replenishment/, teams/, suppliers/, purchase-orders/
├── profile/
└── settings/
```

---

## 4. UI/UX Standards & Design System

### Aesthetic
- Minimalistic, modern, professional enterprise SaaS layout.
- Neutral slate palette (`#f5f7fa` canvas, `#ffffff` surfaces, `#e2e8f0` borders, `#0f172a` text, `#64748b` muted text, `#1d4ed8` primary accent).
- No excessive gradients, glassmorphism, unnecessary animations, oversized headings, loud colors, or cluttered cards.

### Layout Structure
- **Sidebar** (`260px`, responsive drawer on `< 992px`): organization logo/name, Dashboard, collapsible groups (`Master Setup`, `System Settings`).
- **Topbar** (`60px`, sticky): breadcrumbs, global search foundation, notification button foundation, user profile dropdown.
- **Impersonation Banner:** visible whenever `session()->has('impersonator_id')` with a **Return to Admin** button.
- **Main Content:** `<x-page-header>`, `.scm-card` containers, `.scm-table` data tables, search/filter toolbars, Bootstrap 5 pagination, `<x-empty-state>`.

### Reusable Blade Components
- `x-page-header` (`resources/views/components/page-header.blade.php`)
- `x-status-badge` (`resources/views/components/status-badge.blade.php`)
- `x-alert` (`resources/views/components/alert.blade.php`) — blocking `error` messages
- `x-toast-container` (`resources/views/components/toast-container.blade.php`) — auto-dismissing `success`/`warning` & AJAX toasts via `window.scmToast()`
- `x-confirm-modal` (`resources/views/components/confirm-modal.blade.php`) — destructive/sensitive confirmations
- `x-empty-state` (`resources/views/components/empty-state.blade.php`)
- `x-form-input` (`resources/views/components/form-input.blade.php`)
- `x-form-select` (`resources/views/components/form-select.blade.php`)

---

## 5. Database Conventions

- Relational design with foreign keys, unique constraints, and appropriate indexes.
- Financial rates/exchange rates: `decimal(18, 6)`. Quantities/levels: `decimal(14, 3)`.
- Multi-step state changes (e.g., setting default currency, syncing settings/permissions): wrap in `DB::transaction()`.
- Reference protection: `restrictOnDelete()` + model `isReferenced()` helper returning clear validation/flash errors before deletion.
- Soft deletes on master records and users.
- **Never** store inventory balances inside `items` or treat `item_par_targets` as stock quantities.
- Keep strict separation between Master Data, Operational Data, Transactional Data, System Configuration, and Access Control.

---

## 6. Authorization & Security Standards

- RBAC powered by `spatie/laravel-permission`.
- Granular module permissions (`{module}.{action}`), including `users.impersonate`.
- Backend enforcement is mandatory on every protected route/action (`can()`, policies, middleware). Hiding UI buttons with `@can` is UX only.
- Protected `Super Admin` role via `Gate::before`; prevent self-deletion, self-deactivation, self-impersonation, impersonating inactive users, nested impersonation, and non-Super Admin impersonation of Super Admins.
- Maintain support for `access_scope` (`organization`, `warehouse`, `branch`) and `user_warehouse_access`.

---

## 7. Development Workflow

1. Understand the request and confirm scope.
2. Inspect existing files, sibling modules, routes, and permissions.
3. Plan the minimal set of affected files and outline briefly.
4. Implement in small, logical stages reusing existing components and patterns.
5. Enforce validation, reference integrity, and backend authorization.
6. Format modified PHP files with `vendor/bin/pint --format agent`.
7. Run relevant Pest feature tests and verify all assertions pass.
8. Summarize changed files and verification results.

---

## 8. Testing Requirements

- Framework: **Pest** (`tests/Feature/` and `tests/Unit/`).
- Create tests with `php artisan make:test --pest {Name}`.
- Cover happy paths, validation rules, business-rule invariants (uniqueness, reference protection, single active PAR config, etc.), and authorization boundaries (`403` for unauthorized roles).
- Environment note: in this local WAMP CLI PHP environment, `pdo_mysql` is enabled and `pdo_sqlite` is not enabled. Run tests against an isolated MySQL test database:
  ```powershell
  $env:DB_CONNECTION='mysql'; $env:DB_DATABASE='supplychain_test'; php artisan test --compact tests/Feature/ScmPhaseOneTest.php
  ```
- Never delete existing test files without approval.

---

## 9. Procurement Module (Phase 2)

Routes live under the `/procurement` prefix and are named `procurement.*` — always use the full `procurement.` prefix in `route()` calls and views.

### Modules

- **Replenishment Suggestions** — `ReplenishmentController`, `ReplenishmentService`, `ReplenishmentSuggestion` model. Suggestions are generated from active `item_par_targets` joined with stock data.
- **Procurement Teams** — `ProcurementTeamController`, `ProcurementTeam` model. Teams pivot to users (`procurement_team_user`-style member pivot), warehouses, and item categories.
- **Suppliers** — `SupplierController`, `SupplierAssignmentController`, `SupplierItemController`, `Supplier`/`SupplierWarehouseCategory`/`SupplierItem`/`SupplierItemPriceHistory` models. Supplier profile page uses tabs for assignments, sourced items, and PO history.
- **Purchase Orders** — `PurchaseOrderController`, `PurchaseOrderService`, `PoNumberGeneratorService`, `PurchaseOrder`/`PurchaseOrderItem` models.

### Replenishment calculation

`App\Services\ReplenishmentService` computes per item+warehouse:

```text
Available  = OnHand - Reserved
Projected  = Available + Incoming
Suggested  = max(0, PAR_Target - Projected)
```

Stock data comes from the `App\Services\Inventory\StockBalanceProvider` contract. Until real inventory transactions exist, `UnavailableStockBalanceProvider` returns `null` for all quantities — suggestions are then stored with null stock/suggested quantities and **no priority**, visibly distinct from genuine zero stock. Never display fabricated stock numbers. Re-running `refresh()` upserts pending suggestions and never duplicates or resurrects dismissed/converted ones.

Priority (`ReplenishmentPriority`: critical/high/normal/low) derives from projected stock vs `min_quantity`/`reorder_threshold`. Dismiss requires a reason and is recorded, not deleted.

### Purchase order lifecycle

`PurchaseOrderStatus`: `draft` → `submitted` (foundation only — approval/receiving are future phases; do not add fake approval actions). Draft rules:

- Drafts never affect inventory, goods receipts, or incoming stock.
- Only drafts may be edited or deleted; submitted POs are immutable.
- All totals are recalculated server-side in `PurchaseOrderService` — never trust client totals.
- Header + line items are saved inside `DB::transaction()` with `created_by`/`updated_by` maintained.
- Draft POs can be created from replenishment suggestions (grouped by warehouse+supplier), duplicated, and previewed/printed.

### Supplier relationships

- `supplier_warehouse_categories` defines which suppliers may serve which warehouse/category scopes; duplicates are prevented and inactive suppliers cannot be assigned or used on new POs.
- `supplier_items` records sourcing (supplier item code, price, MOQ, lead time, preferred flag, effective dates). Price changes archive the old price into `supplier_item_price_history` — never overwrite history.
- Referenced suppliers cannot be deleted (soft-delete guard via `isReferenced()`-style checks).

### Procurement permissions

Granular `{module}.{action}` permissions seeded in `PermissionAndRoleSeeder` (`replenishment.*`, `procurement_teams.*`, `suppliers.*`, `supplier_assignments.manage`, `supplier_sourcing.manage`, `purchase_orders.*`). Backend enforcement via `can()`/`abort_unless()` is mandatory.

---

## 10. Warehouse Operations Module (Phase 3)

Routes live under the `/warehouse` prefix, named `warehouse.*`. Controllers are in `App\Http\Controllers\WarehouseOps\`; domain logic in `App\Services\` (`ReceivingService`, `QcService`, `PutawayService`, `PickSuggestionService`, `TransferService`, `SupplierReturnService`, `StockLedgerService`).

### Stock ledger — source of truth

`App\Services\StockLedgerService::record(StockMovementType $type, Warehouse|int $warehouse, array $lines, ?Model $reference, ...)` is the **only** sanctioned way to change inventory. It runs in a `DB::transaction`, writes `stock_movements` + `stock_movement_items` (auditable history with morph reference to the originating GRN/QC/putaway/transfer/count/return), and updates the `stock_balances` projection with row locking. `out` lines fail with a `ValidationException` when the bucket is insufficient. Never edit balances or stock tables directly.

Each line targets a quantity **bucket**: `on_hand`, `reserved`, or `qc_hold` (constants `StockLedgerService::BUCKET_*`). Quantities are always positive; `direction` (`in`/`out`) decides the sign. Optional `warehouse_bin_id`, `inventory_batch_id`, `unit_id` give location/batch granularity.

### Unit normalization (mandatory)

- `items.unit_id` is the item's **stock-keeping (base) unit** and must reference a base unit (`units.base_unit_id IS NULL`); `ItemController` enforces this on create/update.
- `stock_balances` quantities and `stock_movement_items.base_quantity` are always in the item's stock unit.
- `App\Services\UnitConversionService::toBase()` converts a transaction quantity + unit into base units using **bcmath only** — never PHP floats as the source of truth. Resolution order: stock unit (factor 1) → `items.purchase_unit_id` + `purchase_conversion_factor` → `units.base_unit_id`/`conversion_factor` chain (same dimension, cycle-guarded, depth ≤ 10).
- `stock_movement_items.quantity` + `unit_id` preserve the **original transaction** quantity/unit; `base_quantity` is the signed normalized amount actually applied to balances. Ledger lines are normalized centrally in `StockLedgerService::applyLine()` — services must never pre-convert.
- Services that allocate stock against balances (`TransferService::dispatch`, `SupplierReturnService::dispatch`) compare and allocate in **base units**, then post ledger lines in the stock unit to avoid double conversion. Document quantities stay in transaction units.
- `php artisan inventory:normalize-units` backfills `base_quantity` on pre-existing ledger lines (= `quantity`, since history was effectively base-unit) and audits items/lines with non-base units. It never recomputes history through conversion factors.

### Availability API

Use the explicit methods — do not call the legacy point-lookup `available()` for aggregates:

- `availableInWarehouse(itemId, warehouseId, ?batchId, excludeUnavailable)` — warehouse aggregate.
- `availableAtLocation(itemId, warehouseId, binId, ?batchId, excludeUnavailable)` — exact bin (+ optional batch).
- `availableInBatch(itemId, warehouseId, batchId, excludeUnavailable)` — batch aggregate.
- `allocatableBalances(...)` — yields the `StockBalance` rows backing an allocation (used by transfer dispatch / supplier returns).
- `onHandTotal` / `reservedTotal` / `qcHoldTotal` — per-warehouse bucket sums.

`excludeUnavailable = true` excludes expired/quarantined batches and inactive bins. `available()` retains its original exact-dimension semantics for BC; `null` dimensions match only the NULL-dimension row.

### Balance uniqueness

`stock_balances` uniqueness is enforced by generated columns `bin_key`/`batch_key` (`COALESCE(dim, 0)`) inside `sb_item_wh_bin_batch_unique` — MySQL unique indexes treat NULLs as distinct, so nullable dimensions cannot appear directly. `StockBalance::saving` keeps the keys in sync. `StockLedgerService::lockBalance()` retries the select on unique-violation races.

`StockMovementType` values: `goods_receipt`, `qc_acceptance`, `qc_rejection`, `putaway`, `stock_adjustment`, `transfer_out`, `transfer_in`, `supplier_return`, `reservation`, `reservation_release`, `damage`, `expiry`.

`App\Services\Inventory\LedgerStockBalanceProvider` implements the Phase 2 `StockBalanceProvider` contract from the ledger (on-hand/reserved from `stock_balances`; incoming = submitted-PO ordered qty minus GRN-received qty). `UnavailableStockBalanceProvider` remains for tests/fallback.

### Modules

- **Locations** — `WarehouseZone → WarehouseRack → WarehouseBin` hierarchy; codes unique per scope; bins carry type (`BinType`) and capacity; deletion blocked when stock or transactions reference them; inactive locations excluded from operations.
- **GRN / Receiving** — `ReceivingService` + `GoodsReceipt`/`GoodsReceiptItem`. Only non-draft, non-cancelled POs are receivable; partial receiving supported; over-receipt beyond outstanding qty is rejected. Received qty enters `qc_hold` (or `on_hand` when QC is not required); batches are created at receiving. Statuses: draft → received/partially received/fully received/cancelled.
- **QC** — `QcService` + checklist templates (`QcChecklistTemplate`/`Item`/`Assignment`, response types pass-fail/yes-no/numeric/text/multiple-choice) and inspections (`QcInspection` + items + immutable response snapshots). Rule: accepted + rejected + quarantined = inspected; inspected ≤ available qc_hold. Accepted moves qc_hold → on_hand-eligible; rejected/quarantined never become available.
- **Putaway** — `PutawayService`; moves accepted (qc_hold) stock into a bin (qc_hold → on_hand at location); supports splitting across bins; history preserved.
- **Stock overview / movements** — read-only views over `stock_balances` joined to item/category/warehouse/location/batch; movement history from the ledger.
- **Batches & expiry** — `InventoryBatch` (mfg/expiry dates, supplier/GRN traceability); configurable expiry alert thresholds; expired stock excluded from pick suggestions; FEFO preferred over FIFO when expiry applies.
- **Barcodes & labels** — `ItemBarcode` (item/supplier/internal/batch/location types; not assumed globally unique across suppliers) + lookup; printable labels render Code128 client-side via `public/js/scm.js`.
- **Pick suggestions** — `PickSuggestionService`; FIFO/FEFO/location-priority strategies; excludes expired, quarantined, rejected, and inactive-location stock; suggestions only — no dispatch workflow yet.
- **Cycle counts & adjustments** — `StockCount`/`StockCountItem` record system vs physical qty; `StockAdjustment` requires a reason and approval before posting a `stock_adjustment` ledger movement; audit history preserved; users may not approve their own adjustments.
- **Warehouse transfers** — `TransferService` + `WarehouseTransfer`/`Item`. Lifecycle draft → submitted → approved → dispatched → in transit → partially received → received/cancelled. Dispatch reduces source on-hand; receipt adds destination on-hand; partial receipts, shortages, and damage supported; stock is never available at destination before receipt.
- **Supplier returns & replacements** — `SupplierReturnService` + `SupplierReturn`/`Item`/`SupplierReplacement`. Lifecycle draft → submitted → approved → dispatched → completed/rejected/cancelled. Dispatch posts a `supplier_return` movement removing stock; replacements only reference a replacement GRN which flows through normal receiving + QC.

### Warehouse permissions

Granular `{module}.{action}` permissions seeded in `PermissionAndRoleSeeder` covering `grn.*`, `qc.*`, `qc_templates.manage`, `putaway.*`, `locations.*`, `stock.view`, `batches.*`, `barcode.manage`, `labels.print`, `picking.view`, `cycle_counts.*`, `adjustments.approve`, `transfers.*`, `supplier_returns.*`.

**Access-scope enforcement is server-side and mandatory.** `User::accessibleWarehouseIds()` returns `null` for organization scope (unrestricted) or the assigned warehouse IDs for warehouse/branch scope (branch scope is further limited to `warehouses.type = branch`). All `WarehouseOps` and warehouse-scoped Procurement controllers use the `App\Http\Controllers\Concerns\AuthorizesWarehouseAccess` trait: `scopeQueryToAccessibleWarehouses()` on list queries, `abortUnlessWarehouseAccess()`/`abortUnlessRequestWarehouseAccess()` on record-level and mutating actions, and `scopeWarehouseOptionsQuery()` for warehouse dropdowns. These checks are additive to `can()` permission checks — never rely on hidden sidebar links or Blade `@can` for security. Branch-destined `warehouse_transfers` cannot be received via `TransferService::receive()`; they must flow through the future Transfer In (TI) flow to keep a single authoritative stock posting.

---

## 11. Future Expansion Principles

Planned modules (do **not** implement until explicitly requested):
- Purchase Requisitions, PO approval workflow, Stock Issuance
- Branch Operations, Inventory Auditing, Reporting and Analytics

Preserve extensibility via clean foreign keys, `isReferenced()` hooks, `activity_logs`, `settings` key-value storage, and modular controller/view directories.
