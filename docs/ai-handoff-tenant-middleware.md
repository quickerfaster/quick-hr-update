# AI Handoff — Multi-Tenant Infrastructure (Complete)

> **Status:** ✅ Implemented & Tested (91 tests, 128 assertions). Phase 2 refactor applied.
> **Date:** 2026-12-11 (updated 2026-12-19)
> **Paste this entire document into a new AI session to continue development.**

---

## Architecture Overview

WidelyHR uses a **two-level multi-tenancy model** — no Stancl/Tenancy package, fully custom:

```
Level 1: Database-per-client (ResolveTenant middleware)
────────────────────────────────────────────────────────
acme.widelyhr.com    → client_001 database
demo.widelyhr.com    → client_002 database
widelyhr.com         → main database (honestee)

Level 2: Company scoping within a database (HasCompanyScope trait)
──────────────────────────────────────────────────────────────────
client_001 database contains:
  ├─ Company: "Acme Nigeria Ltd" (company_id=1)
  ├─ Company: "Acme Subsidiary"   (company_id=2)
  └─ HasCompanyScope filters by company_id from session
```

### Why Not Stancl/Tenancy?

Stancl only handles Level 1 (database-per-tenant). It has no concept of company-within-database scoping. Adopting it would mean two tenancy systems fighting each other — Stancl for the database switch, HasCompanyScope for the company filter. The custom approach is simpler, fully transparent, and purpose-built for this unique two-level model.

---

## File Inventory

### Core Middleware & Security

| File | Purpose | Key Methods |
|------|---------|-------------|
| [`app/Http/Middleware/ResolveTenant.php`](../app/Http/Middleware/ResolveTenant.php) | Switches DB + sets company context from subdomain | `handle()`, `isCentralDomain()`, `extractSubdomain()`, `switchDatabase()`, `resolveCompanyContext()`, `userBelongsToCompany()` |
| [`bootstrap/app.php`](../bootstrap/app.php) | Registers ResolveTenant as FIRST web middleware | Line 16: `\App\Http\Middleware\ResolveTenant::class` |

### Account Provisioning

| File | Purpose |
|------|---------|
| [`app/Models/DatabasePool.php`](../app/Models/DatabasePool.php) | Tracks pre-created databases (`available`/`assigned`) |
| [`app/Jobs/ProvisionAccount.php`](../app/Jobs/ProvisionAccount.php) | Assigns DB, runs migrations, creates company/user, replicates user to tenant DB |
| [`app/Jobs/CheckDatabasePool.php`](../app/Jobs/CheckDatabasePool.php) | Alerts when pool is low (< 5 available) |
| [`database/migrations/2026_12_11_000002_create_database_pool_table.php`](../database/migrations/2026_12_11_000002_create_database_pool_table.php) | Pool table migration |

### Gap Solutions (Infrastructure)

| File | Gap Solved | Usage Pattern |
|------|-----------|---------------|
| [`app/Traits/HasTenantDatabase.php`](../app/Traits/HasTenantDatabase.php) | Queue job tenancy | `$this->captureTenantContext()` in `__construct()`, `$this->restoreTenantContext()` in `handle()` |
| [`app/Support/TenantCache.php`](../app/Support/TenantCache.php) | Cache isolation | `TenantCache::put('key', $data, 3600)` — auto-prefixes with `tenant_{db}_` |
| [`app/Support/TenantStorage.php`](../app/Support/TenantStorage.php) | Filesystem isolation | `TenantStorage::put('docs/file.pdf', $contents)` — routes to `tenants/{db}/` |
| [`app/Console/Commands/TenantsRun.php`](../app/Console/Commands/TenantsRun.php) | CLI multi-tenant | `php artisan tenants:run migrate --force` |
| [`app/Listeners/SyncUserToTenantDatabase.php`](../app/Listeners/SyncUserToTenantDatabase.php) | User syncing engine | `SyncUserToTenantDatabase::sync($user, $companyId)` |

### User Syncing Integration (Wired Up)

