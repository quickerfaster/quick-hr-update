# AI Handoff — Session Continuation v2

> **Paste this entire document into a new AI session to continue development.**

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
| `main` | Production — NO multi-tenancy code | `71bb1f6` |
| `feature/multitenancy` | **ACTIVE** — MT + signup + all work | `8374610` |

**`main` must remain MT-free.** All development continues on `feature/multitenancy`.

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
| `src/Scopes/CompanyScope.php` | Global scope: `WHERE company_id = Session::get('current_company_id')` |
| `src/Traits/HasCompanyScope.php` | Trait that registers CompanyScope |
| `src/Http/Middleware/ResolveCompanyContext.php` | Sets `current_company_id` from `CompanyProvider` (only if session empty) |
| `src/Contracts/Navigation/CompanyProvider.php` | Contract for company resolution |
| `src/Http/Controllers/OrganizationSwitchController.php` | Company switcher (POST `/switch-company/{id}`) |
| `src/Concerns/ResolvesModels.php` | `resolveModel()` strips scopes; `checkCompanyAccess()` |
| `src/Services/AccessControl/AuthorizationService.php` | `isBypassAllowed()` — configurable bypass roles |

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

### Middleware Order (bootstrap/app.php)

```
1. ResolveTenant          ← switches DB (subdomain → database)
2. qf.track-page-view
3. ImpersonationBanner    ← injects banner data during impersonation
4. EnsureModuleDashboardAccess
5. RedirectEssUsersFromAdminViews
6. SetUserTimezone
```

**Note:** `qf.resolve-company-context` moved from global web to route groups (after `auth`) in all 8 module route files. This ensures `CompanyProvider::getCurrentCompanyId($user)` has access to the authenticated user.

---

## What Was Completed (All Phases)

### Phase 1 — MT Foundation Fixes ✅
- `ProvisionAccount::runMigrations()` — uses `app('migrator')` directly (NOT `Artisan::call`), creates migrations tracking table first, discovers all 20 registered paths
- `env()` → `config()` in SyncUserToTenantDatabase + ProvisionAccount
- `DB::transaction()` wrapper around ProvisionAccount::handle()
- `lockForUpdate()` on DatabasePool::getNextAvailable()
- Central domains moved to `config/tenancy.php`

### Phase 2 — Subdomain-per-Client Refactor ✅
- ResolveTenant simplified: removed `resolveCompanyContext()` and `userBelongsToCompany()`
- Database isolation IS the security boundary
- `qf.resolve-company-context` moved to route groups (after auth)

### Phase 3 — Hybrid Signup Flow ✅
- `source` column on signup_requests (signup/demo/manual) + `employee_count`
- DemoRequestForm Livewire component + `/demo` route
- DemoRequestNotification → super_admin + platform_admin
- Landing page: "Book a Demo" CTA → `/demo`

### Phase 4 — Landing Page Polish ✅
- Social proof: stats banner + 3 testimonials
- 16-row feature comparison table
- Mobile responsive
- CTA hierarchy

### Platform Staff Roles (Phases A–I) ✅
- 16 platform permissions + 3 staff roles (platform_admin, billing_admin, support_agent)
- `/system/*` routes gated by `can:permission` (not RequireSuperAdmin role)
- Configurable bypass list (`config('ui-library.authorization.bypass_roles')`)
- `admin` role deprecated → migrated to `company_admin`
- Platform roles excluded from tenant DB sync (`PlatformRoles::ROLES`)
- Login-as impersonation (ImpersonationSession model, token flow, audit trail, banner)
- Refund workflow (threshold-based dual approval, ₦100K default)
- Auto-seed migrations for no-CLI cPanel deployments

### Provisioning Pipeline — WORKING ✅
Verified end-to-end on local:
```
✅ Migrations completed (20 paths, ~22 seconds)
✅ User replicated to tenant database
✅ Account provisioned successfully
✅ Queue worker: 23s DONE
```

### Fixes Applied During Testing
1. Missing `companies` table migration → created `2026_06_11_000001_create_companies_table.php`
2. Missing library migrations → switched from `Artisan::call` to `app('migrator')` directly
3. `documents` table not found → made `add_visibility_to_documents_table` defensive
4. `migrations` tracking table missing → created repository before running migrator
5. `admin` role not found in tenant DB → changed `findByName` to defensive `where` query
6. Signup approve/reject URLs → `/system/` not `/admin/`
7. Plans not showing → auto-seed migration `seed_default_plans`
8. Database pool empty → auto-seed migration `seed_database_pool`

