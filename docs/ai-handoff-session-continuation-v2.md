# AI Handoff — Session Continuation v2

> **Paste this entire document into a new AI session to continue development.**

---

## Session 6 — cPanel Direct-Clone Deploy Pipeline (2026-12-30)

> **Deployment files aligned with the actual cPanel account layout** (inspected
> on-server via a temporary PHP script — no CLI). **Staging deploys
> `feature/multitenancy` first; production (`main`) stays untouched until
> staging passes.**

### 6.1 Actual server facts (inspected)
- App folders (empty before first deploy): `/home/quickerf/widelyhr` (production, branch `main`), `/home/quickerf/widelyhr_staging` (staging, branch `feature/multitenancy` for now). `/home/quickerf/widelyhr_demo` is unused — `demo.widelyhr.com` boots the production app.
- DBs: `quickerf_widelyhr` (central prod), `quickerf_widelyhr_demo` (demo), `quickerf_widelyhr_staging` (central staging) — all 0 tables; DB user `quickerf_central_user` connects to all three (MySQL 8.0.46).
- PHP 8.4.29 LiteSpeed; all required extensions; `disable_functions` none; **limits memory_limit=128M / upload_max_filesize=2M** (raise via MultiPHP INI Editor).
- Docroots exist but are bare: only cPanel `.htaccess` (PHP handler/ini — no rewrite rules), `.user.ini`, `php.ini`; no `index.php`, no `storage`/`downloads`/`build` links:
  - production: `/home/quickerf/public_html/widelyhr.com`, `_wildcard_.widelyhr.com`, `demo.widelyhr.com`
  - staging: `/home/quickerf/public_html/staging.widelyhr.com` (no staging wildcard yet)
- Old `REPOPATH` (`laravel_suites_repo`) does not exist on this account → direct-clone layout chosen.