| File | Role |
|------|------|
| [`app/Modules/Hr/Listeners/LinkInvitationToEmployee.php`](../app/Modules/Hr/Listeners/LinkInvitationToEmployee.php) | Calls `SyncUserToTenantDatabase::sync()` after invitation acceptance |
| [`app/Observers/UserTenantSyncObserver.php`](../app/Observers/UserTenantSyncObserver.php) | Safety net — syncs on User `created`/`updated`/`deleted` events |
| [`app/Providers/AppServiceProvider.php`](../app/Providers/AppServiceProvider.php) | Registers `User::observe(UserTenantSyncObserver::class)` |

### Company Models

| File | Key Fields |
|------|-----------|
| [`app/Modules/Organization/Models/Company.php`](../app/Modules/Organization/Models/Company.php) | `subdomain`, `database_name` in `$fillable` (line 18, 45) |
| [`app/Modules/Hr/Models/Company.php`](../app/Modules/Hr/Models/Company.php) | Extends Organization Company, adds HR-specific relations |

### Library Files (UILibrary package at `/Users/mac/Projects/Libraries/ui-library`)

| File | Role in Tenancy |
|------|----------------|
| [`src/Scopes/CompanyScope.php`](../../Libraries/ui-library/src/Scopes/CompanyScope.php) | Global scope: `WHERE company_id = Session::get('current_company_id')` |
| [`src/Traits/HasCompanyScope.php`](../../Libraries/ui-library/src/Traits/HasCompanyScope.php) | Trait that registers CompanyScope on a model |
| [`src/Http/Middleware/ResolveCompanyContext.php`](../../Libraries/ui-library/src/Http/Middleware/ResolveCompanyContext.php) | Sets `current_company_id` from user profile (only if session empty) |
| [`src/Concerns/ResolvesModels.php`](../../Libraries/ui-library/src/Concerns/ResolvesModels.php) | `resolveModel()` strips all scopes; `checkCompanyAccess()` for auth |

### Queue Jobs with Tenant Context (Wired Up)

| Job | Module | Status |
|-----|--------|--------|
| [`ProcessPayrollRun`](../app/Modules/Payroll/Jobs/Payrolls/ProcessPayrollRun.php) | Payroll | ✅ HasTenantDatabase |
| [`ProcessEmployeeBatch`](../app/Modules/Payroll/Jobs/Payrolls/ProcessEmployeeBatch.php) | Payroll | ✅ HasTenantDatabase |
| [`FinalizePayrollRun`](../app/Modules/Payroll/Jobs/Payrolls/FinalizePayrollRun.php) | Payroll | ✅ HasTenantDatabase |
| [`ProcessAttendanceJob`](../app/Modules/Attendance/Jobs/ProcessAttendanceJob.php) | Attendance | ✅ HasTenantDatabase |
| [`ProcessMonthlyAccrual`](../app/Modules/Leave/Jobs/ProcessMonthlyAccrual.php) | Leave | ✅ HasTenantDatabase |
| [`GeneratePayrollRunSummaryPdf`](../app/Modules/Payroll/Jobs/Payrolls/GeneratePayrollRunSummaryPdf.php) | Payroll | ✅ HasTenantDatabase |

**Jobs intentionally excluded:** `ProvisionAccount` (own DB switching), `CheckDatabasePool` (main DB only), `PayrollRunSummaryExport` (export class, not job).

### Cache Calls Migrated to TenantCache

| File | Original | Migrated To |
|------|----------|-------------|
| [`AttendanceCalculator.php`](../app/Modules/Attendance/Services/AttendanceCalculator.php) | `\Cache::remember(...)` | `TenantCache::remember(...)` |
| [`DeviceIngestionService.php`](../app/Modules/Attendance/Services/DeviceIngestionService.php) | `Cache::has(...)`, `Cache::put(...)` | `TenantCache::has(...)`, `TenantCache::put(...)` |
| [`PayrollWizardPreview.php`](../app/Modules/Payroll/Http/Livewire/Payroll/PayrollWizardPreview.php) | `Cache::lock(...)` | `Cache::lock(TenantCache::prefix() . ...)` |

### Tests

| File | Tests | Assertions |
|------|-------|------------|
| [`tests/Unit/TenantMiddlewareTest.php`](../tests/Unit/TenantMiddlewareTest.php) | 33 | 46 |
| [`tests/Unit/TenantInfrastructureTest.php`](../tests/Unit/TenantInfrastructureTest.php) | 62 | 79 |

---

## Request Flow (Complete Pipeline)

