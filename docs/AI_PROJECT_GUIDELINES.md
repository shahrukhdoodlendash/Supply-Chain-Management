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

## 9. Future Expansion Principles

Planned modules (do **not** implement until explicitly requested):
- Procurement Management, Purchase Requisitions, Purchase Orders, Vendor Management
- Warehouse Operations, Inventory Management, Goods Receiving, Stock Issuance, Stock Transfers
- Branch Operations, Inventory Auditing, Reporting and Analytics

Preserve extensibility via clean foreign keys, `isReferenced()` hooks, `activity_logs`, `settings` key-value storage, and modular controller/view directories.
