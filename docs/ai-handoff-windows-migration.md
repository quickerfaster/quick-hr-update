# AI Handoff — Windows Migration + Onboarding Inspection

> **Paste this entire document into a new AI session to continue development.**
> **Date:** 2026-12-26 · **From:** macOS session · **To:** Windows 11 session

---

## 0. Your role in this session

You are continuing development of **WidelyHR**, a Nigerian HR SaaS. This session has **two parts**:

1. **Migrate the dev environment** from macOS to Windows 11 (clone repos, fix paths, set up DB).
2. **Inspect the existing onboarding code** — what happens when a client signs up and logs in for the first time.

Read this whole document first. Then follow the **Pre-Code Checklist** before touching anything.

---

## 1. Project Overview

**WidelyHR** — Nigerian HR SaaS with:
- **Laravel 11** backend + the `QuickerFaster/UILibrary` package (a separate repo)
- **Multi-tenant** via subdomain + database-per-client
- **Multi-company** within each client via the `HasCompanyScope` trait

### Repositories (GitHub)

| Repo | URL | Active branch | Latest commit |
|------|-----|---------------|---------------|
| **UI Library** (package) | `https://github.com/quickerfaster/ui-library.git` | `main` | `9853de6` |
| **HR Consuming App** | `https://github.com/quickerfaster/quick-hr-update.git` | `feature/multitenancy` | `ca65130` |

> ⚠️ **`main` on the consuming app is production and must stay multi-tenancy-free.** All work happens on `feature/multitenancy`. The **library's** `main` is its active branch (it already contains platform-roles + system routes work).

### Target Windows layout

```
C:\Projects\Laravel\
  ├─ ui-library\          (the package)
  └─ hr-consuming-app\    (the Laravel app)
```

---

## 2. Part 1 — Windows Migration

### 2.1 Prerequisites (already installed per the user)
- PHP 8.4 (on PATH — verify `php -v`)
- MySQL (running — note the root password)
- Composer (verify `composer -V`)
- VS Code + the ZooCode extension

### 2.2 Clone the repos
```powershell
mkdir C:\Projects\Laravel
cd C:\Projects\Laravel
git clone https://github.com/quickerfaster/ui-library.git
git clone https://github.com/quickerfaster/quick-hr-update.git hr-consuming-app
cd hr-consuming-app
git checkout feature/multitenancy
```

### 2.3 ⚠️ CRITICAL — fix the Composer path repository
The consuming app's `composer.json` points the library path repo at the **macOS** path. On Windows this must change:

```json
"repositories": [
    {
        "type": "path",
        "url": "C:/Projects/Laravel/ui-library",
        "options": { "symlink": true }
    }
]
```

