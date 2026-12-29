# cPanel Deployment Readiness — DB Naming & Tenant Hosts

> **Type:** Deployment reference
> **Date:** 2026-12-29
> **Branch:** `feature/multitenancy` (consuming app)
> **Commit:** `b560e47`
> **Scope:** Two cPanel shared-hosting issues addressed in code (`.cpanel.yml` changes intentionally deferred):
> 1. cPanel account-prefixed database names (`widelyh_db-001`) — naming/validation/UX support.
> 2. Subdomains serving the central marketing homepage — tenant host redirects.

---

## 1. Database names on cPanel

**Design decision:** the app stores and uses the **full physical database name**
everywhere — no runtime prefixing is applied. cPanel's forced account prefix is
part of the physical name.

| Where the name lives | Value on cPanel |
|----------------------|-----------------|
| `DB_DATABASE` / `database.connections.mysql.database` | `widelyh_honestee` (central DB) |
| `database_pool.database_name` | `widelyh_client_001`, `widelyh_db-002`, … (exact cPanel name) |
| `companies.database_name` | same physical name copied from the pool at provisioning |
| `TENANCY_DEMO_DATABASE` / `tenancy.demo_database` | `widelyh_client_demo` |
| `TENANCY_DATABASE_PREFIX` / `tenancy.database_prefix` | `widelyh_` — **suggestions only** |

### Why no connection-level changes were needed

Every place a tenant DB is used passes the stored/config name verbatim:
`ResolveTenant::switchDatabase()`, `ProvisionAccount::runMigrations()` +
`DB::connection('client')`, `SyncUserToTenantDatabase`, `tenants:run`,
`ResetDemoDatabase` / `DemoDataSeeder`, and `HasTenantDatabase` (queue capture/
restore). None of them parse `client_` or build names, so prefixed physical
names work as-is.

### What was changed

- [`config/tenancy.php`](../config/tenancy.php): new `database_prefix` setting
  (env `TENANCY_DATABASE_PREFIX=widelyh_`). A trailing `_` is added when the
  prefix doesn't already end in `_` or `-`.
- [`DatabasePool`](../app/Models/DatabasePool.php): `databasePrefix()` helper +
  `suggestNextNames()` now prefixes candidates
  (`widelyh_client_001`) and compares the full physical names against the pool.
- [`DatabasePoolController`](../app/Http/Controllers/DatabasePoolController.php):
  pool validation now accepts hyphens and enforces MySQL's 64-char limit —
  regex `/^[a-zA-Z0-9_-]+$/` (previously `/^[a-zA-Z0-9_]+$/` rejected
  `widelyh_db-001` as invalid).
- [`database-pool.blade.php`](../resources/views/admin/database-pool.blade.php):
  dynamic placeholder uses the first suggested names; cPanel note mentions the
  prefix and hyphens.
- [`ResetDemoDatabase`](../app/Jobs/ResetDemoDatabase.php):
  `ensureDatabaseExists()` now logs and continues if the cPanel user lacks
  `CREATE DATABASE` privilege (the DB is pre-created in cPanel).
- [`DatabasePoolSeeder`](../database/seeders/DatabasePoolSeeder.php): seeds
  prefix-aware names (`widelyh_client_001…`) when a prefix is configured.

### Environment values for cPanel

```dotenv
DB_DATABASE=widelyh_honestee
DB_USERNAME=widelyh_dbuser
DB_PASSWORD=...

TENANCY_APP_DOMAIN=widelyhr.com
TENANCY_CENTRAL_DOMAINS="widelyhr.com,www.widelyhr.com"
TENANCY_DEMO_SUBDOMAIN=demo
TENANCY_DEMO_DATABASE=widelyh_client_demo
TENANCY_DATABASE_PREFIX=widelyh_
```

### Operational notes

- Create the central, demo and pool databases in cPanel first, then register the
  exact physical names via `/system/database-pool` (Add to Pool accepts hyphens
  now).
- Prefer underscores (`widelyh_client_001`) over hyphens when cPanel lets you
  choose the suffix — hyphens work via PDO DSN and backticked SQL, but
  underscores avoid any raw-SQL/CLI quoting edge cases.
- `config/database.php` `'prefix' => ''` (table prefix) stays empty — this is a
  database-name prefix, not a table prefix.
- Prefix + suffix (`widelyh_` + `client_001` = 18 chars) is well under MySQL's
  64-char limit.
- `TenantCache` / `TenantStorage` use the DB name as their tenant identifier —
  prefixed names just make keys/paths longer, no functional impact.

---

## 2. Subdomains serving the marketing homepage

Every tenant subdomain points at the same Laravel `public/` directory (cPanel /
wildcard DNS), so the `/` route rendered the central landing page on every host.

### Behaviour (implemented)