```
Request: acme.widelyhr.com
  │
  ├─ 1. StartSession (Laravel)
  │     └─ Session available, user lazily resolvable
  │
  ├─ 2. ResolveTenant (FIRST web middleware)
  │     ├─ isCentralDomain("acme.widelyhr.com") → false
  │     ├─ extractSubdomain() → "acme"
  │     ├─ findCompanyBySubdomain("acme") → Company(id=1, database_name="client_001")
  │     ├─ userBelongsToCompany() → checks $request->user()->company_id === 1
  │     │   ├─ No user (guest) → allow (login page)
  │     │   ├─ Super admin → allow
  │     │   └─ Wrong company → abort(403)
  │     ├─ switchDatabase("client_001")
  │     │   └─ Config::set('database.connections.mysql.database', 'client_001')
  │     │   └─ DB::purge('mysql') + DB::reconnect('mysql')
  │     └─ resolveCompanyContext($company)
  │         └─ session(['current_company_id' => 1])
  │
  ├─ 3. qf.resolve-company-context (SECOND web middleware)
  │     └─ Sees session already has current_company_id → SKIPS
  │
  ├─ 4. Auth middleware (route-level)
  │     └─ SessionGuard::retrieveById() → queries client_001.users → finds user ✓
  │
  └─ 5. HasCompanyScope (on all tenant models)
        └─ WHERE company_id = 1 ← correct for this subdomain
```

---

## Security Model

### Guards Against Data Leaks

| # | Guard | Where | What It Prevents |
|---|-------|-------|-----------------|
| 1 | `userBelongsToCompany()` | [`ResolveTenant.php:62`](../app/Http/Middleware/ResolveTenant.php) | User from company A accessing company B's subdomain → 403 |
| 2 | `isCentralDomain()` | [`ResolveTenant.php:39`](../app/Http/Middleware/ResolveTenant.php) | Central domain never switches database |
| 3 | `resolveCompanyContext()` | [`ResolveTenant.php:67`](../app/Http/Middleware/ResolveTenant.php) | Sets session BEFORE library middleware → subdomain is authoritative |
| 4 | User replication | [`ProvisionAccount.php:78`](../app/Jobs/ProvisionAccount.php) | User exists in tenant DB → auth works after switch |
| 5 | `CompanyScope` | Library | All HasCompanyScope models auto-filter by `company_id` |
| 6 | Session encryption | Laravel | Cannot inject `current_company_id` into session |

### What's NOT a Leak (Verified)

| Concern | Verdict | Why |
|---------|---------|-----|
| Subdomain not found → no scope | ✅ Safe | DB also not switched; main DB has only shared tables |
| `withoutCompanyScope()` bypass | ✅ By design | Used with `checkCompanyAccess()` authorization gates |
| `ResolveModels` strips scopes | ✅ By design | Relies on explicit `checkCompanyAccess()` calls |
| `CompanyScope` treats 0 as "no filter" | ✅ By design | "All Companies" mode for super admins |

---

## Queue Job Tenancy Pattern

Queue jobs run in CLI context — no HTTP request, no `ResolveTenant` middleware. Use the `HasTenantDatabase` trait:

```php
use App\Traits\HasTenantDatabase;

class ProcessPayrollRun implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use HasTenantDatabase;

    public function __construct(int $payrollRunId)
    {
        $this->payrollRunId = $payrollRunId;
        $this->captureTenantContext(); // ← ADD THIS
    }

    public function handle(): void
    {
        $this->restoreTenantContext(); // ← ADD THIS FIRST
        // ... queries now hit the correct tenant database
    }
}
```

**Important:** The trait captures `database_name` and `company_id` from the HTTP request context when the job is dispatched. These are serialized into the job payload and restored in `handle()`.

---

## Cache Isolation Pattern

Replace `Cache::` facade calls with `TenantCache::` for any tenant-specific data:

```php
// BEFORE (potential cross-tenant leak):
Cache::put("policy_for_{$employeeId}", $data, 3600);

// AFTER (isolated per tenant):
TenantCache::put("policy_for_{$employeeId}", $data, 3600);
// Actual key: tenant_client_001_policy_for_5
```

**When to use TenantCache vs Cache:**
- `TenantCache::` — data specific to a tenant (employee data, attendance, payroll)
- `Cache::` — data shared across all tenants (system config, plans, global settings)

---

## Filesystem Isolation Pattern