Then:
```powershell
composer install
```
> On Windows, `symlink: true` may require **Developer Mode** enabled (Settings → System → For developers) or running the terminal as Administrator. If symlinks fail, set `"symlink": false` (Composer will mirror the package instead — you'll then need `composer update quickerfaster/ui-library` after library edits).

### 2.4 Environment file
Copy `.env.example` → `.env` and set (Windows values):
```env
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=honestee
DB_USERNAME=root
DB_PASSWORD=<your MySQL root password>
QUEUE_CONNECTION=database
MAIL_MAILER=log            # use 'log' locally; SMTP only on staging
TENANCY_APP_DOMAIN=widelyhr.test
TENANCY_DEMO_SUBDOMAIN=demo
TENANCY_DEMO_DATABASE=client_demo
TENANCY_DEMO_MULTI_COMPANY=true
TENANCY_LEAD_NOTIFICATION_ROLES="super_admin,platform_admin"
TENANCY_LEAD_NOTIFICATION_EMAILS=""
```
```powershell
php artisan key:generate
```

### 2.5 Databases
Create the main DB + tenant DBs + demo DB (adjust to your MySQL client):
```sql
CREATE DATABASE honestee;
CREATE DATABASE client_001; CREATE DATABASE client_002; CREATE DATABASE client_003;
CREATE DATABASE client_004; CREATE DATABASE client_005; CREATE DATABASE client_006;
CREATE DATABASE client_007; CREATE DATABASE client_008; CREATE DATABASE client_009;
CREATE DATABASE client_010; CREATE DATABASE client_demo;
```
Then:
```powershell
php artisan migrate --force
php artisan demo:reset --sync      # seeds client_demo (demo company + group + demo logins)
```

### 2.6 Hosts file (for subdomain testing)
Edit `C:\Windows\System32\drivers\etc\hosts` (as Administrator):
```
127.0.0.1 hr-consuming-app.test
127.0.0.1 demo.hr-consuming-app.test
127.0.0.1 test-company-2.widelyhr.test
```
> `localhost`/IPs are always treated as central; tenant routing needs a hostname.

### 2.7 Run
```powershell
php artisan serve --host=0.0.0.0 --port=8000
php artisan queue:work        # separate terminal — REQUIRED for provisioning
```

### 2.8 Verify the migration
```powershell
php artisan optimize:clear
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php
```
**Expected: `OK (130 tests, 234 assertions)`.**

---

## 3. Library Philosophy (UILibrary) — read before changing anything

- The UILibrary is a **Laravel package** providing data tables, dashboards, workflows, navigation, and Livewire components.
- It provides **multi-company** scoping via `CompanyScope` + `HasCompanyScope` (filters by `company_id` from session).
- It does **NOT** handle multi-tenancy (database-per-client) — that's the **consuming app's** responsibility.
- **Key distinction:** Multi-Tenancy (DB-per-client) = consuming app. Multi-Company (`company_id` scope) = library.
- Navigation is config-driven (`Config/navigation.php`).
- The library uses the `CompanyProvider` contract for company resolution.
- The consuming app publishes views to `resources/views/vendor/qf-core/`.
- The library's `src/Core/System/Routes/web.php` contains `/system/*` routes (including a catch-all `/{module}/{view}/{id?}` at the bottom — **new `/system/*` routes must be registered BEFORE it**).

### Library key files
| File | Role |
|------|------|
| `src/Scopes/CompanyScope.php` | Global scope: `WHERE company_id = Session::get('current_company_id')` |
| `src/Traits/HasCompanyScope.php` | Registers CompanyScope |
| `src/Http/Middleware/ResolveCompanyContext.php` | Sets `current_company_id` from `CompanyProvider` |
| `src/Contracts/Navigation/CompanyProvider.php` | Company resolution contract |
| `src/Http/Controllers/OrganizationSwitchController.php` | Company switcher (`POST /switch-company/{id}`) |
| `src/Services/AccessControl/AuthorizationService.php` | `isBypassAllowed()` — configurable bypass roles |
| `src/Core/System/Routes/web.php` | `/system/*` routes (signup-requests, database-pool, demo reset, demo access) |

---

## 4. Multi-Tenancy Architecture (Two-Level Model)

```
Level 1: Database-per-client (ResolveTenant middleware)
        client1.widelyhr.com → client_001 database
        widelyhr.com          → main database (signups, billing, leads)

Level 2: Company scoping within a database (HasCompanyScope)
        client_001 contains: Company "Acme" (id=1), "Acme Subsidiary" (id=2)
        HasCompanyScope filters by company_id from session
```

### Middleware order (`bootstrap/app.php`)
```
1. ResolveTenant          ← PREPENDED to web group (runs BEFORE StartSession) — switches DB
2. qf.track-page-view
3. ImpersonationBanner
4. EnsureModuleDashboardAccess
5. RedirectEssUsersFromAdminViews
6. SetUserTimezone
```
> **`ResolveTenant` MUST run before `StartSession`** (it's `prependToGroup('web', …)`). If appended, sessions split across DBs → HTTP 419 on tenant login.

---

## 5. What's Completed (all pushed)

### Core phases
- **Phase 1** — MT foundation fixes (migrations via `app('migrator')`, `config()` over `env()`, DB transaction, pool locking)
- **Phase 2** — Subdomain-per-client refactor (ResolveTenant = DB switch only)
- **Phase 3** — Hybrid signup flow (`source` column, DemoRequestForm, `/demo`)
- **Phase 4** — Landing page polish
- **Platform Staff Roles (A–I)** — 16 platform permissions, 3 staff roles, `/system/*` gated by `can:permission`, impersonation, refund workflow, auto-seed migrations
- **Handoff v2 Tasks 1–3** — Database Pool UI, Demo→Signup conversion, Shared demo environment

### Session-2 fixes (all pushed)
| # | Fix |
|---|-----|
| 1 | `ResolveTenant` prepended to web group (before `StartSession`) — fixed HTTP 419 on tenant login |
| 2 | `company_admin` created + assigned in the **tenant** DB (was main-only → role-less admins) |
| 3 | `EnsureModuleDashboardAccess` self-redirect loop guard |
| 4 | Database-pool routes moved into the library System routes (catch-all was swallowing them → 404) |
| 5 | App notifications are **mail-only** (Laravel's `database` channel is incompatible with the library's `notifications` table) |
| 6 | Source-aware welcome emails: trial → "log in with your password"; demo-converted → secure "set your password" link |
| 7 | Reset-password form pre-fills email from the link |
| 8 | Double-submit protection: atomic `pending→processing` claim + `ShouldBeUnique` + idempotency guard + button disable |
| 9 | Converted signup starts `processing` (not `pending`) + "Converted" source badge |
| 10 | Configurable lead-notification recipients (`LeadNotifier`); trial signups now notify too |
| 11 | On-demand demo reset (`php artisan demo:reset [--sync]`) + web button |
| 12 | Leads bound to the **central** DB (a demo/signup on a tenant subdomain was written to the tenant DB) |
| 13 | "Send Demo Access" action + templated email (Sales-triggered, hidden after conversion) |
| 14 | Multi-company demo group (parent + 2 subsidiaries) + a scoped `hr_manager` demo login |
| 15 | Lead/demo workflow user guide + in-app "How this works" panel + button tooltips |

**Tests:** 130 tests, 234 assertions — all passing.

---

## 6. Key Files Inventory (consuming app)

| File | Purpose |
|------|---------|
| `app/Http/Middleware/ResolveTenant.php` | DB switch only (prepended to web) |
| `bootstrap/app.php` | ResolveTenant prepended; other web middleware appended |
| `app/Jobs/ProvisionAccount.php` | Provisioning pipeline (idempotent, `ShouldBeUnique`) |
| `app/Jobs/ResetDemoDatabase.php` | Weekly + on-demand demo reset |
| `app/Console/Commands/ResetDemoCommand.php` | `demo:reset` |
| `app/Models/SignupRequest.php` | Leads (central connection; `convertToSignup()`) |
| `app/Models/Plan.php` | Plans (central connection) |
| `app/Models/DatabasePool.php` | DB pool |
| `app/Services/LeadNotifier.php` | Lead notifications (roles + emails, central users) |
| `app/Notifications/LeadNotification.php` | Source-aware lead email |
| `app/Notifications/WelcomeNotification.php` | Trial vs converted welcome email |
| `app/Notifications/DemoAccessNotification.php` | Shared demo credentials email |
| `app/Http/Controllers/DatabasePoolController.php` | Pool UI |
| `app/Http/Controllers/DemoResetController.php` | Web demo reset |
| `app/Http/Controllers/DemoAccessController.php` | Send demo access |
| `app/Http/Livewire/DemoRequestForm.php` | `/demo` form |
| `app/Http/Livewire/SignupWizard.php` | `/signup` wizard |
| `app/Modules/Hr/Providers/HrsCompanyProvider.php` | Company resolution (`canViewAllCompanies`) |
| `config/tenancy.php` | Central domains, demo config, lead notifications, refund threshold |
| `config/database.php` | `mysql` (switched) + `central` (always main DB) |
| `database/seeders/DemoDataSeeder.php` | Demo data (multi-company group) |
| `resources/views/admin/signup-requests.blade.php` | Lead admin page |
| `resources/views/admin/database-pool.blade.php` | Pool + demo reset page |

### Docs inventory
| File | Content |
|------|---------|
| `docs/ai-handoff-session-continuation-v2.md` | **Primary handoff** — full state + session-2 fix table |
| `docs/ai-handoff-tenant-middleware.md` | MT infrastructure reference |
| `docs/ai-handoff-platform-staff-roles.md` | Platform staff roles |
| `docs/ai-handoff-demo-strategy.md` | Demo strategy + pool recommendations |
| `docs/local-test-checklist.md` | Local test checklist (Steps 0–6) |
| `docs/staging-test-checklist.md` | Staging checklist |
| `docs/user/sales/README.md` | **Lead/demo workflow guide** |
| `docs/user/platform-staff-roles.md` | Platform staff ops guide |
| `docs/user/ess/README.md`, `docs/user/clock-app/README.md`, `docs/user/attendance/README.md`, `docs/user/devices/README.md` | Module user guides |
| Library: `docs/consuming-app/multi-tenancy.md`, `docs/consuming-app/multi-tenancy-vs-multi-company.md` | MT vs multi-company |

---

## 7. Pre-Code Checklist

- [ ] Read this entire document
- [ ] Confirm branch: `git branch --show-current` → `feature/multitenancy` (consuming app)
- [ ] Confirm the library is on `main` and the Composer path repo points to `C:/Projects/Laravel/ui-library`
- [ ] `php artisan optimize:clear`
- [ ] Run the 3 test files → expect **OK (130 tests, 234 assertions)**
- [ ] Read `docs/ai-handoff-session-continuation-v2.md` (primary handoff)
- [ ] Read `docs/user/sales/README.md` (lead/demo workflow)
- [ ] Read `app/Jobs/ProvisionAccount.php` (provisioning flow)
- [ ] Read `app/Models/SignupRequest.php` (lead model)
- [ ] Read the library's `docs/consuming-app/multi-tenancy.md`

## 8. Post-Code Checklist

- [ ] `php artisan optimize:clear`
- [ ] Run the 3 test files (all pass)
- [ ] Verify the consuming app's `main` branch is NOT affected
- [ ] Commit with a descriptive message referencing this handoff
- [ ] Push to `feature/multitenancy` (consuming app) / `main` (library)
- [ ] **`php artisan queue:restart`** after code changes (a running worker holds old code — this has caused two test failures)
- [ ] Update this handoff document if significant changes were made

---

## 9. NEXT TASK — Inspect the Client Onboarding Code

**Goal:** Understand and document what happens when a **client signs up and logs in for the first time** — i.e. the **onboarding** experience.

**What to investigate:**
1. **Post-signup onboarding** — after a signup is approved/provisioned, what does the client see on first login? Is there a setup wizard / checklist / tour?
   - Look for: `resources/views/onboarding.blade.php`, `app/Http/Livewire/...` onboarding components, the library's `SetupWizard` (`src/Http/Livewire/Wizards/SetupWizard.php`), `src/Core/Common/Config/app_onboarding.php`, `app_setup.php`, `app_tour.php`.
   - The library has `src/Http/Livewire/Wizards/SetupWizard.php` and a `/setup/wizard` route.
2. **First-login redirect** — where does a newly provisioned `company_admin` land? (See `app/Providers/FortifyServiceProvider.php` → `/admin/dashboard`.)
3. **Onboarding checklist / tasks** — `OnboardingTaskSeeder`, any `onboarding` widgets (`src/Resources/views/widgets/onboarding.blade.php`), `setup-checklist.blade.php`.
4. **What's missing** — gaps between the current onboarding and a good first-run experience (company profile, invite employees, set policies, etc.).

**Deliverable:** a written analysis (a new doc, e.g. `docs/project/onboarding-first-login-analysis.md`) covering:
- The current first-login flow (step by step, with file references)
- What onboarding exists vs. what's missing
- Recommendations (prioritised)

**Do NOT change code in this task** — it's an inspection/analysis task. Produce the analysis doc, then propose next steps.

---

## 10. Quick Reference

### Test command
```powershell
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php
```

### Demo credentials
- Admin (sees all companies): `demo@widelyhr.com` / `demo123`
- Scoped manager (one company): `demo.manager@widelyhr.com` / `demo123`
- URL: `demo.hr-consuming-app.test` (or `demo.widelyhr.test`)

### Key config keys
```php
config('tenancy.central_domains')            // central domain list
config('tenancy.demo_subdomain')             // 'demo'
config('tenancy.demo_database')              // 'client_demo'
config('tenancy.demo_multi_company')         // true
config('tenancy.demo_access_email')          // 'demo@widelyhr.com'
config('tenancy.lead_notification_roles')    // ['super_admin','platform_admin']
config('tenancy.lead_notification_emails')   // []
config('ui-library.authorization.bypass_roles') // ['super_admin','company_admin']
```

### Git
```powershell
git branch --show-current          # feature/multitenancy
git add -A ; git commit -m "feat: ..." ; git push origin feature/multitenancy
# NEVER merge feature/multitenancy into main until ready
# NEVER force-push main
```

### First command after reading
```powershell
cd C:\Projects\Laravel\hr-consuming-app
git checkout feature/multitenancy
git pull origin feature/multitenancy
php artisan optimize:clear
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php
```