---

## Key Files Inventory

### Core MT Files (on `feature/multitenancy`)

| File | Purpose |
|------|---------|
| `app/Http/Middleware/ResolveTenant.php` | DB switch only (no company context) |
| `bootstrap/app.php` | ResolveTenant FIRST web middleware |
| `app/Traits/HasTenantDatabase.php` | Queue job tenant context capture/restore |
| `app/Support/TenantCache.php` | Cache key prefixing (`tenant_{db}_`) |
| `app/Support/TenantStorage.php` | Filesystem routing (`tenants/{db}/`) |
| `app/Console/Commands/TenantsRun.php` | CLI multi-tenant runner |
| `app/Listeners/SyncUserToTenantDatabase.php` | User sync to tenant DB (upsert) |
| `app/Observers/UserTenantSyncObserver.php` | Auto-sync on create/update/delete |
| `app/Models/DatabasePool.php` | Database pool (available/assigned) |
| `app/Jobs/ProvisionAccount.php` | Account provisioning pipeline |
| `app/Jobs/CheckDatabasePool.php` | Pool monitoring alert |
| `app/Support/PlatformRoles.php` | Platform staff role constants |
| `app/Models/ImpersonationSession.php` | Login-as audit trail |
| `app/Models/Refund.php` | Refund workflow |
| `app/Http/Controllers/ImpersonationController.php` | Login-as controller |
| `app/Http/Controllers/RefundController.php` | Refund controller |
| `app/Http/Livewire/DemoRequestForm.php` | Demo request form |
| `app/Http/Livewire/SignupWizard.php` | Signup wizard |
| `app/Models/SignupRequest.php` | Signup/demo requests (source column) |
| `config/tenancy.php` | Central domains, demo notification roles, refund threshold |

### Tests

| File | Tests | Assertions |
|------|-------|------------|
| `tests/Unit/TenantMiddlewareTest.php` | 33 | 46 |
| `tests/Unit/TenantInfrastructureTest.php` | 62 | 79 |

**All 91 tests pass (128 assertions).**

### Docs

| File | Content |
|------|---------|
| `docs/ai-handoff-session-continuation.md` | Original handoff (v1) |
| `docs/ai-handoff-tenant-middleware.md` | Full MT infrastructure reference |
| `docs/ai-handoff-platform-staff-roles.md` | Platform staff roles analysis + decisions |
| `docs/ai-handoff-platform-staff-implementation-plan.md` | 9-phase implementation plan |
| `docs/ai-handoff-demo-strategy.md` | Demo strategy + pool UI recommendations |
| `docs/user/platform-staff-roles.md` | Platform staff operations guide |
| `docs/staging-test-checklist.md` | 12-step staging test checklist |
| `docs/user/ess/README.md` | ESS employee guide |
| `docs/user/clock-app/README.md` | Clock app guide |
| `docs/user/attendance/README.md` | Attendance guide |
| `docs/user/devices/README.md` | Devices guide |

---

## Pre-Code Checklist

- [ ] Read this entire document
- [ ] Confirm current branch: `git branch --show-current` should show `feature/multitenancy`
- [ ] Read `docs/ai-handoff-demo-strategy.md` for the demo/pool recommendations
- [ ] Read `app/Jobs/ProvisionAccount.php` to understand the provisioning flow
- [ ] Read `app/Models/DatabasePool.php` for the pool model
- [ ] Read `app/Models/SignupRequest.php` for the source column + statuses
- [ ] Read the UILibrary multi-tenancy docs: `docs/consuming-app/multi-tenancy.md`

## Post-Code Checklist

- [ ] Run `php artisan optimize:clear`
- [ ] Run tests: `php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php --no-configuration --bootstrap vendor/autoload.php`
- [ ] Verify `main` branch is NOT affected
- [ ] Commit with descriptive message referencing this handoff
- [ ] Push to `feature/multitenancy` branch
- [ ] Update this handoff document with new state if significant changes made

---

## Next Tasks (In Priority Order)

### Task 1: Database Pool UI (🔴 High — operational need)

**Goal:** `/system/database-pool` page with stats + "Add N Databases" button.

**Requirements:**
- Shows: Total / Available / Assigned counts + table of all databases with assigned company
- Low-pool warning when available < 5
- "Add 5" / "Add 10" buttons
- Permission: `manage_database_pool` (super_admin only)

