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

## 4. Remaining hardening (updated after Session 6)

The Session 6 direct-clone deploy pipeline (§5–§8) resolved the deploy-config
items that were originally deferred here:

| Item | Status |
|------|--------|
| Deploy branch (`main` vs `feature/multitenancy`) | ✅ `.cpanel.yml` is env-aware by folder path; staging clones `feature/multitenancy`, production clones `main` after staging sign-off |
| Post-deploy tasks (tenant cache clear, `queue:restart`) | ✅ Added to `.cpanel.yml` |
| Full `db:seed --force` on every deploy | ✅ Replaced with `ProductionSeeder` (roles, permissions, env-driven super_admin; no default accounts/demo/test seeders) |
| `worker.sh` hard-coded path | ✅ Script-relative `PROJECT_DIR` |
| Public debug routes `/clear-cache`, `/debug/attendance-pipeline` | ❌ Still open — remove/gate before production |
| Passkeys on tenant subdomains (`relying_party_id` = APP_URL host) | ❌ Still open — disable or configure per host |
| Wildcard DNS + SSL for `*.widelyhr.com` | ❌ Still open (infrastructure) |
| PHP limits (`memory_limit=128M`, `upload_max_filesize=2M`) | ❌ Raise in cPanel → MultiPHP INI Editor for the new domains |
| Temporary `inspect.php` uploaded to docroot | ❌ Delete from the server |

---

## 5. Actual cPanel layout (inspected 2026-12-30)

| Item | Value |
|------|-------|
| OS user / PHP | `quickerf` · PHP 8.4.29 (LiteSpeed) · required extensions loaded · `disable_functions` none |
| PHP limits | `memory_limit=128M`, `upload_max_filesize=2M` — raise via MultiPHP INI Editor |
| Production app folder | `/home/quickerf/widelyhr` — plain sync target; repo clone lives in `/home/quickerf/repos/widelyhr` (branch `main`) |
| Staging app folder | `/home/quickerf/widelyhr_staging` — plain sync target; repo clone lives in `/home/quickerf/repos/widelyhr_staging` (branch `feature/multitenancy` until merged) |
| Demo app folder | `/home/quickerf/widelyhr_demo` — **unused**; `demo.widelyhr.com` boots the production app |
| Central DB | `quickerf_widelyhr` |
| Demo DB | `quickerf_widelyhr_demo` |
| Staging DB | `quickerf_widelyhr_staging` |
| DB user | `quickerf_central_user` (access to all three DBs verified) |
| Production docroots | `/home/quickerf/public_html/widelyhr.com`, `.../_wildcard_.widelyhr.com`, `.../demo.widelyhr.com` |
| Staging docroot | `/home/quickerf/public_html/staging.widelyhr.com` (+ `.../_wildcard_.staging.widelyhr.com` if created) |
| Docroot state (before first deploy) | Only cPanel `.htaccess` (PHP handler/ini — no rewrite rules), `.user.ini`, `php.ini`; **no `index.php`**, no `storage`/`downloads`/`vendor` links |
| Repo layout | **Separate repo clone + clean sync**: cPanel Git Version Control clones pull into `/home/quickerf/repos/...`; `.cpanel.yml` syncs into the app folder and preserves `.env`, `storage/`, `vendor/`, `bootstrap/cache/`, `public/downloads/`, `public/build/` |

---

## 6. Separate-repo deploy pipeline (`.cpanel.yml`)

`.cpanel.yml` runs in the repository clone (`/home/quickerf/repos/widelyhr_staging` or `/home/quickerf/repos/widelyhr`), detects the environment from the repo path (contains `widelyhr_staging` → staging; anything else → production), writes a timestamped log to `/home/quickerf/deploy_logs/deploy_{env}_*.log`, and runs:

1. **Sanity checks** — refuses to run if the repo folder equals the app folder, requires the app folder and its `.env`, warns if a leftover `.git` exists in the app folder, and applies the staging `.env` guards (below). Logs the PHP version. `git pull --ff-only` runs in the repo clone and aborts the deploy if it fails.
2. **Clean sync into the app folder** — `rsync -a --delete` from the repo clone to the app folder with protect-excludes (`.git`, `.env`, `.env.backup`, `.env.bak`, `.cpanel.yml`, `vendor/`, `storage/`, `bootstrap/cache/`, `node_modules/`, `public/build/`, `public/hot`, and all of `public/downloads/*` except `index.php`). A tar-based clean-copy fallback is used when rsync is unavailable. The deploy aborts if sync fails or `artisan` is missing, then `chmod +x worker.sh`.
3. **Composer install** — checks **both `composer.json` and `composer.lock`** for a local path reference (`"type": "path"` / `C:/Projects/Laravel/ui-library`). If either still points at the Windows path repo, it temporarily switches the repository to the GitHub VCS repo (`https://github.com/quickerfaster/ui-library`, `dev-main`), runs `composer update quicker-faster/ui-library`, then `composer install --no-dev --no-scripts --optimize-autoloader`, and restores the tracked `composer.json` / `composer.lock`. If composer fails (update or install), the deploy **aborts before migrations**; `migrate` also refuses to run when `vendor/autoload.php` is missing.
   - **First staging deploy (2026-12-30) failed here**: `composer.json` was already on GitHub VCS, but the committed `composer.lock` still had `quicker-faster/ui-library` from the path repo, and `composer install` reads the lock file (`PathDownloader: Source path "C:/Projects/Laravel/ui-library" is not found`). Fixed by regenerating `composer.lock` from the GitHub VCS repo and committing it, plus lock detection/abort hardening in `.cpanel.yml`.
   - `composer.lock` must always resolve `quicker-faster/ui-library` from `https://github.com/quickerfaster/ui-library.git` (tested by `DeploymentConfigTest::composer_lock_resolves_ui_library_from_github_vcs_not_local_path`).
   - **Second staging deploy (2026-12-30) failed at `artisan migrate`**: `In TestCase.php line 12: Class "PHPUnit\Framework\TestCase" not found`. Cause: `quicker-faster/ui-library`'s `DiscoveryRegistrar::reportFiles()` scanned **every** PHP file under `app/Modules/*` and called `class_exists()` on each; that autoloaded module tests (`app/Modules/*/Tests/Unit/*Test.php`), which extend `Illuminate\Foundation\Testing\TestCase` → PHPUnit (absent with `composer install --no-dev`). Fixed in the library (`DiscoveryRegistrar` now skips `Tests/` directories and `*Test.php`/`TestCase.php` files, and wraps `class_exists()` in try/catch) — library commit `c5e72a2`, consuming app `composer.lock` updated to it. Regression test: `DeploymentConfigTest::discovery_registrar_skips_module_test_files_for_no_dev_deploys`.
   - **Staging 404 after successful deploy (fixed 2026-12-31)**: `https://staging.widelyhr.com/` returned Laravel `404 Not Found`, while `diagnose.php` loaded and showed the docroot, wrapper `index.php`, `.htaccess` rewrite block and symlinks were all correct. Root cause was the server `.env`: it had been created from the repository root `.env.example` / old values (`APP_NAME=QuickHr`, `APP_ENV=production`, `APP_URL=http://localhost`, `TENANCY_APP_DOMAIN=widelyhr.com`, `TENANCY_CENTRAL_DOMAINS="widelyhr.com,www.widelyhr.com"`, `TENANCY_DEMO_DATABASE=widelyhr_client_demo`, `TENANCY_DATABASE_PREFIX=widelyhr_`). `staging.widelyhr.com` was therefore not central → treated as tenant subdomain `staging` → no company → `ResolveTenant` aborts 404 because the host ends with `.widelyhr.com`. Fix: recreate `/home/quickerf/widelyhr_staging/.env` from `deploy/env.staging.example` (`APP_ENV=staging`, `APP_URL=https://staging.widelyhr.com`, `TENANCY_APP_DOMAIN=staging.widelyhr.com`, `TENANCY_CENTRAL_DOMAINS="staging.widelyhr.com"`, empty `TENANCY_DEMO_SUBDOMAIN`/`TENANCY_DEMO_DATABASE`, `TENANCY_DATABASE_PREFIX=quickerf_`, real `PRODUCTION_ADMIN_*`). `.cpanel.yml` now fails fast when a staging `.env` has a non-staging `TENANCY_APP_DOMAIN` or `APP_ENV=production`; regression test: `DeploymentConfigTest::cpanel_yml_guards_against_wrong_env_on_staging`.
   - **Unstyled pages after deploy (fixed 2026-12-31)**: docroot links for `vendor`/`assets`/`bootstrap` were created, `readlink()`/`realpath()` showed correct targets and the files existed under `/home/quickerf/widelyhr_staging/public/vendor`, yet `https://staging.widelyhr.com/vendor/ui-library/...` and `/vendor/livewire/livewire.js` all returned Laravel 404 HTML (`Content-Type: text/html`, 6586 bytes) while `/storage/...` returned 403 — LiteSpeed did not treat the symlinked trees as existing static files. Fix: docroot provisioning now **copies** public assets (`vendor`, `downloads`, `images`, `favicon.ico`, `robots.txt`, `build`, plus legacy `assets`/`bootstrap` copies) into each docroot instead of symlinking them (`storage` remains a symlink for runtime uploads).
   - **`key:generate` failed with `The <app>/bootstrap/cache directory must be present and writable` (fixed 2026-12-31)**: on a fresh sync the app folder has no `bootstrap/cache` (it is excluded from sync and created by the skeleton step), but `key:generate` ran before the skeleton step; Laravel's `PackageManifest` requires `bootstrap/cache` before any artisan command. Fix: the storage skeleton task (including `$DEPLOYPATH/bootstrap/cache`) now runs right after the sync and before composer/`key:generate`.