| Host | `GET /` | `GET /signup`, `/demo` |
|------|---------|------------------------|
| Central (`widelyhr.com`, `www.`, localhost/IP) | Landing page (unchanged) | Allowed (unchanged) |
| Known tenant subdomain, guest | `302 → /login` | `302 → https://<central-domain>/signup` (or `/demo`) |
| Known tenant subdomain, authenticated | `302 → role home` (via `UserHome`) | `302 → role home` |
| Shared demo subdomain (`demo.`) | `302 → /login` | `302 → central-domain equivalent` (or role home) |
| Unknown subdomain under `TENANCY_APP_DOMAIN` | `404` | `404` |
| Unknown host not under app domain (e.g. local `hr-consuming-app.test`) | Falls through to main DB (keeps local central dev working) | Falls through |

Role home mapping (`UserHome::path()`) mirrors `FortifyServiceProvider`:
`company_admin`/`super_admin` → `/admin/dashboard`; `employee` →
`/hr/my-portal`; `hr_manager` → `/hr/dashboard`; `payroll_officer` (module
enabled) → `/payroll/dashboard`; default → `/hr/my-portal`.

### What was changed

- [`App\Support\TenantHost`](../app/Support/TenantHost.php) — shared host
  classifier: `isCentral()`, `subdomain()`, `isDemo()`, `isUnderAppDomain()`,
  `centralUrl()`. Treats localhost/IPs, `TENANCY_APP_DOMAIN` and its `www`
  variant, `TENANCY_CENTRAL_DOMAINS` and `APP_URL` host as central.
- [`App\Support\UserHome`](../app/Support/UserHome.php) — role → landing path.
- [`RedirectTenantHome`](../app/Http/Middleware/RedirectTenantHome.php) —
  registered in the `web` group after `EnsureCompanyOnboarded`
  ([`bootstrap/app.php`](../bootstrap/app.php)). Full-page GET only (skips
  Livewire/AJAX), acts only when `ResolveTenant` tagged the request
  `tenancy.host_type` as `tenant` or `demo`.
- [`ResolveTenant`](../app/Http/Middleware/ResolveTenant.php) — tags demo/tenant
  hosts via `tenancy.host_type`; `abort(404)` for unknown subdomains under the
  app domain; delegates `isCentralDomain()` / `extractSubdomain()` to
  `TenantHost`.
- Gate, Fortify landing and the checklist widget now use `TenantHost::isDemo()`
  instead of duplicating `explode('.', host)[0]` checks.

### cPanel notes

- A wildcard DNS record `*.widelyhr.com` → server IP (or individual cPanel
  subdomains) plus TLS coverage for subdomains (Let's Encrypt AutoSSL or a
  wildcard certificate) is required for HTTPS on tenant hosts.
- `www.widelyhr.com` is treated as central automatically; still list it in
  `TENANCY_CENTRAL_DOMAINS`.

---

## 3. Verification

- Unit suites: **OK (130 tests, 234 assertions)** (tenant/demo) +
  **OK (46 tests, 215 assertions)** (onboarding, policy form, cPanel naming,
  tenant-host redirect).
- Runtime probe (rolled-back / CLI) confirmed:
  - `widelyhr.test` and `www.widelyhr.test` central; known tenant/demo detected;
    `foo.widelyhr.test` under app domain.
  - `DatabasePool::suggestNextNames()` → `widelyh_client_001…` with prefix
    `widelyh_`; `client_011` without prefix.
  - `RedirectTenantHome`: tenant `/` → login (guest) / `/admin/dashboard`
    (company_admin) / `/hr/my-portal` (employee); `/signup` & `/demo` →
    central-domain URLs; module routes pass through.
  - `ResolveTenant`: `test-company-1.widelyhr.test` → `host_type=tenant`,
    `client_001`; demo host → `demo`, `client_demo`; unknown
    `foo.widelyhr.test` → 404; `localhost` & `hr-consuming-app.test` → central,
    `honestee`.

---

## 4. Intentionally deferred (deployment config & hardening)

These were **not** changed in this task (`.cpanel.yml` left for now):

1. **Deploy branch** — `.cpanel.yml` pulls `origin main` while work is on
   `feature/multitenancy`.
2. **Post-deploy tasks** — add `php scripts/clear-tenant-model-config-cache.php`
   after `migrate --force` (tenant DB cache holds Data configs) and
   `php artisan queue:restart`.
3. **Public debug routes** — `/clear-cache` and `/debug/attendance-pipeline` in
   `routes/web.php` should be removed/gated before production.
4. **`db:seed --force` on each deploy** — review `DatabaseSeeder` (default
   accounts in `UserSeeder`, auto-discovered module seeders incl. test/demo data
   seeders) so production doesn't get test data or known credentials.
5. **Passkeys** — `config/fortify.php` passkeys use `APP_URL` host as
   `relying_party_id`; they won't work on tenant subdomains unless disabled or
   configured per host.
6. **`worker.sh`** — `PROJECT_DIR` currently points at the staging path
   (`/home/quickerf/agriwatts-demo`); set the production path and restart the
   worker on deploy.
7. **Wildcard DNS + SSL** for tenant subdomains (see §2).
