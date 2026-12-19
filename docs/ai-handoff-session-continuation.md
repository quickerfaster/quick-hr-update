# AI Handoff — Session Continuation

> **Status:** All planned phases (1-4) complete. Platform staff roles implemented (Phases A-I).
> **Date:** Updated 2026-12-19
> **Branch:** `feature/multitenancy`
> **Latest Commit:** [`5c0037d`](https://github.com/quickerfaster/quick-hr-update/commit/5c0037d)
> **All tests:** 91 tests, 128 assertions — ✅ PASSING
>
> **Next:** Phase 5 — Staging deployment & smoke testing (operational, requires server access)

---

## Project Overview

**WidelyHR** — Nigerian HR SaaS with:
- **Laravel 11** backend with `QuickerFaster/UILibrary` package
- **Multi-tenant** via subdomain + database-per-client
- **Multi-company** within each client via `HasCompanyScope` trait

### Locations

| Component | Path |
|-----------|------|
| Laravel backend | `/Users/mac/Projects/LaravelProjects/hr-consuming-app` |
| UI Library (package) | `/Users/mac/Projects/Libraries/ui-library` |
| Android Clock App | `/Users/mac/Projects/LaravelProjects/hr-consuming-app/android-clock-app` |

### Git Branches

| Branch | Purpose | Latest Commit |
|--------|---------|---------------|
| `main` | Production — NO multi-tenancy code | `71bb1f6` Add download index |
| `feature/multitenancy` | **ACTIVE** — MT + signup + all work | `274e6e3` Merge main (contains everything) |

**`main` must remain MT-free.** All development continues on `feature/multitenancy`. When MT is fully functional, it will be merged into `main`.

---

## Library Philosophy (UILibrary)

- The UILibrary is a **Laravel package** providing data tables, dashboards, workflows, navigation, and Livewire components
- It provides **multi-company** scoping via `CompanyScope` + `HasCompanyScope` trait — filters by `company_id` from session
- It does **NOT** handle multi-tenancy (database-per-client) — that's the consuming app's responsibility
- The consuming app publishes views to `resources/views/vendor/qf-core/`
- Navigation is config-driven via `Config/navigation.php` files
- The library uses `CompanyProvider` contract for company resolution
- **Key distinction:** Multi-Tenancy (DB-per-client) = consuming app. Multi-Company (company_id scope) = library.

### Library Key Files

| File | Role |
|------|------|
| [`src/Scopes/CompanyScope.php`](../../Libraries/ui-library/src/Scopes/CompanyScope.php) | Global scope: `WHERE company_id = Session::get('current_company_id')` |
| [`src/Traits/HasCompanyScope.php`](../../Libraries/ui-library/src/Traits/HasCompanyScope.php) | Trait that registers CompanyScope |
| [`src/Http/Middleware/ResolveCompanyContext.php`](../../Libraries/ui-library/src/Http/Middleware/ResolveCompanyContext.php) | Sets `current_company_id` from `CompanyProvider` (only if session empty) |
| [`src/Contracts/Navigation/CompanyProvider.php`](../../Libraries/ui-library/src/Contracts/Navigation/CompanyProvider.php) | Contract for company resolution |
| [`src/Http/Controllers/OrganizationSwitchController.php`](../../Libraries/ui-library/src/Http/Controllers/OrganizationSwitchController.php) | Company switcher (POST `/switch-company/{id}`) |
| [`src/Concerns/ResolvesModels.php`](../../Libraries/ui-library/src/Concerns/ResolvesModels.php) | `resolveModel()` strips scopes; `checkCompanyAccess()` |

---

## Multi-Tenancy Architecture (Two-Level Model)

```
Level 1: Database-per-client (ResolveTenant middleware)
        client1.widelyhr.com → client_001 database
        client2.widelyhr.com → client_002 database
        widelyhr.com          → main database (signups, billing)

Level 2: Company scoping within a database (HasCompanyScope)
        client_001 database contains:
          ├─ Company: "Acme Nigeria Ltd" (id=1)
          ├─ Company: "Acme Subsidiary"   (id=2)
          └─ HasCompanyScope filters by company_id from session
```

### Architecture Decision: Subdomain-per-Client (Recommended Change)

**Current:** Subdomain → Company (acme.widelyhr.com → Company "Acme Nigeria Ltd")
**Recommended:** Subdomain → Database (client1.widelyhr.com → client_001 DB, contains all companies)

The `ResolveTenant` middleware currently sets company context from subdomain. The recommendation is to:
1. Remove `resolveCompanyContext()` and `userBelongsToCompany()` from `ResolveTenant`
2. Let the library's `ResolveCompanyContext` + company switcher handle company context
3. Subdomain only determines which database to use

This aligns with the two-level model and simplifies the code.

---

## What Was Achieved This Session

### Multi-Tenancy Infrastructure (Complete)
- `ResolveTenant` middleware (DB switch + security guard + company context)
- `HasTenantDatabase` trait (6 queue jobs wired)
- `TenantCache` / `TenantStorage` helpers (3 cache sites migrated)
- `TenantsRun` CLI command
- `SyncUserToTenantDatabase` + `UserTenantSyncObserver` (5 user sync paths covered)
- `DatabasePool` model + `ProvisionAccount` job + `CheckDatabasePool` job
- `DatabasePoolSeeder` + deployment config preservation
- Security: cross-subdomain 403 guard, super-admin bypass, guest passthrough
- 95 tests, 125 assertions — all passing

### Clock App
- Timezone fix: Android app clock events now store/display in device's local timezone
- Timeline: last 5 events + "View All Attendance" button → dedicated history screen
- Attendance History screen: filters (Today/7 days/This month/Custom) + day-grouped summary with per-day hours
- Timeline sort: newest first (matches server datatable)

### APK Downloads Index
- `public/downloads/index.php` — dynamic APK listing at `/downloads/`
- `.cpanel.yml` updated to preserve `public/downloads/` across deploys
- Docs updated (devices, clock-app, ESS guides)

### Phase 1 — MT Foundation Fixes
- ProvisionAccount: auto-discovers module migrations (73+ tables now created in tenant DBs)
- env() → config() in SyncUserToTenantDatabase + ProvisionAccount
- DB::transaction() wrapper around ProvisionAccount::handle()
- lockForUpdate() on DatabasePool::getNextAvailable()
- Central domains moved to config/tenancy.php

### Phase 2 — Subdomain-per-Client Refactor
- ResolveTenant simplified: removed resolveCompanyContext() and userBelongsToCompany()
- Database isolation IS the security boundary (auth fails naturally if user doesn't exist in tenant DB)
- qf.resolve-company-context moved from global web to route groups (after auth) in all 8 module route files

### Phase 3 — Hybrid Signup Flow
- source column on signup_requests (signup/demo/manual) + employee_count
- DemoRequestForm Livewire component + /demo route
- DemoRequestNotification → super_admin + platform_admin
- Landing page: "Book a Demo" CTA → /demo

### Phase 4 — Landing Page Polish
- Social proof: stats banner + 3 testimonials
- 16-row feature comparison table
- Mobile responsive (clamp(), stacked buttons, table overflow)
- CTA hierarchy: "Start Free Trial" primary, "Book a Demo" secondary

### Platform Staff Roles (Phases A–I)
- 16 platform permissions + 3 staff roles (platform_admin, billing_admin, support_agent)
- /system/* routes gated by `can:permission` (not RequireSuperAdmin role)
- Configurable bypass list (admin removed, moved to company_admin)
- Platform roles excluded from tenant DB sync
- Login-as impersonation (ImpersonationSession model, token flow, audit trail, banner)
- Refund workflow (threshold-based dual approval, ₦100K default)
- Auto-seed migration for no-CLI cPanel deployments

### Docs Created / Updated
- `docs/user/ess/README.md` — comprehensive ESS user guide
- `docs/user/clock-app/README.md` — timeline + history + timezone sections
- `docs/user/attendance/README.md` — clock events timezone note
- `docs/user/devices/README.md` — clock app timeline + `/downloads/` page
- `docs/user/platform-staff-roles.md` — **NEW** platform staff operations guide (role cheat sheet, impersonation, refunds)
- `docs/ai-handoff-tenant-middleware.md` — full MT infrastructure docs
- `docs/ai-handoff-platform-staff-roles.md` — **NEW** architecture analysis + decisions
- `docs/ai-handoff-platform-staff-implementation-plan.md` — **NEW** detailed 9-phase plan

### Branch Reconciliation
- Merged `main` into `feature/multitenancy` (commit `274e6e3`)
- Resolved `composer.lock` conflict (took main's newer ui-library reference)
- Added `local.properties` to `.gitignore`

---

## Architecture Decisions (From This Session)

| Decision | Verdict | Rationale |
|----------|---------|-----------|
| Stancl/Tenancy? | ❌ No | Only handles Level 1; HasCompanyScope still needed; overkill for two-level model |
| Subdomain-per-Company vs per-Client? | Per-Client | Aligns with DB-per-client; company switcher already exists; simpler DNS/SSL |
| Self-service only or hybrid signup? | Hybrid | Both "Start Free Trial" (SMB) + "Request a Demo" (mid-market); same provisioning pipeline |
| User syncing approach? | Observer + explicit calls | `UserTenantSyncObserver` catches manual creates; `LinkInvitationToEmployee` handles invites |
| Queue job tenancy? | Trait-based | `HasTenantDatabase` trait — `captureTenantContext()` in constructor, `restoreTenantContext()` in handle() |

---

## Files Inventory (All MT-Related)

### Core MT Files (on `feature/multitenancy`)

| File | Purpose |
|------|---------|
| [`app/Http/Middleware/ResolveTenant.php`](../app/Http/Middleware/ResolveTenant.php) | DB switch + company context + security guard |
| [`bootstrap/app.php`](../bootstrap/app.php) | ResolveTenant registered as FIRST web middleware |
| [`app/Traits/HasTenantDatabase.php`](../app/Traits/HasTenantDatabase.php) | Queue job tenant context capture/restore |
| [`app/Support/TenantCache.php`](../app/Support/TenantCache.php) | Cache key prefixing (`tenant_{db}_`) |
| [`app/Support/TenantStorage.php`](../app/Support/TenantStorage.php) | Filesystem routing (`tenants/{db}/`) |
| [`app/Console/Commands/TenantsRun.php`](../app/Console/Commands/TenantsRun.php) | CLI multi-tenant runner |
| [`app/Listeners/SyncUserToTenantDatabase.php`](../app/Listeners/SyncUserToTenantDatabase.php) | User sync to tenant DB (upsert) |
| [`app/Observers/UserTenantSyncObserver.php`](../app/Observers/UserTenantSyncObserver.php) | Auto-sync on create/update/delete |
| [`app/Models/DatabasePool.php`](../app/Models/DatabasePool.php) | Database pool (available/assigned) |
| [`app/Jobs/ProvisionAccount.php`](../app/Jobs/ProvisionAccount.php) | Account provisioning pipeline |
| [`app/Jobs/CheckDatabasePool.php`](../app/Jobs/CheckDatabasePool.php) | Pool monitoring alert |

### User Syncing Integration

| File | Role |
|------|------|
| [`app/Modules/Hr/Listeners/LinkInvitationToEmployee.php`](../app/Modules/Hr/Listeners/LinkInvitationToEmployee.php) | Syncs user after invitation acceptance |
| [`app/Providers/AppServiceProvider.php`](../app/Providers/AppServiceProvider.php) | Registers `User::observe(UserTenantSyncObserver::class)` |

### Queue Jobs Using `HasTenantDatabase`

| Job | Module |
|-----|--------|
| `ProcessPayrollRun` | Payroll |
| `ProcessEmployeeBatch` | Payroll |
| `FinalizePayrollRun` | Payroll |
| `GeneratePayrollRunSummaryPdf` | Payroll |
| `ProcessAttendanceJob` | Attendance |
| `ProcessMonthlyAccrual` | Leave |

### Cache Calls Migrated to `TenantCache`

| File | Change |
|------|--------|
| `AttendanceCalculator.php` | `\Cache::remember()` → `TenantCache::remember()` |
| `DeviceIngestionService.php` | 4x `Cache::has/put()` → `TenantCache::has/put()` |
| `PayrollWizardPreview.php` | `Cache::lock()` → `Cache::lock(TenantCache::prefix() . ...)` |

### Company Models

| File | Key Fields |
|------|-----------|
| [`app/Modules/Organization/Models/Company.php`](../app/Modules/Organization/Models/Company.php) | `subdomain`, `database_name` in `$fillable` |
| [`app/Modules/Hr/Models/Company.php`](../app/Modules/Hr/Models/Company.php) | Extends Organization Company |

### User-Company Assignment (Existing, Not Changed)

| File | Role |
|------|------|
| [`app/Modules/Hr/Providers/HrsCompanyProvider.php`](../app/Modules/Hr/Providers/HrsCompanyProvider.php) | Returns user's companies (from `company_user` pivot or employee record) |
| [`app/Modules/Organization/Http/Livewire/UserCompanyAssignment.php`](../app/Modules/Organization/Http/Livewire/UserCompanyAssignment.php) | Admin UI for company assignment |
| `company_user` table | Pivot: `user_id` → `company_id` |

### Tests

| File | Tests | Assertions |
|------|-------|------------|
| [`tests/Unit/TenantMiddlewareTest.php`](../tests/Unit/TenantMiddlewareTest.php) | 33 | 46 |
| [`tests/Unit/TenantInfrastructureTest.php`](../tests/Unit/TenantInfrastructureTest.php) | 62 | 79 |
| [`tests/Feature/TenantSecurityTest.php`](../tests/Feature/TenantSecurityTest.php) | HTTP-level security tests |

### Docs

| File | Content |
|------|---------|
| [`docs/ai-handoff-tenant-middleware.md`](../docs/ai-handoff-tenant-middleware.md) | Full MT infrastructure reference |
| [`docs/user/ess/README.md`](../docs/user/ess/README.md) | ESS employee guide |
| [`docs/user/clock-app/README.md`](../docs/user/clock-app/README.md) | Clock app guide |
| [`docs/user/attendance/README.md`](../docs/user/attendance/README.md) | Attendance guide |
| [`docs/user/devices/README.md`](../docs/user/devices/README.md) | Devices guide |

---

## Pre-Code Checklist

- [ ] Read this entire document
- [ ] Confirm current branch: `git branch --show-current` should show `feature/multitenancy`
- [ ] Read [`docs/ai-handoff-tenant-middleware.md`](../docs/ai-handoff-tenant-middleware.md) for full MT details
- [ ] Read [`ResolveTenant.php`](../app/Http/Middleware/ResolveTenant.php) to understand the middleware
- [ ] Read [`ProvisionAccount.php`](../app/Jobs/ProvisionAccount.php) to understand the provisioning flow
- [ ] Read [`HrsCompanyProvider.php`](../app/Modules/Hr/Providers/HrsCompanyProvider.php) to understand company resolution
- [ ] Read the UILibrary multi-tenancy docs: [`docs/consuming-app/multi-tenancy.md`](../../Libraries/ui-library/docs/consuming-app/multi-tenancy.md)

## Post-Code Checklist

- [ ] Run `php artisan optimize:clear`
- [ ] Run tests: `php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php --no-configuration --bootstrap vendor/autoload.php`
- [ ] Verify `main` branch is NOT affected
- [ ] Commit with descriptive message referencing this handoff
- [ ] Push to `feature/multitenancy` branch
- [ ] Update this handoff document with new state if significant changes made

---

## Phased Implementation Plan (What's Next)

### ⬇️ START HERE: Phase 1 — MT Foundation Fixes (~4h)

**These are the first things to do. They fix known issues before any refactoring.**

| # | Task | File(s) | Key Action |
|---|------|---------|------------|
| **1.1** | **Verify tenant migrations run module tables** | [`ProvisionAccount.php:158-179`](app/Jobs/ProvisionAccount.php) | `migrate --path=database/migrations` may miss `app/Modules/*/Database/Migrations`. Check with `php artisan migrate --pretend`. If missed, add module paths |
| **1.2** | **Replace `env()` with `config()`** | [`SyncUserToTenantDatabase.php:50-57`](app/Listeners/SyncUserToTenantDatabase.php) | `env('DB_HOST')` → `config('database.connections.mysql.host')` |
| **1.3** | **Wrap ProvisionAccount in DB transaction** | [`ProvisionAccount.php:29-153`](app/Jobs/ProvisionAccount.php) | `DB::transaction()` around steps 3-8 |
| **1.4** | **Add locking to DatabasePool** | [`DatabasePool.php:23-26`](app/Models/DatabasePool.php) | `->lockForUpdate()` or atomic `UPDATE` |
| **1.5** | **Move central domains to config** | [`ResolveTenant.php:92-107`](app/Http/Middleware/ResolveTenant.php) | Hardcoded domains → `config('tenancy.central_domains')` |

### Phase 2 — Subdomain-per-Client Refactor (~6h)

**After Phase 1 is done, refactor the architecture.**

| # | Task | Key Action |
|---|------|-----------|
| 2.1 | Plan lookup: Company table stopgap | Design what changes, where |
| 2.2 | Simplify ResolveTenant | Remove `resolveCompanyContext()` and `userBelongsToCompany()` |
| 2.3 | Verify company switcher | Login → correct company → switch → data scoped |
| 2.4 | Update ProvisionAccount | First company = client's subdomain; additional companies don't need one |
| 2.5 | Update docs | Document new architecture |
| 2.6 | Run tests | Verify nothing breaks |

### Phase 3 — Hybrid Signup Flow (~8h)

**After Phase 2, add the demo/contact path.**

| # | Task | Key Action |
|---|------|-----------|
| 3.1 | Add `source` column to signup_requests | Migration: `signup` / `demo` / `manual` |
| 3.2 | Add "Request a Demo" CTA | Secondary button on landing page |
| 3.3 | Create demo/contact form | Livewire: name, company, email, phone, employee count |
| 3.4 | Demo request notification | Notify super admin on submission |
| 3.5 | Document super admin workflow | How to handle demo requests |
| 3.6 | Wire into SignupRequest admin page | Add `source` filter + contact button |
| 3.7 | Calendly/WhatsApp links | After demo form: scheduling options |
| 3.8 | End-to-end test both paths | Path A (signup) + Path B (demo) |

### Phase 4 — Landing Page Polish (~4h)

**Can run in parallel with Phase 3.**

| # | Task |
|---|------|
| 4.1 | Add social proof (testimonials, logos, "X companies") |
| 4.2 | Polish CTA hierarchy (primary "Start Free Trial" + secondary "Request Demo") |
| 4.3 | Mobile responsive review |
| 4.4 | Add feature comparison table |

### Phase 5 — Testing & Staging (~4h)

| # | Task |
|---|------|
| 5.1 | Run full test suite |
| 5.2 | End-to-end signup flow test |
| 5.3 | End-to-end demo flow test |
| 5.4 | Cross-subdomain isolation test |
| 5.5 | TenantsRun command test |
| 5.6 | Deploy to staging + smoke test |

### Phase 6 — Production Deploy (~2h)

| # | Task |
|---|------|
| 6.1 | Create tenant databases on production |
| 6.2 | Seed database pool |
| 6.3 | Run tenants:run migrate |
| 6.4 | Deploy code |
| 6.5 | Smoke test |
| 6.6 | Monitor logs |

---

## Quick Reference

### Test Commands

```bash
# MT tests
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php --no-configuration --bootstrap vendor/autoload.php

# All unit tests
php vendor/bin/phpunit tests/Unit/ --no-configuration --bootstrap vendor/autoload.php

# Clear cache
php artisan optimize:clear

# Tenants commands
php artisan tenants:run migrate --dry-run
php artisan tenants:run --database=client_001 cache:clear

# Seed pool
php artisan db:seed --class=DatabasePoolSeeder
```

### Git Commands

```bash
# Confirm branch
git branch --show-current  # should be feature/multitenancy

# Commit + push
git add -A
git commit -m "feat: ..."
git push origin feature/multitenancy

# NEVER merge feature/multitenancy into main until ready
# NEVER force-push main
```

### Key Config Keys

```php
config('ui-library.tenancy.session_key')    // 'current_company_id'
config('ui-library.tenancy.column')          // 'company_id'
config('database.connections.mysql.database') // switched by ResolveTenant
```

### Middleware Order (bootstrap/app.php)

```
1. ResolveTenant          ← switches DB
2. qf.resolve-company-context ← sets company context (if session empty)
3. qf.track-page-view
4. EnsureModuleDashboardAccess
5. RedirectEssUsersFromAdminViews
6. SetUserTimezone
```

### Central Domains (Hardcoded — will be configurable in Phase 1.5)

- `widelyhr.com`, `www.widelyhr.com`
- `hr-consuming-app.test`
- `localhost`, `127.0.0.1`, any IP address
- Plus whatever `config('app.url')` resolves to

---

## Deployment

### cPanel Deploy (`/Users/mac/Projects/LaravelProjects/hr-consuming-app/.cpanel.yml`)

- Git pull → copy to deploy path → composer install → migrate → seed → optimize:clear
- `public/downloads/` is preserved across deploys (APKs survive)
- Storage symlink in DOCROOT

### Production Domains

- Staging: `agriwatts-demo.quickerfaster.com`
- Production: `agriwatts.quickerfaster.com`
- `APP_URL` should point to the correct domain for `isCentralDomain()` to work

---

## Known Issues (From Review)

| # | Issue | Severity | Status |
|---|-------|----------|--------|
| 1 | `ProvisionAccount::runMigrations()` may miss module tables | 🔴 High | ✅ Fixed — Phase 1.1 |
| 2 | `env()` in SyncUserToTenantDatabase | 🟠 Medium | ✅ Fixed — Phase 1.2 |
| 3 | ProvisionAccount not transactional | 🟠 Medium | ✅ Fixed — Phase 1.3 |
| 4 | DatabasePool race condition | 🟠 Medium | ✅ Fixed — Phase 1.4 |
| 5 | Hardcoded central domains | 🟡 Low | ✅ Fixed — Phase 1.5 |
| 6 | TenantCache::flush() Redis-only | 🟡 Low | Documented |
| 7 | TenantStorage defaults to `local` disk | 🟡 Low | Documented |

---

## Session Summary

**All code work is complete.** Phases 1-4 + Platform Staff Roles (A-I) are implemented and pushed to `feature/multitenancy`. All 91 tests pass (128 assertions). The architecture is production-ready.

**Next:** Phase 5 — Staging deployment & smoke testing (requires server access).

**Key docs for the team:**
- [`docs/user/platform-staff-roles.md`](docs/user/platform-staff-roles.md) — How to use platform staff roles
- [`docs/ai-handoff-platform-staff-roles.md`](docs/ai-handoff-platform-staff-roles.md) — Architecture analysis
- [`docs/ai-handoff-platform-staff-implementation-plan.md`](docs/ai-handoff-platform-staff-implementation-plan.md) — Detailed implementation plan
- [`docs/ai-handoff-tenant-middleware.md`](docs/ai-handoff-tenant-middleware.md) — MT infrastructure reference
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
git checkout feature/multitenancy
php artisan optimize:clear
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php --no-configuration --bootstrap vendor/autoload.php