4. **APP_KEY** — `artisan key:generate --force` when `APP_KEY=base64:...` is missing in `.env`.
5. **Storage skeleton** — `storage/framework/{cache/data,sessions,views}`, `storage/logs`, `bootstrap/cache`, uploads/documents folders.
6. **Migrations** — `artisan migrate --force` (creates all tables incl. `company_onboarding_tasks`).
7. **Safe central seed** — `artisan db:seed --class=ProductionSeeder --force`: model permission names, core/platform roles, and one `super_admin` from `PRODUCTION_ADMIN_NAME/EMAIL/PASSWORD`. Never runs `UserSeeder`, demo/test seeders.
8. **Caches & queues** — `config:clear`, `cache:clear`, `package:discover`, `optimize:clear`, `scripts/clear-tenant-model-config-cache.php`, `queue:restart`.
9. **Document roots** — for each env docroot: copy the production/staging wrapper `index.php`, append the Laravel rewrite block to `.htaccess` once (after cPanel's PHP handler block), symlink `storage → $DEPLOYPATH/storage/app/public`, then **copy every top-level entry of `$DEPLOYPATH/public`** (`vendor/`, `downloads/`, `images/`, `favicon.ico`, `robots.txt`, `build/` …) into the docroot (`rsync -a --delete` when available, otherwise `cp -a`; any previous symlink is removed first). Because legacy layouts request `/assets` and `/bootstrap` at the docroot root, `public/vendor/ui-library/assets` and `public/vendor/ui-library/bootstrap` are also copied to `$DOCROOT/assets` and `$DOCROOT/bootstrap`. Copying is required instead of symlinking: LiteSpeed/cPanel returned Laravel 404s for the symlinked asset trees even when `readlink()`/`realpath()` showed valid targets and the files existed (the rewrite condition did not treat symlinked paths as existing files). Without the copied `vendor` tree the app layouts load CSS/JS from `/vendor/ui-library/...` and render unstyled.
   - **Public storage fallback:** because LiteSpeed also does not follow the `storage` symlink, `config/filesystems.php` disables the local disk `serve` route and `routes/web.php` registers `GET /storage/{path}` (`storage.public`) serving `Storage::disk('public')` with path-traversal protection. Uploads (`storage/app/public/...`) are served by the symlink when it works, otherwise by this route. The deploy skeleton also creates `storage/app/private/livewire-tmp` for Livewire temporary uploads.
   - **Tenant-scoped upload paths:** uploads are prefixed by tenant database, company (`{company_id}-{subdomain}`) and employee (`{employee_id}-{employee_number}`) via `App\Support\TenantStoragePath` / `TenantStoragePathResolver` (library `StoragePathResolver` contract). See `docs/consuming-app/storage-deployment.md`.
10. **Log rotation** — keeps the last 5 deploy logs per env.

### Files

| File | Purpose |
|------|---------|
| `.cpanel.yml` | Separate-repo + clean-sync pipeline above; cron commands documented at the bottom |
| `worker.sh` | Script-relative `PROJECT_DIR` — works from whichever app folder it is deployed in |
| `deploy/docroot/index.production.php` | Docroot wrapper → `/home/quickerf/widelyhr` |
| `deploy/docroot/index.staging.php` | Docroot wrapper → `/home/quickerf/widelyhr_staging` |
| `deploy/docroot/htaccess-laravel.conf` | Laravel front-controller rewrite block (appended to docroot `.htaccess`) |
| `deploy/env.production.example` | Production `.env` template (fill placeholders, copy to `/home/quickerf/widelyhr/.env`) |
| `deploy/env.staging.example` | Staging `.env` template (demo disabled) |
| `database/seeders/ProductionSeeder.php` | Safe central seeder (roles, permissions, env-driven super_admin) |
| `scripts/clear-tenant-model-config-cache.php` | Clears `model_config_*` from every tenant DB cache |

Guards added with the pipeline:
- `2026_12_19_114731_seed_database_pool.php` skips seeding when `TENANCY_DATABASE_PREFIX` is set (cPanel pool DBs are created in cPanel and added via `/system/database-pool`).
- `routes/console.php` + `ResetDemoDatabase::handle()` skip demo reset when `TENANCY_DEMO_SUBDOMAIN` / `TENANCY_DEMO_DATABASE` are empty (staging).
- `composer.json` `exclude-from-classmap` excludes `/tests/` and `/app/Modules/*/Tests/` (composer `--no-dev` never autoloads PHPUnit test classes; tracked test files stay intact in the app folder).

---

## 7. First-deploy steps

### Staging first (production stays untouched until staging passes)

1. **cPanel → Git Version Control**: clone `https://github.com/quickerfaster/quick-hr-update.git` into `/home/quickerf/repos/widelyhr_staging` (repo path must contain `widelyhr_staging`; branch `feature/multitenancy`). Do **not** clone into `/home/quickerf/widelyhr_staging`.
2. Keep `/home/quickerf/widelyhr_staging` as the plain app folder and create its `.env` from `deploy/env.staging.example` (fill `DB_PASSWORD`, `PRODUCTION_ADMIN_*`; leave `APP_KEY` blank — deploy generates it; demo is disabled). **Migrating from the earlier direct clone:** delete `/home/quickerf/widelyhr_staging/.git` once (keep `.env`, `storage/`, `vendor/`, `public/downloads/`); the deploy then syncs code from the repo clone.
3. **cPanel → Cron Jobs**: add the staging worker + staging scheduler (commands at the bottom of `.cpanel.yml`).
4. **Deploy** from the new repo entry (cPanel Git Version Control → Pull or Deploy HEAD Commit / push auto-deploy if configured). The script pulls the repo, syncs to `/home/quickerf/widelyhr_staging`, runs composer/migrations/seed/caches, and provisions the docroot (including `vendor`/`assets`/`bootstrap` asset links).
5. Check `/home/quickerf/deploy_logs/deploy_staging_*.log` for exit codes (git pull, sync, composer install, migrate, seed, docroot provisioning/link lines).
6. Visit `https://staging.widelyhr.com` — landing and styled login/dashboard load; log in with the `PRODUCTION_ADMIN_*` account; verify admin dashboard, onboarding checklist, and the staging checklist (`docs/staging-test-checklist.md`).
7. Staging tenant subdomains only: create a staging wildcard subdomain docroot (`_wildcard_.staging.widelyhr.com`); `.cpanel.yml` will provision it automatically on the next deploy.
8. Remove the old cPanel Git Version Control entry that pointed at `/home/quickerf/widelyhr_staging` so only the repo clone drives deploys.

### Production (only after staging sign-off)

1. **Merge `feature/multitenancy` → `main`** — keep `main`'s `composer.json` **and `composer.lock`** on the **GitHub VCS** repository (do NOT commit `C:/Projects/Laravel/ui-library` to `main`). `.cpanel.yml` takes the new separate-repo version.
2. **cPanel → Git Version Control**: clone the repo into `/home/quickerf/repos/widelyhr` (repo path must not contain `widelyhr_staging`; branch `main`). Keep `/home/quickerf/widelyhr` as the plain app folder.
3. Create `/home/quickerf/widelyhr/.env` from `deploy/env.production.example` (fill `DB_PASSWORD`, `PRODUCTION_ADMIN_*`, SMTP; change `TENANCY_DEMO_ACCESS_PASSWORD`; leave `APP_KEY` blank).
4. Add production cron jobs (worker + scheduler).
5. Deploy from the repo clone. The script syncs into `/home/quickerf/widelyhr`, migrates `quickerf_widelyhr`, runs `ProductionSeeder`, and provisions the three production docroots (`widelyhr.com`, `_wildcard_.widelyhr.com`, `demo.widelyhr.com`) including all asset symlinks.
6. Seed the demo DB: from `/system/database-pool` click **Reset Demo Database** (runs `ResetDemoDatabase` via the queue) — it migrates + seeds `quickerf_widelyhr_demo` (requires `TENANCY_DEMO_SUBDOMAIN=demo`, `TENANCY_DEMO_DATABASE=quickerf_widelyhr_demo` and a running worker).
7. Tenant pool: create pool DBs in cPanel (type `client_001` etc. — cPanel prepends `quickerf_`), then register the full names (`quickerf_client_001`) via `/system/database-pool`.
8. Run the staging checklist Steps 13–14 against production.

### cPanel Cron Jobs

```cron
* * * * * /home/quickerf/widelyhr/worker.sh >> /dev/null 2>&1
* * * * * cd /home/quickerf/widelyhr && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * /home/quickerf/widelyhr_staging/worker.sh >> /dev/null 2>&1
* * * * * cd /home/quickerf/widelyhr_staging && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

---

## 8. Remaining manual items before go-live

1. Delete `inspect.php` from `/home/quickerf/public_html/widelyhr.com/` and `diagnose.php` from `/home/quickerf/public_html/staging.widelyhr.com/` (uploaded for diagnostics).
2. Raise PHP limits in cPanel → MultiPHP INI Editor for the new domains (`memory_limit` ≥ 256M, `upload_max_filesize` ≥ 20M, `post_max_size` ≥ 25M). The default `upload_max_filesize=2M` rejects larger profile photos/documents.
3. Remove/gate `/clear-cache` and `/debug/attendance-pipeline` in `routes/web.php` before production.
4. Rotate the demo credentials (`TENANCY_DEMO_ACCESS_PASSWORD`, demo user password) before go-live.
5. Decide passkeys on tenant subdomains (disable or configure `relying_party_id`/allowed origins per host).
6. Wildcard DNS + TLS for `*.widelyhr.com` (and `*.staging.widelyhr.com` if staging tenant subdomains are used).
7. Do NOT deploy `main` to `/home/quickerf/widelyhr` until the staging branch passes the checklist.
8. **Mail deliverability** — cPanel SMTP from a shared IP lands in Gmail spam (confirmed on staging: invitation email delivered to Spam). Before go-live, either:
   - enable/validate SPF + DKIM + DMARC for the sending domain in cPanel → Email Deliverability, and align `MAIL_FROM_ADDRESS` with the app domain (e.g. `no-reply@widelyhr.com`), or
   - switch to a transactional provider (Mailgun/Postmark/SES/SendGrid/Brevo) with domain authentication and set `MAIL_MAILER=smtp` + provider host/port/credentials.
   Verify with cPanel → Track Delivery and a mail-tester.com score; ask test recipients to mark "Not spam" while the domain warms up.

---

## 9. Tenant permission seeding (fixed)

**Symptom:** `/admin/access-control-management` on a tenant subdomain returns **500** with `Spatie\Permission\Exceptions\PermissionDoesNotExist: There is no permission named 'clock_in' for guard 'web'`.

**Cause:** Tenant provisioning (`ProvisionAccount`) creates roles but never seeded the module permission **names** — including per-module `extra` permissions such as `clock_in` (Attendance). [`AccessControlManager`](../ui-library/src/Http/Livewire/AccessControls/AccessControlManager.php:187) calls `Role::hasPermissionTo()` for every configured permission, which throws when the row is missing. (The `company_admin` gate bypass does not help here — `hasPermissionTo()` reads the role's permission rows, not the gate.)

**Fix (three parts):**
1. **`tenants:seed` command** ([`app/Console/Commands/TenantsSeed.php`](../app/Console/Commands/TenantsSeed.php)) — seeds the module permission names, notification/email templates and (with `--with-roles`) the HR role permission assignments into every assigned tenant DB (idempotent). Options: `--database=NAME`, `--available`, `--with-roles`. Alias: `tenants:seed-permissions`.
2. **Deploy step** — `.cpanel.yml` runs `artisan tenants:seed --with-roles` after the central `ProductionSeeder`, so every deploy repairs/refreshes all tenant DBs.
3. **Provisioning** — `ProvisionAccount` now runs [`TenantDefaultsSeeder`](../database/seeders/TenantDefaultsSeeder.php) (permissions + templates + roles) for the new tenant DB after the main transaction commits (failure-safe; the deploy step is the backstop).

**To repair an existing tenant now:** redeploy (the deploy step runs automatically), or run `php artisan tenants:seed --with-roles` from the app folder if you have CLI access.

**Role permissions are re-seed safe:** `HrRoleSeeder::run(bool $onlyEmpty = false)` is called with `onlyEmpty: true`, so existing roles that already have permissions are left untouched — per-tenant customisations in the Access Control Manager are never overwritten.

**Notification/email templates:** `TenantDefaultsSeeder` runs the library `NotificationTemplateSeeder` plus every `App\Modules\*\Database\Seeders\*NotificationTemplateSeeder` (ESS, invitations, leave, loans, policies, payroll). `ProductionSeeder` also runs it for the central DB.

---

## 10. Mail deliverability

**Symptom:** transactional mail (invitations, welcome, notifications) lands in **Gmail Spam**.

**Cause:** cPanel shared-hosting SMTP from a shared IP with no SPF/DKIM/DMARC authentication. The `MAIL_FROM_ADDRESS` must also align with the authenticated sending domain.

**Option A — fix cPanel email (cheap):**
1. cPanel → **Email Deliverability** → select `widelyhr.com` → ensure **SPF**, **DKIM** and **DMARC** are present and valid.
2. Confirm the DNS records (example):
   - `v=spf1 +a +mx +include:your-email-provider ~all` (SPF TXT on the domain)
   - DKIM TXT (`default._domainkey`) from cPanel → Email Deliverability
   - `_dmarc` TXT: `v=DMARC1; p=quarantine; rua=mailto:postmaster@widelyhr.com`
3. Set `MAIL_FROM_ADDRESS` on the app domain (e.g. `no-reply@widelyhr.com`). `.cpanel.yml` logs a warning if the From domain does not match `TENANCY_APP_DOMAIN`.
4. Warm up: ask test recipients to mark "Not spam"; check cPanel → **Track Delivery** and a mail-tester.com score.

**Option B — transactional provider (recommended for scale):**
1. Sign up with Mailgun / Postmark / SES / SendGrid / Brevo and authenticate `widelyhr.com` (SPF + DKIM + DMARC records they provide).
2. Set `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` and `MAIL_FROM_ADDRESS=no-reply@widelyhr.com` in the app `.env`.
3. Redeploy / clear config cache and send a test.

**Verification checklist:**
- `php artisan tinker` → `Mail::raw('test', fn($m) => $m->to('you@gmail.com')->subject('test'));` (or the app's test mail route) delivers to the inbox.
- mail-tester.com score ≥ 9/10.
- Gmail "Show original" → SPF: PASS, DKIM: PASS, DMARC: PASS.
- Invitation email lands in the inbox, not Spam.

---

## 11. Queued exports & imports (thousands of rows)

**Behaviour:** DataTable exports and imports no longer run inline. `ExportController::queueExport()` and `ImportForm::startImport()` dispatch `GenerateExport` / `ProcessImport`, which fan out into `ExportChunk` / `ProcessImportChunk` jobs and finish with `FinalizeExportZip`.

**Why the queue is safe with database-per-tenant:** the central worker runs against the **central** DB, so a naive job would read/write the wrong tenant. Every export/import job now uses `QuickerFaster\UILibrary\Jobs\Concerns\TenantAwareJob`, which:

1. captures `database.connections.mysql.database` in the constructor — i.e. at dispatch time, while `ResolveTenant` has the tenant DB active;
2. re-applies it when the job runs on the worker via the `SwitchTenantDatabase` job middleware, then restores the previous connection in `finally`.

So the job reads the right tenant DB, writes `exports`/`export_chunks` there, and writes its own queue row to the **central** `jobs` table.

**Configuration:**

| Variable | Value | Purpose |
|---|---|---|
| `QUEUE_CONNECTION` | `database` | Default queue driver |
| `DB_QUEUE_CONNECTION` | `central` | Queue table lives in the central DB (shared by all tenants) |
| `UI_LIBRARY_QUEUE_CONNECTION` | *(unset)* | Falls back to `QUEUE_CONNECTION`; set to `sync` to force inline runs |
| `DB_QUEUE_RETRY_AFTER` | `320` | Seconds before a reserved job is re-delivered — **must exceed the longest job timeout** |

**The cron worker is mandatory.** Without it the export modal sits on *"Initializing export…"* forever, because the `exports` row stays `pending` and no chunk is ever processed. Both environments already document the cron in `.cpanel.yml`:

```
* * * * * /home/quickerf/widelyhr_staging/worker.sh >> /dev/null 2>&1   # staging
* * * * * /home/quickerf/widelyhr/worker.sh         >> /dev/null 2>&1   # production
```

`worker.sh` runs `php artisan queue:work --queue=default --max-time=55 --timeout=310 --sleep=3 --tries=3` under an `flock` guard, so runs never overlap.

**Large-export tuning notes:**

- Each chunk is a bounded query (`limit` records), so per-job work stays small; raise `chunk_size` only if the worker has headroom.
- Job timeouts: `GenerateExport` / `ProcessImport` 120s; `ExportChunk` / `ProcessImportChunk` / `FinalizeExportZip` 300s, all with `$tries = 1` and `$failOnTimeout = true`. `--timeout=310` gives 10s of headroom over the 300s maximum.
- Keep `DB_QUEUE_RETRY_AFTER` **above** the 300s job timeout (`320`). If it is lower (the Laravel default is `90`), a reserved job can be re-delivered while it is still running, the re-delivery counts as a second attempt, and `$tries = 1` fails the job.
- Imports/exports are written to the private prefix `storage/app/private/tenants/{db}/private/...` (see §4/§10 in [`docs/consuming-app/storage-deployment.md`](../consuming-app/storage-deployment.md)). Confirm that directory is writable after each deploy.
- After any deploy that touches job classes, restart the worker (`php artisan queue:restart` — the running `queue:work` picks it up on its next loop; the cron worker restarts every minute anyway).

**Verification:**

1. Export a small dataset → the modal moves past *Initializing*, progress bar advances, and a file link appears.
2. Export a large dataset (thousands of rows) → `exports.status` walks `pending → processing → completed`, `export_chunks` rows appear per chunk, and the request returns immediately (no browser hang).
3. Import a CSV → the **Import** and **Export Template** items now appear in the DataTable **Tools** menu for `company_admin`, progress advances, and rows land in the tenant DB.
4. `php artisan queue:failed` is empty.
5. Confirm the storage path is tenant-prefixed, e.g. `storage/app/private/tenants/quickerf_staging_client_001/private/exports/…`.

**Note on the Import menu:** it is **config-driven, not permission-driven**. `DefaultAuthorizationProvider::canImport()` passes for `company_admin`, but `resources/config/user.php` → `home`/other views → `controls.files` must declare an `import` key for the menu item to render. The library's `src/Core/Admin/Data/user.php` now ships `'import' => ['0' => 'csv', '1' => 'xls']`. Any tenant with a locally published copy of that config file needs the same key added.