### 6.2 Implemented — direct-clone deploy
- **`.cpanel.yml`** rewritten (2026-12-31) for **separate-repo + clean sync**: cPanel Git Version Control clones the repo into `/home/quickerf/repos/widelyhr_staging` (staging; path must contain `widelyhr_staging`) or `/home/quickerf/repos/widelyhr` (production); app folders `/home/quickerf/widelyhr_staging` and `/home/quickerf/widelyhr` are plain sync targets. Script refuses when repo path == app path, requires app `.env`, warns about leftover `.git` in the app folder, applies staging `.env` guards, runs `git pull --ff-only` in the repo clone (aborts on failure), then syncs with `rsync -a --delete` (tar clean-copy fallback) while preserving `.env`, `.env.backup`, `.env.bak`, `.cpanel.yml`, `vendor/`, `storage/`, `bootstrap/cache/`, `node_modules/`, `public/build/`, `public/hot`, `public/storage`, and `public/downloads/*` except `index.php`. Logs to `/home/quickerf/deploy_logs/deploy_{env}_*.log`. Then composer install with temporary GitHub VCS swap when `composer.json` **or `composer.lock`** references the local path repo (`C:/Projects/Laravel/ui-library`) then restores tracked files; composer failure aborts before migrations; `key:generate` if APP_KEY missing; storage skeleton; `migrate --force`; `db:seed --class=ProductionSeeder --force`; caches + `package:discover` + `optimize:clear` + `scripts/clear-tenant-model-config-cache.php` + `queue:restart`; docroot provisioning (wrapper `index.php`, Laravel rewrite block append, `storage` symlink, **copy** every top-level `$DEPLOYPATH/public` entry incl. `vendor` via `rsync -a --delete`/`cp -a`, plus legacy `assets ← public/vendor/ui-library/assets` and `bootstrap ← public/vendor/ui-library/bootstrap` copies); log rotation.
- **Unstyled app pages fix (2026-12-31):** layouts load `vendor/ui-library/assets/css/quicker-faster.css`, `vendor/ui-library/bootstrap/assets/css/soft-ui-dashboard.css`, `vendor/ui-library/assets/js/quicker-faster.js`, `/vendor/livewire/livewire.js`, and legacy `app-layout`/`base-layout` `/assets/...` + `/bootstrap/...`. Symlinks in the docroot pointed at valid targets (`readlink()`/`realpath()` resolved and files existed) yet LiteSpeed returned **Laravel 404 HTML** (6586 bytes, `text/html`) for every `/vendor/...`, `/assets/...`, `/bootstrap/...` URL; `/storage/...` returned 403. Docroot provisioning now **copies** every top-level `public/*` entry (and legacy `assets`/`bootstrap` trees) into the docroot instead of symlinking them; `storage` remains a symlink for runtime uploads.
- **`key:generate` bootstrap/cache failure (fixed 2026-12-31):** `artisan key:generate` failed with `The /home/quickerf/widelyhr_staging/bootstrap/cache directory must be present and writable` because the storage skeleton (which creates `bootstrap/cache`, since sync excludes it) ran after `key:generate`. The storage skeleton task now runs immediately after the sync and before composer/`key:generate`; `.cpanel.yml` order is verified by `DeploymentConfigTest`.
- **Public storage serving fallback (2026-12-31):** LiteSpeed does not follow the docroot `storage` symlink (same reason the `vendor` asset symlinks 404'd), so `asset('storage/...')` URLs failed — profile photo upload saved but the image was broken. Fixed by disabling Laravel's local-disk `serve` route in `config/filesystems.php` and adding `GET /storage/{path}` (`storage.public`) in `routes/web.php` that serves `Storage::disk('public')` with path-traversal protection (registered before the module catch-all). The deploy skeleton also creates `storage/app/private/livewire-tmp` for Livewire temporary uploads. Tests: `StorageServingTest`.
- **Tenant-scoped upload paths (2026-12-31):** library commit `24bf173` adds `StoragePathResolver` contract + `StoragePath::resolve()` and wires it into `DataTableForm`, `WizardForm`, `TempImageUploadController`; consuming app adds `App\Support\TenantStoragePath` + `TenantStoragePathResolver` (registered in `AppServiceProvider` and `config/ui-library.php`), and updates `Step4Documents`, `LoanRequestForm`, `Employee`, `CompanyPolicy`, `LeaveRequest`, `Loan` document storage paths. New uploads go to `tenants/{database_name}/companies/{company_id}-{subdomain}/employees/{employee_id}-{employee_number}/...`; immutable IDs are the keys, subdomain/employee_number are readable suffixes. Library `34f9ae1` passes form fields/prefilled data as resolver context; resolver falls back to the authenticated user's employee record for ESS uploads, loads `employee_number` by id, and maps `hr.document`/`employee-documents` to the `documents/` base. `composer.lock` updated to `34f9ae1`. Tests: `TenantStoragePathTest` (incl. `baseFor`) + expanded `StorageServingTest`.
- **Upload audit (2026-12-31):** all public upload sites covered: DataTableForm (profile photos/images/files/Document model), WizardForm (leave/loan/onboarding wizards), TempImageUploadController, Step4Documents, LoanRequestForm, LeaveDocumentUpload (via `DocumentEngine` → `LeaveRequest::getDocumentStoragePath`), and all Documentable models (Employee, CompanyPolicy, LeaveRequest, Loan). BulkInvite CSV is parsed in memory (not stored). Remaining not tenant-prefixed: private local-disk `imports/` and `exports/` jobs (ImportForm/ProcessImportChunk/RecentImports, GenerateExport/ExportChunk/FinalizeExportZip/RecentExports/ExportController, payroll summary PDF) — follow-up.
- **Loan Type create failed (fixed 2027-01-01):** `loan_types.company_id` is NOT NULL, but `app/Modules/Loans/Data/loan_type.php` hid `company_id` and had no fieldDefinition/fieldGroup, so in "All Companies" mode DataTableForm did not inject it. Added a `company_id` select field + `loan_type_company` fieldGroup (mirrors the CompanyPolicy fix), and added a global `Model::creating` fallback in `AppServiceProvider` for every `HasCompanyScope` model (auth user company → session `current_company_id`). Audit found many other `Data/*.php` configs with `company_id` hidden and not grouped; the global fallback prevents NOT NULL save failures, but those forms still need a Company field/group to show a selector. Test: `LoanTypeFormTest`.
- **First staging deploy failure (fixed same day):** the deploy log failed at `composer install` because `composer.lock` (unlike `composer.json`) still resolved `quicker-faster/ui-library` from the local path repo (`PathDownloader: Source path "C:/Projects/Laravel/ui-library" is not found`). `composer.lock` was regenerated locally from the GitHub VCS repo and committed; `.cpanel.yml` now also checks the lock file and aborts the deploy on composer failure.
- **Second staging deploy failure (fixed same day):** `composer install` succeeded (exit 0), but `artisan migrate` and `db:seed` crashed with `In TestCase.php line 12: Class "PHPUnit\Framework\TestCase" not found`. Cause: library `DiscoveryRegistrar::reportFiles()` scanned every PHP file under `app/Modules/*` and called `class_exists()`; this autoloaded `app/Modules/*/Tests/Unit/*Test.php`, which extend `Illuminate\Foundation\Testing\TestCase` → PHPUnit (missing under `--no-dev`). Fixed in library `ui-library` commit `c5e72a2` (`DiscoveryRegistrar` skips `Tests/` dirs + `*Test.php`/`TestCase.php`, try/catch around `class_exists()`), and `composer.lock` updated to that commit. Verified locally: 313 report candidates scanned, 0 test files leaked.
- **Staging 404 after successful deploy (fixed 2026-12-31):** the third deploy succeeded end-to-end (composer 0, migrate 0, ProductionSeeder DONE, docroot provisioned, rewrite appended), yet `https://staging.widelyhr.com/` returned Laravel `404 Not Found`. A diagnostic script showed docroot/wrapper/`.htaccess`/symlinks were correct; the problem was `/home/quickerf/widelyhr_staging/.env` being copied from the repository root `.env.example`/old config (`APP_ENV=production`, `APP_URL=http://localhost`, `TENANCY_APP_DOMAIN=widelyhr.com`, `TENANCY_CENTRAL_DOMAINS="widelyhr.com,www.widelyhr.com"`, `TENANCY_DEMO_DATABASE=widelyhr_client_demo`, `TENANCY_DATABASE_PREFIX=widelyhr_`, missing `TENANCY_DEMO_SUBDOMAIN`). `staging.widelyhr.com` was thus not central → tenant subdomain `staging` → no company → `ResolveTenant` aborts 404 (host ends with `.widelyhr.com`). Fix: recreate staging `.env` from `deploy/env.staging.example` (`APP_ENV=staging`, `APP_URL=https://staging.widelyhr.com`, `TENANCY_APP_DOMAIN=staging.widelyhr.com`, `TENANCY_CENTRAL_DOMAINS="staging.widelyhr.com"`, empty demo keys, prefix `quickerf_`, real `PRODUCTION_ADMIN_*`). `.cpanel.yml` now fails fast on staging if `TENANCY_APP_DOMAIN` != `staging.widelyhr.com` or `APP_ENV=production`; `deploy/env.staging.example` carries an explicit warning against copying root `.env.example`.
- **`worker.sh`** — `PROJECT_DIR` script-relative; works for both env folders; cron comments updated.
- **`deploy/docroot/`** — `index.production.php`, `index.staging.php`, `htaccess-laravel.conf`.
- **`deploy/env.production.example`**, **`deploy/env.staging.example`** — cPanel env templates (`quickerf_*` DBs; staging demo disabled: empty `TENANCY_DEMO_SUBDOMAIN`/`TENANCY_DEMO_DATABASE`; `PRODUCTION_ADMIN_*`).
- **`database/seeders/ProductionSeeder.php`** — safe central seed: AccessControlPermissionSeeder + RoleSeeder + one `super_admin` from env. Never runs `UserSeeder`/demo/test seeders.
- **Guards** — `2026_12_19_114731_seed_database_pool.php` skips seeding when `TENANCY_DATABASE_PREFIX` is set; `routes/console.php` + `ResetDemoDatabase::handle()` skip demo reset when demo subdomain/database are empty; `composer.json` `exclude-from-classmap` excludes `/tests/` and `/app/Modules/*/Tests/`.
- **Tests** — `tests/Unit/DeploymentConfigTest.php`.
- **Docs** — `docs/project/cpanel-deployment-readiness.md` §4–§8 (actual layout, pipeline, first-deploy steps, cron jobs, remaining manual items).

### 6.3 How to go live (order)
1. **Staging**: cPanel Git Version Control clone → `/home/quickerf/repos/widelyhr_staging` (branch `feature/multitenancy`) → keep `/home/quickerf/widelyhr_staging` as plain app folder; create `.env` there from `deploy/env.staging.example` (**never** from the repository root `.env.example` — its `TENANCY_APP_DOMAIN=widelyhr.com` makes `staging.widelyhr.com` 404) → if migrating from the old direct clone, delete `/home/quickerf/widelyhr_staging/.git` once (keep `.env`, `storage`, `vendor`, `public/downloads`) → add staging cron (worker + scheduler) → deploy from the repo clone → review `/home/quickerf/deploy_logs/deploy_staging_*.log` (git pull, sync, composer, migrate, seed, docroot link lines) → open `https://staging.widelyhr.com` (styled) → run `docs/staging-test-checklist.md`. Remove the old cPanel Git VC entry pointing at `/home/quickerf/widelyhr_staging`.
2. **Production** (only after staging passes): merge `feature/multitenancy` → `main` (**keep main's `composer.json` + `composer.lock` on the GitHub VCS repo — do NOT commit `C:/Projects/Laravel/ui-library` to main**; `.cpanel.yml` takes the new separate-repo version) → clone into `/home/quickerf/repos/widelyhr` (branch `main`) → create `.env` in `/home/quickerf/widelyhr` from `deploy/env.production.example` → add prod cron → deploy from repo clone → seed demo via `/system/database-pool` Reset Demo button → create/register pool DBs (`quickerf_client_001…`).

### 6.4 Manual items still open
- Delete `inspect.php` from `/home/quickerf/public_html/widelyhr.com/`, and `diagnose.php` + `diag-assets.php` from `/home/quickerf/public_html/staging.widelyhr.com/`; delete local `scripts/inspect-cpanel.php` / `scripts/diagnose-staging-docroot.php` / `scripts/diagnose-staging-assets.php` (not committed).
- Staging app folder still has a leftover `/home/quickerf/widelyhr_staging/.git` (deploy log warns about it) — delete it via File Manager.
- Staging `.env` still sets `TENANCY_DEMO_DATABASE` (deploy log warns) — blank `TENANCY_DEMO_SUBDOMAIN` and `TENANCY_DEMO_DATABASE` per `deploy/env.staging.example`.
- Raise PHP `memory_limit`/`upload_max_filesize`/`post_max_size` in MultiPHP INI Editor.
- Remove/gate `/clear-cache` + `/debug/attendance-pipeline` before production.
- Rotate demo credentials; passkeys on tenant subdomains; wildcard DNS/TLS (`*.widelyhr.com`, staging wildcard if used).
- Staging demo DB: staging has demo disabled; create `quickerf_widelyhr_staging_demo` if staging demo is wanted later.

### 6.5 Commits (Session 6 — consuming app `feature/multitenancy`)
- `464de89` — feat(deploy): direct-clone cPanel pipeline, docroot provisioning, ProductionSeeder + guards.
- `b1072af` — docs: correct session 6 commit hash in handoff.
- `ed0f210` — fix(deploy): resolve ui-library from GitHub VCS in `composer.lock` + harden composer step (lock detection/abort, vendor guard, `DeploymentConfigTest` coverage, docs).
- Library fix for the second staging deploy failure: `ui-library` `main` commit `c5e72a2` — fix(discovery): never autoload module Tests files (no-dev deploy fatal). Consuming app commit `dfee6b2` — fix(deploy): pin ui-library discovery no-dev fix + regression test (lock updated to `c5e72a2`, `DeploymentConfigTest` coverage, docs).
- Note: these are **not yet** on `main`; staging must be verified first. When merging to `main`, keep `main`'s `composer.json` **and `composer.lock`** on the GitHub VCS repo (never commit `C:/Projects/Laravel/ui-library` into `main`).
- `dc70a92` — fix(deploy): guard staging `.env` against production domain (404 fix) + `deploy/env.staging.example` warning + `cpanel_yml_guards_against_wrong_env_on_staging` test.
- `64a2628` — fix(deploy): separate repo clean sync + docroot asset symlinks (`.cpanel.yml` clone/sync pipeline, generic `public/*` docroot symlinks, legacy `assets`/`bootstrap` links, `DeploymentConfigTest` 16 tests, docs).
- `8cbfdb5` — fix(deploy): copy docroot static assets instead of symlinks (LiteSpeed 404) — docroot provisioning now `cp -a`/`rsync` copies `public/*` and legacy `assets`/`bootstrap` into each docroot, removes old symlinks; tests/docs updated.
- `7137fb7` — fix(deploy): create `bootstrap/cache`/storage skeleton before composer/`key:generate` (fixes `PackageManifest` bootstrap/cache missing on fresh sync).
- `89a2149` — fix(storage): serve public disk via `/storage/{path}` route when the docroot symlink is not followed (local disk `serve` disabled, Livewire temp dir in skeleton, `StorageServingTest`).
- `a6a3b46` — feat(storage): tenant/company/employee-scoped upload paths (library `24bf173` resolver contract + app `TenantStoragePath`/`TenantStoragePathResolver`, upload sites wired, tests/docs).
- `f7daac8` — fix(storage): refine employee/document path resolution — library `34f9ae1` passes form context, resolver falls back to auth employee, loads `employee_number`, maps `hr.document`/`employee-documents` to `documents/` base.
- `29be32d` — fix(storage): scope LeaveRequest/Loan document paths to tenant/company/employee (LeaveDocumentUpload via DocumentEngine covered); upload audit documented.
- `36f7514` — fix(forms): Loan Type company selector + global `Model::creating` company_id fallback for `HasCompanyScope` models (`LoanTypeFormTest`).
- Tests: **OK (130 tests, 234 assertions)** tenant/demo + **OK (75 tests, 476 assertions)** onboarding/deploy/storage/loan-type suites.

---

## Session 5 — cPanel Deployment Readiness (2026-12-29)

> **DB naming for cPanel prefixed DBs + tenant subdomain homepage redirects.**
> `.cpanel.yml` and other deploy-config changes were intentionally deferred.

### 5.1 cPanel database-name prefix
- **Design:** store the FULL physical database name everywhere (`database_pool.database_name`, `companies.database_name`, `TENANCY_DEMO_DATABASE`, `DB_DATABASE`) — no runtime prefixing. Tenant switching/provisioning/user-sync/demo/queue trait all pass the stored name verbatim and work as-is.
- **`config/tenancy.php`** — new `database_prefix` (env `TENANCY_DATABASE_PREFIX=widelyh_`), used **only** for pool suggestions; trailing `_` auto-added.
- **`DatabasePool`** — `databasePrefix()` + `suggestNextNames()` prefixes candidates (`widelyh_client_001`) and compares full physical names against the pool.
- **`DatabasePoolController`** — pool validation now accepts hyphens + enforces 64-char limit: regex `/^[a-zA-Z0-9_-]+$/` (previously rejected `widelyh_db-001`).
- **`database-pool.blade.php`** — dynamic placeholder from suggestions; cPanel note mentions prefix and hyphens.
- **`ResetDemoDatabase`** — `ensureDatabaseExists()` logs and continues when cPanel lacks `CREATE DATABASE` privilege.
- **`DatabasePoolSeeder`** — prefix-aware seeded names.

### 5.2 Tenant subdomain homepage redirect
- **`App\Support\TenantHost`** — shared host classifier: `isCentral()`, `subdomain()`, `isDemo()`, `isUnderAppDomain()`, `centralUrl()`. Central = localhost/IPs, app domain (⇒ `www.` variant), `TENANCY_CENTRAL_DOMAINS`, `APP_URL` host.
- **`App\Support\UserHome`** — role → landing path (mirrors Fortify LoginResponse).
- **`App\Http\Middleware\RedirectTenantHome`** (web group, after `EnsureCompanyOnboarded`): on tenant/demo hosts, full-page `GET /` → `302 /login` (guest) or role home (auth); `GET /signup`, `/demo` → central-domain equivalent (guest) or role home; skips Livewire/AJAX; central hosts pass through.
- **`ResolveTenant`** — tags `tenancy.host_type` = `tenant`/`demo`; `abort(404)` for unknown subdomains under `TENANCY_APP_DOMAIN`; delegates `isCentralDomain`/`extractSubdomain` to `TenantHost`.
- **Gate / Fortify / checklist widget** — use `TenantHost::isDemo()` instead of duplicate host parsing.

### 5.3 Verification
- Runtime probe confirmed: host classification, `widelyh_client_001` suggestions, tenant `/` → login/role home, marketing redirect to central domain, unknown subdomain 404, `ResolveTenant` DB switches/tagging.
- Suites: **OK (130 tests, 234 assertions)** (tenant/demo) + **OK (46 tests, 215 assertions)** (onboarding, policy form, cPanel naming, tenant-host redirect).
- Docs: `docs/project/cpanel-deployment-readiness.md`; staging checklist Step 14; local checklist Step 8.

### 5.4 cPanel env values
```dotenv
DB_DATABASE=widelyh_honestee
DB_USERNAME=widelyh_dbuser
TENANCY_APP_DOMAIN=widelyhr.com
TENANCY_CENTRAL_DOMAINS="widelyhr.com,www.widelyhr.com"
TENANCY_DEMO_SUBDOMAIN=demo
TENANCY_DEMO_DATABASE=widelyh_client_demo
TENANCY_DATABASE_PREFIX=widelyh_
```

### 5.5 Intentionally deferred (next session — deployment config/hardening)
1. `.cpanel.yml` — branch (currently pulls `main`), add `php scripts/clear-tenant-model-config-cache.php` + `php artisan queue:restart` after `migrate --force`.
2. Remove/gate public debug routes `/clear-cache` and `/debug/attendance-pipeline` in `routes/web.php`.
3. Review `db:seed --force` behaviour (default accounts in `UserSeeder`, auto-discovered demo/test module seeders).
4. Passkeys on tenant subdomains (`relying_party_id` = APP_URL host) — disable or configure per host.
5. `worker.sh` `PROJECT_DIR` (currently staging path) + wildcard DNS/SSL for tenant subdomains.

### 5.6 Commits (Session 5 — consuming app `feature/multitenancy`)
- `b560e47` — feat(deploy): cPanel-ready DB naming and tenant-host homepage redirect.

---

## Session 4 — Persistent "Getting Started" Checklist (2026-12-27)

> **Persistent, resumable client onboarding checklist with progress.** The
> blocking wizard is replaced as the first-login landing by the admin
> dashboard + checklist; the guided wizard at `/getting-started` remains
> available from the checklist.

### 4.1 What was built
- **`config/onboarding.php`** — config-driven task definitions: `company_profile`, `structure`, `people`, `policies`, `first_win` (title, description, icon, CTA, named route, order, skippable, auto-detect strategy).
- **Migration** `2026_12_27_000001_create_company_onboarding_tasks_table.php` — per-company task status (`pending` / `completed` / `skipped`) with `unique(company_id, task_key)`.
- **`App\Models\CompanyOnboardingTask`** — central-connection model with status helpers + `markCompleted()` / `markSkipped()` / `reopen()`.
- **`App\Services\Onboarding\CompanyOnboardingChecklist`** — checklist service: `start()`, `sync()` (auto-detection), `tasks()` (includes `auto` flag), `progress()`, `isResolved()`, `hasStarted()`, `complete()`, `skip()`, `reopen()`. Marks `companies.onboarding_completed` only when every task is completed or skipped. Auto-detection completes tasks from normal UI data (company address, departments/locations, invitations/employees, policies) and tolerates missing tables.
- **`App\Http\Livewire\CompanyOnboardingChecklist`** + `resources/views/livewire/company-onboarding-checklist.blade.php` — dashboard widget (progress bar, per-task CTAs, Mark done / Skip / Resume). Restricted to `company_admin`, hidden on the shared demo subdomain, hidden once resolved. **Undo** is shown only for manual tasks (auto-detected completions show an "Auto-detected" label); auto-detection runs on mount only and user actions reload without re-syncing.
- **Admin dashboard** — widget rendered above the dashboard in `resources/views/vendor/qf-core/admin/dashboard.blade.php`. **Note:** published `qf-core` views must live at `resources/views/vendor/qf-core/{admin,system}/<view>.blade.php` (the namespace root is `vendor/qf-core`). The pre-existing published copies under `vendor/qf-core/admin/admin/...` are one level too deep and are **not** picked up by the view finder.
- **Gate integration** — `EnsureCompanyOnboarded` considers the checklist: resolved → marks company onboarded; started → lets the admin navigate freely; not yet started → redirects to `admin.dashboard` (checklist visible) instead of the blocking wizard. Dashboard + `/getting-started` are never blocked.
- **Fortify landing** — new tenant admins land on `/admin/dashboard` with the checklist; `adminLanding` marks the company onboarded if the checklist is already resolved.
- **Wizard integration** — `OnboardingWizard` records checklist tasks (`saveProfile` → `company_profile`, `saveStructure`/`skipStructure` → `structure`, `sendInvites`/`skipInvites` → `people`) and no longer marks the company onboarded early — remaining tasks stay on the dashboard checklist.
- **Tests** — `tests/Unit/CompanyOnboardingChecklistTest.php` (new), `tests/Unit/CompanyPolicyFormTest.php` (new), `ClientOnboardingTest` updated for the new gate/Fortify behavior.

### 4.2 Verification
- Migration applied locally (`2026_12_27_000001_create_company_onboarding_tasks_table`).
- Service exercised transactionally (start → complete/skip → resolved → company onboarded → reopen).
- Physically verified on local tenant `test-company-1`: checklist shows on `/admin/dashboard` (auto-detects profile/structure/people = 60%, policies + first_win pending), policy created via `/hr/company-policies` (Company selector in All Companies mode) ticks the policies task, manual `first_win` Mark done/Undo works, auto-detected tasks show the "Auto-detected" label and re-detect on reload.
- Suites: **OK (130 tests, 234 assertions)** (tenant/demo) + **OK (32 tests, 153 assertions)** (onboarding + policy form).

### 4.3 Fixes found during physical testing
- **Dashboard view override path** — published qf-core views resolve from `resources/views/vendor/qf-core` as the namespace root, so the checklist override was added at `resources/views/vendor/qf-core/admin/dashboard.blade.php`. The pre-existing `vendor/qf-core/admin/admin/dashboard.blade.php` copy is one level too deep and is ignored by the view finder.
- **Company Policy create failed in "All Companies" mode** — `company_admin` defaults to session `current_company_id = 0`, so `DataTableForm` skips auto-injecting `company_id`, and `company_policies.company_id` is NOT NULL. `app/Modules/Policies/Data/company_policy.php` was missing the `company_id` fieldDefinition + fieldGroup that every other module has; added both (Company selector) and a `CompanyPolicy::booted()` creating fallback to the authenticated user's company / session company. Test: `tests/Unit/CompanyPolicyFormTest.php`.
- **Tenant-side config cache gotcha** — `CACHE_STORE=database` means the cache lives in the **tenant DB** on tenant subdomains; `ModelConfigRepository` caches `Data/*.php` configs for 24h. After changing any Data config, `php artisan optimize:clear` in CLI only clears the central cache. Run `php scripts/clear-tenant-model-config-cache.php` or visit `/clear-cache` on the tenant subdomain to flush `model_config_*` rows from every `client_*` DB.
- **Checklist Undo scoped to manual tasks** — `tasks()` now exposes `auto` (detect strategy != manual). The widget shows **Undo** only for manual tasks; auto-detected completions show an "Auto-detected" label. `CompanyOnboardingChecklist::mount()` runs `sync()` once; `complete` / `skip` / `reopen` reload state with `sync: false` so Undo/Resume are not immediately re-detected back to completed.

### 4.4 Next steps / open items (prioritised)
1. **Run the regression + onboarding checklists before staging** — `docs/local-test-checklist.md` (including new Step 7) and `docs/staging-test-checklist.md` Step 13. In particular, verify the fresh-tenant flow end-to-end (signup → approve → provision → first login → checklist).
2. **Staging deploy note (important)** — after deploying, run migrations and `php scripts/clear-tenant-model-config-cache.php` on the server (or visit `/clear-cache` on each tenant subdomain). `optimize:clear` only clears the central DB cache; existing tenants otherwise keep the stale `policies.company_policy` config and the policy form will not show the Company selector.
3. **Welcome email checklist CTA** (analysis D12, P1-9) — link the trial/converted welcome email to the tenant dashboard/checklist (currently only mentions "short setup").
4. **Instrumentation** (analysis P2-14) — events for started / task completed / skipped / finished to measure time-to-value and drop-off (e.g. a `CompanyOnboardingEvent` table or activity log entries).
5. **Optional email nudges** — reminder drip for unfinished checklists (cPanel-safe; queued via the central `worker.sh`).
6. **Level-2 per-company onboarding** — when an admin adds a second company, offer a lightweight per-company checklist (task rows are already keyed by `company_id`).
7. **First win depth** — `first_win` is currently manual ("Explore your HR dashboard"). Consider a real first-win task once payroll/attendance preview or sample data is enabled.
8. **Sample data / empty-state CTAs** for new tenants (analysis P2-10/11).
9. **Library follow-ups** (analysis D6/D10/D11): `app_tour.steps` vs `app_tour.workspace` mismatch, placeholder admin/system onboarding pages, `SystemSetting` model inconsistency.
10. **Ops note** — consider whether tenant DBs should keep using the database cache store in production (config changes require per-tenant cache clears) or switch to a shared cache store.

### 4.5 Commits (Session 4 — consuming app `feature/multitenancy`)
`0a2af84` (checklist feature), `640d576` (profile detection via address), `0458361` (dashboard view override path), `d5fc893` (policy form `company_id` + model fallback), `f510007` (tenant cache clear script + docs), `9d55657` (scope Undo to manual tasks; no auto re-detect on actions).

Library (`ui-library` `main`): unchanged at `924d56c`.

---

## Session 3 — Windows Migration + Client Onboarding (2026-12-26)

> **The dev environment moved from macOS to Windows 11.** All paths are now
> `C:\Projects\Laravel\hr-consuming-app` (app) and `C:\Projects\Laravel\ui-library` (package).

### 3.1 Windows migration
- Cloned both repos; `composer.json` path repo → `C:/Projects/Laravel/ui-library`.
- `.env` created (MySQL `honestee`/root, `MAIL_MAILER=smtp` → Mailpit on `127.0.0.1:1025`).
- Databases created: `honestee`, `client_001`–`client_010`, `client_demo`.
- Hosts entries: `hr-consuming-app.test`, `demo.hr-consuming-app.test`, `test-company-1.widelyhr.test`, `test-company-2.widelyhr.test`.
- **Windows-specific fixes (local, in `vendor/` — gitignored):**
  - `TEMP`/`TMP` env vars set to `storage/tmp` (PHP couldn't create temp files → POST data discarded → Livewire 419/HTML errors).
  - `ServeCommand::$passthroughVariables` — added `TEMP`/`TMP` (Laravel strips them on Windows).
  - `server.php` — reverted a local debug hack that wrote to `php://stdout`.

### 3.2 Client (tenant) onboarding — NEW
- **Migration** `2026_12_26_000001_add_onboarding_to_companies_table.php` — adds `onboarding_completed` + `onboarding_completed_at` to `companies`.
- **`Company` model** — `needsOnboarding()` / `markOnboardingComplete()`.
- **`EnsureCompanyOnboarded` middleware** — first-login gate; redirects a `company_admin` to `/getting-started` until their company is set up. Excludes the shared demo, auth screens, and `invitations/accept*`.
- **`/getting-started`** route (`onboarding.client`) — the client onboarding wizard. **`/onboarding` now belongs to the HR employee wizard** (the collision is fixed).
- **`OnboardingWizard`** — functional: company profile, departments, locations, invitations. Restricted to `company_admin`; marks the company onboarded when the invite step completes.
- **`FortifyServiceProvider`** — login redirect sends a new `company_admin` to onboarding (demo excluded).
- **Tests** — `ClientOnboardingTest`; `SignupOnboardingTest` updated.
- **Docs** — `docs/project/onboarding-first-login-analysis.md` (full analysis + business-model alignment).

### 3.3 Provisioning fixes
- **Company replicated to the tenant DB** (step 5c) — FK integrity for departments/locations.
- **HR roles seeded in the tenant DB** (step 6b) — `employee`, `hr_manager`, `supervisor`, `recruiter`, `payroll_officer` (invitation acceptance failed with `RoleDoesNotExist`).
- **Password-reset links** use `http://` + `:8000` in local env.

### 3.4 Queue architecture (multi-tenant)
- **`DB_QUEUE_CONNECTION=central`** — all queued jobs go to the central DB, so a single `worker.sh` process handles every tenant. Documented in `docs/ai-handoff-tenant-middleware.md`.
- **`InvitationMail` (library)** — removed `SerializesModels`; the model is serialized as a plain object so the central worker doesn't try to restore a tenant-owned model by ID.

### 3.5 Commits
**Consuming app (`feature/multitenancy`):** `5281b97` (Windows migration), `7b7946e` (onboarding feature), `d189626`/`310d4d7` (demo exclusions), `bc55146` (http reset links), `925509d` (gitignore), `3ca51f3` (company replication), `ef3fe00` (central queue), `d57af5f` (queue docs), `d20c424` (HR roles), `274ce8c` (gitignore), `6c0a9c0` (wizard role + completion).

**Library (`main`):** `924d56c` (InvitationMail serialization).

### 3.6 Known follow-ups
- Level-2 per-company onboarding (when an admin adds a company).
- Persistent "Getting Started" checklist + progress/resume.
- Sample data / empty-state CTAs.
- Library tour fix (`app_tour.steps` vs `app_tour.workspace`) + re-enable the onboarding task widget.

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
| `feature/multitenancy` | **ACTIVE** — MT + signup + all work | `926a64f` |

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
7. EnsureCompanyOnboarded ← first-login gate (company_admin → /getting-started)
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

### Task 1: Database Pool UI ✅ DONE (commit `726fc7a`)

**Implemented:**
- `app/Http/Controllers/DatabasePoolController.php` — `index()` (stats + table) and `add()` (registers pre-created DB names)
- `resources/views/admin/database-pool.blade.php` — stats cards, low-pool warning (< 5), pool table, "Add to Pool" form, phpMyAdmin SQL generator with copy button
- Routes in `routes/web.php`: GET `/system/database-pool` + POST `/system/database-pool/add` (can:manage_database_pool)
- `DatabasePool` model: `company()` relation, `assignedCount()`, `suggestNextNames()`
- cPanel constraint honored: controller never executes CREATE DATABASE — it registers names the admin created in cPanel and generates the SQL to run in phpMyAdmin

### Task 2: Demo→Signup Conversion ✅ DONE (commit `726fc7a` + library `7014f2b`)

**Implemented:**
- `SignupRequest::convertToSignup(?int $planId, ?string $plainPassword)` — creates a signup request pre-filled from the demo request, generates unique subdomain + random password, dispatches ProvisionAccount, marks the demo request `converted` (new `STATUS_CONVERTED` const)
- Convert button with plan dropdown (defaults to Professional) in `resources/views/admin/signup-requests.blade.php` + Converted tab/badge
- Route POST `/system/signup-requests/{id}/convert` (can:manage_signup_requests) in the library's `src/Core/System/Routes/web.php`
- GET `/system/signup-requests` now supports `?source=` filter and passes active plans to the view
- Fixed `DemoRequestNotification` links: `/admin/signup-requests` → `/system/signup-requests?source=demo`

### Task 3: Shared Demo Environment ✅ DONE (commit `726fc7a`)

**Implemented:**
- `config/tenancy.php`: `demo_subdomain` (default `demo`) + `demo_database` (default `client_demo`)
- `ResolveTenant`: demo subdomain routes directly to the demo database (config-driven, no company lookup)
- `app/Jobs/ResetDemoDatabase.php` — ensures DB exists, drops all tables, re-runs migrations, re-seeds. Scheduled weekly Sunday 03:00 in `routes/console.php`
- `database/seeders/DemoDataSeeder.php` — company, demo@widelyhr.com / demo123 (company_admin with all permissions), 6 departments, 15 employees, 315 attendance records, 3 leave types + 4 requests, 1 payroll run + 15 payslips
- **Verified end-to-end locally:** reset job ran successfully; demo password hash verified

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
# MT tests (includes DemoEnvironmentTest — 108 tests, 168 assertions)
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php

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
config('tenancy.demo_subdomain')             // 'demo' — shared demo subdomain
config('tenancy.demo_database')              // 'client_demo' — demo DB (NOT in pool)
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

**All code work through Phases 1-4 + Platform Staff Roles (A-I) + Handoff v2 Tasks 1-3, plus a full round of end-to-end testing fixes, is complete and pushed.**

- Consuming app: `feature/multitenancy` @ `926a64f` (pushed)
- UI Library: `main` @ `25da86c` (pushed)

**Handoff v2 Tasks 1-3 status:**
1. ✅ Database Pool UI — `/system/database-pool` with stats, low-pool warning, Add-to-Pool form, phpMyAdmin SQL generator
2. ✅ Demo→Signup conversion — Convert button with plan dropdown, `convertToSignup()`, 'converted' status
3. ✅ Shared demo environment — `demo.widelyhr.com` → `client_demo`, weekly reset job, DemoDataSeeder (verified end-to-end locally)

**End-to-end testing fixes (session 2) — all pushed:**

| # | Fix | Files |
|---|-----|-------|
| 1 | `ResolveTenant` prepended to web group (before `StartSession`) — sessions were split across DBs → HTTP 419 on tenant login | `bootstrap/app.php` |
| 2 | `company_admin` created + assigned in the **tenant** DB (was assigned on the main connection only → role-less tenant admins) | `ProvisionAccount.php` |
| 3 | `EnsureModuleDashboardAccess` self-redirect loop guard (role-less users) | `EnsureModuleDashboardAccess.php` |
| 4 | Database-pool routes moved into the library System routes (catch-all was swallowing them → 404) | library `src/Core/System/Routes/web.php` |
| 5 | App notifications are mail-only (Laravel `database` channel was incompatible with the library's `notifications` table) | `LeadNotification`, `RefundApprovalRequest` |
| 6 | Source-aware welcome emails: trial → "log in with your password"; demo-converted → secure "set your password" link | `WelcomeNotification`, `ProvisionAccount`, `converted_from_id` migration |
| 7 | Reset-password form pre-fills email from the link (was blank → HTML5 validation blocked submit) | `vendor/qf/auth/reset-password.blade.php` |
| 8 | Double-submit protection: atomic `pending→processing` claim + `ShouldBeUnique` + idempotency guard + button disable | library routes, `ProvisionAccount`, view |
| 9 | Converted signup starts `processing` (not `pending`) + "Converted" source badge | `SignupRequest`, view |
| 10 | Configurable lead-notification recipients (roles + raw emails); trial signups now notify too | `LeadNotifier`, `LeadNotification`, `config/tenancy.php` |
| 11 | On-demand demo reset command (`php artisan demo:reset [--sync]`) alongside the weekly schedule | `ResetDemoCommand`, `routes/console.php` |
| 12 | Leads bound to the **central** DB — a demo/signup submitted on a tenant subdomain was written to the tenant DB (ResolveTenant switches the default connection). Added a `central` connection; `SignupRequest`/`Plan` use it; `LeadNotifier` queries central users | `config/database.php`, `SignupRequest`, `Plan`, `LeadNotifier` |

**Tests:** 123 tests, 207 assertions — all passing.

**Demo credentials:** demo@widelyhr.com / demo123 (company_admin in client_demo).

> ⚠️ **Always run `php artisan queue:restart` after pulling code changes.** A running worker holds old code — this caused two test failures (missing `company_admin`, and an orphaned tenant user from a retried job).

**Lead notification config:**
```env
TENANCY_LEAD_NOTIFICATION_ROLES="super_admin,platform_admin,sales"
TENANCY_LEAD_NOTIFICATION_EMAILS="sales@widelyhr.com,marketing@widelyhr.com"
```

**Demo environment reset:**
```bash
php artisan demo:reset --sync   # reset + reseed client_demo now
php artisan demo:reset          # queue it (needs a worker)
```
Weekly via scheduler (Sundays 03:00). `client_demo` is a permanent fixture (NOT in `database_pool`).

**Demo environment contents (multi-company group):**
- Parent **Demo Company** + subsidiaries **Demo Foods (Lagos)**, **Demo Logistics (Abuja)**
- `demo@widelyhr.com` / `demo123` — `company_admin` (sees all companies, "All Companies" mode)
- `demo.manager@widelyhr.com` / `demo123` — `hr_manager`, **scoped to the parent** (demonstrates per-company isolation)
- Toggle with `TENANCY_DEMO_MULTI_COMPANY=false` for a single-company demo

**Demo access delivery:**
- A **"Send Demo Access"** action on a demo request (`POST /system/signup-requests/{id}/send-demo-access`, `manage_signup_requests`) emails the prospect the demo URL + shared login. Deliberately **manual** (Sales-triggered) — the shared demo login must NOT be on the public form.
- Config: `TENANCY_DEMO_ACCESS_URL` (optional override), `TENANCY_DEMO_ACCESS_EMAIL`, `TENANCY_DEMO_ACCESS_PASSWORD`.
- Flow: prospect submits `/demo` → internal lead notification → Sales schedules → **Send Demo Access** → guided demo → Convert to Account → own account (set-password email).
- **User guide:** [`docs/user/sales/README.md`](user/sales/README.md) — the lead/demo workflow (buttons, sequence, statuses, FAQ). Also surfaced in-app via a "How this works" panel on `/system/signup-requests`.

> **Seeder note:** the module seeder suite is largely **stubbed** — `JobTitleSeeder` has most titles commented out, `WorkDaySeeder` is a no-op, and `OrganizationSeeder`/`EmployeeWithDependenciesSeeder` are env-gated (local/staging/development only) and create a 5,000-row USD company that conflicts with the demo company. The demo showcase therefore uses the custom `DemoDataSeeder` (NGN / Africa-Lagos, ~15 employees) rather than the module seeders. If you later want to reuse module reference data in the demo, de-stub the seeders and run them after creating the demo company.

**First command after reading:**
```bash
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
git checkout feature/multitenancy
git pull origin feature/multitenancy
php artisan optimize:clear
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php
```