**IMPORTANT cPanel constraint:** cPanel does NOT give MySQL users CREATE DATABASE privilege. The "Add Databases" button CANNOT create physical databases directly. Instead:
- The button generates SQL for the admin to run in phpMyAdmin
- OR the button inserts pool rows for databases the admin has ALREADY created in cPanel
- Recommended: "Add to Pool" form where admin enters database names they've created in cPanel, and the system inserts pool rows

**Files to create:**
- `app/Http/Controllers/DatabasePoolController.php`
- `resources/views/admin/database-pool.blade.php`
- Route: GET `/system/database-pool` + POST `/system/database-pool/add` (can:manage_database_pool)

### Task 2: Demo→Signup Conversion (🟠 Medium — sales workflow)

**Goal:** "Convert to Account" button on demo requests.

**Requirements:**
- Admin clicks "Convert to Account" on a demo request
- System creates a NEW signup_request with source=signup
- Pre-fills: company_name, admin_name, admin_email from demo request
- **Admin chooses the plan** (dropdown, defaults to Professional)
- Auto-generates subdomain + password
- Dispatches ProvisionAccount (same tested pipeline)
- Marks demo request as 'converted' (new status)

**Files to modify:**
- `app/Models/SignupRequest.php` — add `convertToSignup()` method + 'converted' status
- `resources/views/admin/signup-requests.blade.php` — add Convert button
- Route: POST `/system/signup-requests/{id}/convert` (can:manage_signup_requests)

### Task 3: Shared Demo Environment (🟡 Low — current flow works until then)

**Goal:** `demo.widelyhr.com` with pre-seeded `client_demo` database.

**Requirements:**
- `client_demo` database pre-seeded with realistic data (employees, attendance, leave, payroll)
- NOT in the database_pool table (permanent fixture)
- Demo admin user: demo@widelyhr.com / demo123
- **Reset weekly** (user's answer to open question)
- ResolveTenant: demo.widelyhr.com → client_demo (config-driven)

**Files to create:**
- `app/Jobs/ResetDemoDatabase.php` (weekly scheduled job)
- `database/seeders/DemoDataSeeder.php`
- Config: `tenancy.demo_database` + `tenancy.demo_subdomain`

---

## Open Questions — ANSWERED

| Question | Answer |
|----------|--------|
| Reset demo database nightly or weekly? | **Weekly** |
| Should "Convert to Account" let admin choose the plan? | **Yes, admin chooses** (defaults to Professional) |
| Does cPanel MySQL user have CREATE DATABASE privilege? | **NO** — pool UI must generate SQL for phpMyAdmin or accept pre-created DB names |

---

## Quick Reference

### Test Commands

```bash
# MT tests
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php --no-configuration --bootstrap vendor/autoload.php

# Clear cache
php artisan optimize:clear

# Queue restart (after code changes)
php artisan queue:restart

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
config('ui-library.authorization.bypass_roles') // ['super_admin', 'company_admin']
config('tenancy.central_domains')            // central domain list
config('tenancy.demo_notification_roles')    // ['super_admin', 'platform_admin']
config('tenancy.refund_approval_threshold')  // 100000 (₦100K)
config('database.connections.mysql.database') // switched by ResolveTenant
```

### Local MySQL

```bash
# DB credentials (from .env)
DB_HOST=127.0.0.1
DB_DATABASE=honestee
DB_USERNAME=root
DB_PASSWORD=Honestee

# Create tenant databases
mysql -u root -pHonestee -e "CREATE DATABASE IF NOT EXISTS client_001; ..."
```

### Queue Worker

```bash
# Start worker (must restart after code changes)
php artisan queue:work

# Restart signal
php artisan queue:restart
```

---

## Session Summary

**All code work through Phases 1-4 + Platform Staff Roles (A-I) is complete and pushed.** The provisioning pipeline is verified working end-to-end. All 91 tests pass.

**Next:** Implement the 3 tasks above in priority order:
1. Database Pool UI (with cPanel SQL-generation workaround)
2. Demo→Signup conversion button
3. Shared demo environment (weekly reset)

**First command after reading:**
```bash
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
git checkout feature/multitenancy
git pull origin feature/multitenancy
php artisan optimize:clear
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php --no-configuration --bootstrap vendor/autoload.php
```
