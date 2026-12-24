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
- Use `decimal` columns for financial values (`exchange_rate` `decimal(18,6)`) and quantities (`decimal(14,3)`).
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
- **Movement types** (`StockMovementType`): goods_receipt, qc_acceptance, qc_rejection, putaway, stock_adjustment, transfer_out, transfer_in, supplier_return, reservation, reservation_release, damage, expiry.
- **Stock provider**: `LedgerStockBalanceProvider` (App\Services\Inventory) feeds Phase 2 replenishment from the ledger — on_hand/reserved from `stock_balances`, incoming = submitted PO qty − GRN received. `UnavailableStockBalanceProvider` kept for tests.
- **Locations**: Warehouse→Zone→Rack→Bin; unique codes per scope; bin types + capacity; delete blocked when referenced; inactive excluded.
- **GRN**: `ReceivingService`; receivable only for eligible (non-draft/non-cancelled) POs; partial receiving; over-receipt rejected; stock lands in `qc_hold` unless QC not required; batches created at receiving.
- **QC**: templates (checklist items, response types, category/item assignment) + inspections; accepted+rejected+quarantined = inspected ≤ qc_hold; accepted → on_hand eligible; snapshots are immutable.
- **Putaway**: `PutawayService` moves accepted qc_hold → on_hand at bin; split across bins allowed.
- **Stock/batches/barcodes/labels/picking**: read-only stock overview + movement history; `InventoryBatch` with expiry alerts (FEFO > FIFO); `ItemBarcode` multi-type lookup; Code128 labels print client-side via `public/js/scm.js`; `PickSuggestionService` suggests only (no dispatch), excludes expired/quarantined/rejected/inactive.
- **Counts/adjustments**: counts record system vs physical; adjustments need reason + approval → `stock_adjustment` ledger entry; no self-approval.
- **Transfers**: `TransferService`; draft→submitted→approved→dispatched→in transit→partially received→received/cancelled; dispatch reduces source on-hand, receipt adds destination on-hand; partial receipt + shortage/damage supported.
- **Supplier returns**: `SupplierReturnService`; dispatch posts `supplier_return` removing stock; replacements reference a replacement GRN that flows through normal GRN+QC — never direct stock.
- Permissions: `grn.*`, `qc.*`, `qc_templates.manage`, `putaway.*`, `locations.*`, `stock.view`, `batches.*`, `barcode.manage`, `labels.print`, `picking.view`, `cycle_counts.*`, `adjustments.approve`, `transfers.*`, `supplier_returns.*`.

---

## 10. Future Module Compatibility

Planned future modules (DO NOT implement prematurely unless requested):
- Purchase Requisitions, PO approval workflow, Stock Issuance
- Branch Operations, Inventory Auditing, Reporting and Analytics

When designing new changes, preserve clean foreign keys, `isReferenced()` hooks, `activity_logs` auditing, `access_scope`, and modular route/controller/view grouping. All inventory mutations must go through `StockLedgerService`.

---

## 11. Documentation Maintenance

Whenever a new design decision, component, package, or architectural convention is approved by the user, update **both** `docs/AI_PROJECT_GUIDELINES.md` and `.ai/skills/scm-development/SKILL.md` so future AI models stay aligned.