```php
// Store a tenant-specific file:
TenantStorage::put('documents/contract.pdf', $contents);
// → storage/app/tenants/client_001/documents/contract.pdf

// Retrieve:
$contents = TenantStorage::get('documents/contract.pdf');

// Public URL:
$url = TenantStorage::url('logos/company.png');
```

---

## CLI Multi-Tenant Commands

```bash
# Run migrations on all assigned tenant databases:
php artisan tenants:run migrate --force

# Run on a specific database:
php artisan tenants:run --database=client_001 cache:clear

# Preview without executing:
php artisan tenants:run --dry-run migrate

# Include available (unassigned) databases:
php artisan tenants:run --available migrate --force
```

---

## User Syncing

### Coverage (All Paths Wired Up)

| User Creation Path | Sync Mechanism | Status |
|-------------------|----------------|--------|
| Signup/registration | `ProvisionAccount` job | ✅ Built-in |
| Invitation acceptance | `LinkInvitationToEmployee` listener | ✅ Wired |
| Manual creation (admin panel) | `UserTenantSyncObserver::created` | ✅ Wired |
| Company reassignment | `UserTenantSyncObserver::updated` | ✅ Wired |
| User deletion | `UserTenantSyncObserver::deleted` | ✅ Wired |

### Manual Sync

```php
// In a listener, observer, or service:
\App\Listeners\SyncUserToTenantDatabase::sync($user, $companyId);

// When removing a user from a company:
\App\Listeners\SyncUserToTenantDatabase::remove($user, $companyId);
```

### UserTenantSyncObserver

Registered in `AppServiceProvider::boot()` via `User::observe(UserTenantSyncObserver::class)`. Handles:
- **`created`** — syncs new users to their company's tenant DB (skips if no `company_id`)
- **`updated`** — when `company_id` changes, removes from old tenant DB, syncs to new one
- **`deleted`** — removes user from tenant DB

---

## Database Pool Management

### Adding Databases to the Pool

```sql
INSERT INTO database_pool (database_name, status) VALUES
('client_003', 'available'),
('client_004', 'available'),
('client_005', 'available');
```

### Monitoring

The `CheckDatabasePool` job runs on schedule and emails when available count drops below 5.

### Provisioning Flow

```
Admin approves signup request
  → ProvisionAccount job dispatched
    → DatabasePool::getNextAvailable() → picks 'client_003'
    → runMigrations('client_003') → creates all tables
    → INSERT INTO companies (database_name='client_003', subdomain='acme') → main DB
    → INSERT INTO companies (same company) → tenant DB ← CRITICAL for FK integrity
    → INSERT INTO users (company_id=X) → main DB
    → INSERT INTO client_003.users (same user) → tenant DB ← CRITICAL for auth
    → UPDATE database_pool SET status='assigned', company_id=X
    → Send welcome email
```

---

## Queue Architecture (Multi-Tenant)

### The Problem

`ResolveTenant` switches the default database connection to the tenant DB on subdomain requests. When a job is dispatched (e.g. `Mail::to(...)->queue(...)`), Laravel queues it on the **current** database connection — which is the tenant DB. But `php artisan queue:work` (and `worker.sh` on cPanel) runs on the **central** domain and watches the central `jobs` table. Tenant-queued jobs are never processed.

### The Solution: `DB_QUEUE_CONNECTION=central`

[`config/queue.php`](../config/queue.php:40) supports a `DB_QUEUE_CONNECTION` env var that overrides which database connection the queue uses. Setting it to `central` routes **all** queued jobs to the main database, regardless of which tenant subdomain dispatched them.

```env
# .env
QUEUE_CONNECTION=database
DB_QUEUE_CONNECTION=central
```

A single `php artisan queue:work` process (or `worker.sh` on cPanel) watches the central `jobs` table and processes everything — mail, notifications, provisioning, etc.

### When a Job Needs Tenant Data

Jobs that need tenant data (e.g. payroll processing, attendance calculation) must **switch the database themselves** in their `handle()` method. [`ProvisionAccount`](../app/Jobs/ProvisionAccount.php:284) demonstrates the pattern:

```php
// In the job's handle() method:
config(['database.connections.client' => [
    'driver'   => 'mysql',
    'host'     => config('database.connections.mysql.host'),
    'port'     => config('database.connections.mysql.port'),
    'database' => $databaseName,       // e.g. 'client_001'
    'username' => config('database.connections.mysql.username'),
    'password' => config('database.connections.mysql.password'),
]]);

DB::purge('client');
// Now use DB::connection('client') for tenant-specific queries
```

The `HasTenantDatabase` trait ([`app/Traits/HasTenantDatabase.php`](../app/Traits/HasTenantDatabase.php)) provides a reusable pattern: capture the tenant context in `__construct()` and restore it in `handle()`.

### cPanel / Production

[`worker.sh`](../worker.sh) runs a single `php artisan queue:work` process with a lock file to prevent overlapping runs. With `DB_QUEUE_CONNECTION=central`, this single worker processes all jobs for all tenants — exactly the architecture `worker.sh` was designed for before multi-tenancy.

### Adding a New Job — Checklist

1. **Mail / notification jobs** (no tenant data needed): just dispatch normally — they go to the central queue automatically.
2. **Tenant-data jobs** (need tenant DB access):
   - Store the tenant identifier (`database_name` or `company_id`) in the job's constructor.
   - Use `HasTenantDatabase` trait, OR manually switch the DB in `handle()` (see `ProvisionAccount`).
   - Dispatch from the tenant subdomain (the constructor captures the context).
3. **Always test** with the queue worker running: `php artisan queue:work`.

### Why Not Per-Tenant Workers?

Running a queue worker per tenant database is not practical:
- cPanel shared hosting has limited resources.
- Each worker consumes memory (~20-50 MB).
- For dozens of tenants, that's unsustainable.

The central-queue approach is the standard recommendation for database-per-tenant architectures on shared hosting. Both Stancl/Tenancy and Spatie Multitenancy document this as a valid pattern for mail/notification jobs.

---

## Known Gaps & Future Work

| # | Gap | Priority | Approach |
|---|-----|----------|----------|
| 1 | ~~Invitation flow~~ | ~~HIGH~~ | ✅ DONE |
| 2 | ~~Queue job tenancy~~ | ~~MEDIUM~~ | ✅ DONE |
| 3 | ~~Cache isolation~~ | ~~LOW~~ | ✅ DONE — 3 call sites migrated to TenantCache |
| 4 | ~~Password reset tokens~~ | ~~MEDIUM~~ | ✅ VERIFIED — `password_reset_tokens` table exists in tenant DB migrations |
| 5 | ~~Email verification~~ | ~~MEDIUM~~ | ✅ VERIFIED — `email_verified_at` column in standard users migration |
| 6 | ~~Remember tokens~~ | ~~LOW~~ | ✅ VERIFIED — `remember_token` column in standard users migration |

**All gaps resolved.** The tenant infrastructure is complete and ready for staging deployment.

---

## Quick Reference

### Key Config Keys

```php
config('ui-library.tenancy.session_key')    // 'current_company_id'
config('ui-library.tenancy.column')          // 'company_id'
config('database.connections.mysql.database') // switched by ResolveTenant
```

### Central Domains (never switch database)

- `widelyhr.com`
- `www.widelyhr.com`
- `hr-consuming-app.test`
- `localhost`, `127.0.0.1`, any IP address

### Middleware Order (in `bootstrap/app.php`)

```
1. ResolveTenant          ← switches DB + sets company context
2. qf.resolve-company-context ← skips if session already set
3. qf.track-page-view
4. EnsureModuleDashboardAccess
5. RedirectEssUsersFromAdminViews
6. SetUserTimezone
```

### Test Commands

```bash
# All tenant tests:
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php

# Individual:
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php
php vendor/bin/phpunit tests/Unit/TenantInfrastructureTest.php

# Clear cache after changes:
php artisan optimize:clear
```

---

## Deployment Checklist

- [ ] Run `php artisan optimize:clear`
- [ ] Verify central domain (`widelyhr.com`) still works
- [ ] Verify a tenant subdomain with `database_name` set switches correctly
- [ ] Verify a tenant subdomain without `database_name` falls back to main DB
- [ ] Verify cross-subdomain access returns 403
- [ ] Verify unauthenticated users can access login page on tenant subdomain
- [ ] Run `php artisan tenants:run migrate --force` after adding new migrations
- [ ] Commit and push both repos (consuming app + UILibrary if changed)
