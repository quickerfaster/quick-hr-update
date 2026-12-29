# AI Handoff — Session 4 Prompt (Ready to Paste)

> **✅ STATUS (2026-12-29): COMPLETED.** Session 4 built the persistent
> Getting Started checklist and physically verified it on `test-company-1`.
> For the current state, commits and next steps see
> `docs/ai-handoff-session-continuation-v2.md` (Session 4 section) and
> `docs/project/getting-started-checklist.md`. This document is kept as the
> historical task brief.
>
> **Paste this entire document into a new AI session to continue development.**
> **Date:** 2026-12-27 · **From:** Windows 11 session (session 3) · **To:** next session

---

## 0. Your role in this session

You are continuing development of **WidelyHR**, a Nigerian HR SaaS. The dev environment is on **Windows 11** at `C:\Projects\Laravel`. The previous session completed the macOS→Windows migration and built the **client (tenant) onboarding** feature. Your **NEXT TASK** is to build a **persistent "Getting Started" checklist with progress/resume** (see §9).

Read this whole document first. Then follow the **Pre-Code Checklist** (§10) before touching anything.

---

## 1. Project Overview

**WidelyHR** — Nigerian HR SaaS with:
- **Laravel 11** backend + the `QuickerFaster/UILibrary` package (a separate repo)
- **Multi-tenant** via subdomain + database-per-client
- **Multi-company** within each client via the `HasCompanyScope` trait
- Deployed on **shared cPanel** (no CLI for the app; a single `worker.sh` cron runs the queue)

### Repositories (GitHub)

| Repo | URL | Active branch | Latest commit |
|------|-----|---------------|---------------|
| **UI Library** (package) | `https://github.com/quickerfaster/ui-library.git` | `main` | `924d56c` |
| **HR Consuming App** | `https://github.com/quickerfaster/quick-hr-update.git` | `feature/multitenancy` | `dd22c6f` |

> ⚠️ **`main` on the consuming app is production and must stay multi-tenancy-free.** All work happens on `feature/multitenancy`. The **library's** `main` is its active branch.

### Windows layout

```
C:\Projects\Laravel\
  ├─ ui-library\          (the package)
  └─ hr-consuming-app\    (the Laravel app)
```

---

## 2. Windows Environment (already set up)

- **PHP 8.4.29** via Laravel Herd (`C:\Users\hp\.config\herd\bin\php84\php.exe`)
- **Composer 2.11.4**, **Git 2.56.1**
- **MySQL 26.10** (service `MySQL2610`, port 3306, root password `Honestee`)
- **Mailpit** on `127.0.0.1:1025` (SMTP) / `127.0.0.1:8025` (web UI)
- **Hosts entries:** `hr-consuming-app.test`, `demo.hr-consuming-app.test`, `test-company-1.widelyhr.test`, `test-company-2.widelyhr.test`

### Windows-specific fixes (local, in `vendor/` — gitignored)
These are **not** in the repo; they exist only on this machine:
1. **`TEMP`/`TMP` env vars** set to `C:\Projects\Laravel\hr-consuming-app\storage\tmp` (via `setx`). Without them PHP can't create temp files → POST data discarded → Livewire 419/HTML errors.
2. **`ServeCommand::$passthroughVariables`** — added `TEMP`/`TMP` (Laravel strips them on Windows).
3. **`server.php`** — reverted a local debug hack that wrote to `php://stdout`.

> If the app misbehaves after a fresh clone, re-apply these. They are **local-dev only** — the cPanel deployment uses nginx/Apache, not `artisan serve`.

### Run the app
```powershell
cd C:\Projects\Laravel\hr-consuming-app
php artisan serve --host=0.0.0.0 --port=8000     # app
php artisan queue:work                            # REQUIRED for provisioning + mail (separate terminal)
```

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
| `src/Mail/InvitationMail.php` | Invitation email (does NOT use `SerializesModels` — tenant-safe) |
| `src/Services/Invitations/InvitationService.php` | Invitation create/accept/resend |
| `src/Http/Livewire/Invitations/AcceptInvitation.php` | Invitation accept + post-acceptance redirect |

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
7. EnsureCompanyOnboarded ← first-login gate (company_admin → /getting-started)
```
> **`ResolveTenant` MUST run before `StartSession`** (it's `prependToGroup('web', …)`). If appended, sessions split across DBs → HTTP 419 on tenant login.

### Queue architecture (multi-tenant)
- **`DB_QUEUE_CONNECTION=central`** in `.env` — all queued jobs go to the **central** DB, so a single `worker.sh` process handles every tenant.
- Jobs that need tenant data must **switch the DB themselves** in `handle()` (see `ProvisionAccount`).
- Mailables/jobs must **not** serialize tenant-owned models by ID (`SerializesModels`) — the central worker can't restore them. See `InvitationMail` for the pattern.
- Full details: `docs/ai-handoff-tenant-middleware.md` → "Queue Architecture (Multi-Tenant)".

---

## 5. What Was Achieved (Session 3)

### 5.1 Windows migration
- Cloned both repos; `composer.json` path repo → `C:/Projects/Laravel/ui-library`.
- `.env` created (MySQL `honestee`/root, `MAIL_MAILER=smtp` → Mailpit `127.0.0.1:1025`).
- Databases: `honestee`, `client_001`–`client_010`, `client_demo`.
- Hosts entries added.
- **Verification:** `OK (130 tests, 234 assertions)`.

### 5.2 Client (tenant) onboarding — NEW
- **Migration** `2026_12_26_000001_add_onboarding_to_companies_table.php` — `onboarding_completed` + `onboarding_completed_at` on `companies`.
- **`Company` model** — `needsOnboarding()` / `markOnboardingComplete()`.
- **`EnsureCompanyOnboarded` middleware** — first-login gate; redirects a `company_admin` to `/getting-started` until their company is set up. Excludes the shared demo, auth screens, and `invitations/accept*`.
- **`/getting-started`** route (`onboarding.client`) — the client onboarding wizard. **`/onboarding` now belongs to the HR employee wizard** (the route collision is fixed).
- **`OnboardingWizard`** — functional: company profile, departments, locations, invitations. Restricted to `company_admin`; marks the company onboarded when the invite step completes.
- **`FortifyServiceProvider`** — login redirect sends a new `company_admin` to onboarding (demo excluded).
- **Tests** — `ClientOnboardingTest`; `SignupOnboardingTest` updated.
- **Docs** — `docs/project/onboarding-first-login-analysis.md` (full analysis + business-model alignment).

### 5.3 Provisioning fixes
- **Company replicated to the tenant DB** (step 5c) — FK integrity for departments/locations.
- **HR roles seeded in the tenant DB** (step 6b) — `employee`, `hr_manager`, `supervisor`, `recruiter`, `payroll_officer`.
- **Password-reset links** use `http://` + `:8000` in local env.

### 5.4 Queue architecture
- **`DB_QUEUE_CONNECTION=central`** — single worker for all tenants.
- **`InvitationMail` (library)** — removed `SerializesModels` (tenant-safe).

### 5.5 Verified working
- **Trial flow:** signup → approve → provision → welcome email → first login → onboarding wizard → dashboard.
- **Demo flow:** demo request → send demo access → convert → provision → set-password link → first login → onboarding.
- **Invitation flow:** invite → email → accept → password → HR employee onboarding.

### 5.6 Commits
**Consuming app (`feature/multitenancy`):** `5281b97`, `7b7946e`, `d189626`, `310d4d7`, `bc55146`, `925509d`, `3ca51f3`, `ef3fe00`, `d57af5f`, `d20c424`, `274ce8c`, `6c0a9c0`, `dd22c6f`.

**Library (`main`):** `924d56c`.

---

## 6. Key Files Inventory (consuming app)

| File | Purpose |
|------|---------|
| `app/Http/Middleware/ResolveTenant.php` | DB switch only (prepended to web) |
| `app/Http/Middleware/EnsureCompanyOnboarded.php` | First-login onboarding gate |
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
| `app/Http/Livewire/OnboardingWizard.php` | **Client onboarding wizard** (company_admin only) |
| `app/Modules/Hr/Models/Company.php` | Company model (+ onboarding helpers) |
| `app/Modules/Hr/Providers/HrsCompanyProvider.php` | Company resolution (`canViewAllCompanies`) |
| `config/tenancy.php` | Central domains, demo config, lead notifications, refund threshold |
| `config/database.php` | `mysql` (switched) + `central` (always main DB) |
| `config/queue.php` | `DB_QUEUE_CONNECTION` support |
| `database/seeders/DemoDataSeeder.php` | Demo data (multi-company group) |
| `resources/views/admin/signup-requests.blade.php` | Lead admin page |
| `resources/views/admin/database-pool.blade.php` | Pool + demo reset page |
| `resources/views/livewire/onboarding-wizard.blade.php` | Client onboarding wizard view |
| `worker.sh` | cPanel queue worker (single process, lock file) |

### Docs inventory
| File | Content |
|------|---------|
| `docs/ai-handoff-session-continuation-v2.md` | **Primary handoff** — full state + session-3 section |
| `docs/ai-handoff-tenant-middleware.md` | MT infrastructure reference (+ queue architecture) |
| `docs/ai-handoff-platform-staff-roles.md` | Platform staff roles |
| `docs/ai-handoff-demo-strategy.md` | Demo strategy + pool recommendations |
| `docs/project/onboarding-first-login-analysis.md` | **Onboarding analysis** (current flow, gaps, recommendations, business-model alignment) |
| `docs/local-test-checklist.md` | Local test checklist (Steps 0–6) |
| `docs/staging-test-checklist.md` | Staging checklist |
| `docs/user/sales/README.md` | Lead/demo workflow guide |
| `docs/user/platform-staff-roles.md` | Platform staff ops guide |
| Library: `docs/consuming-app/multi-tenancy.md`, `docs/consuming-app/multi-tenancy-vs-multi-company.md` | MT vs multi-company |

---

## 7. Demo Credentials

- Admin (sees all companies): `demo@widelyhr.com` / `demo123`
- Scoped manager (one company): `demo.manager@widelyhr.com` / `demo123`
- URL: `demo.hr-consuming-app.test:8000` (or `demo.widelyhr.test`)

---

## 8. Key Config Keys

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

---

## 9. NEXT TASK — Persistent "Getting Started" Checklist with Progress/Resume

**Goal:** Replace the one-shot client onboarding wizard with (or add alongside it) a **persistent, resumable "Getting Started" checklist** that a new tenant admin sees on their dashboard until setup is complete.

### Why
The current onboarding is a **linear wizard** (`/getting-started`) that the admin completes in one sitting. Best practice (BambooHR, Gusto, Rippling) is a **persistent checklist** that:
- Shows on the dashboard with a **progress %**.
- Lets the admin **skip** steps and **resume** later.
- Tracks completion **per company** (tenant-level).
- Ends in a **first win** (e.g. first payroll preview / sample data).

### What to build
1. **Persistence** — a `company_onboarding_tasks` table (or a JSON column on `companies`) tracking each task's status (`pending` / `completed` / `skipped`) per company.
2. **Task definitions** — config-driven (e.g. `config/onboarding.php`): company profile, structure, invite/import employees, policies, first win.
3. **A checklist widget** — a Livewire component on the admin dashboard showing tasks + progress + CTAs. Reuse the library's `OnboardingWidgetProcessor` if suitable, or build an app-level component.
4. **Resume** — the checklist links to each task; completing a task updates its status; the progress bar reflects it.
5. **Gate integration** — the existing `EnsureCompanyOnboarded` gate should consider the checklist (e.g. redirect to the dashboard with the checklist visible, rather than a blocking wizard — or keep the wizard for the first run and the checklist for the rest).
6. **Tests** — structure-based tests matching the repo style (`tests/Unit/`).

### Reference
- `docs/project/onboarding-first-login-analysis.md` §7–§11 (recommendations, competitor comparison, business-model alignment).
- The existing `OnboardingWizard` (`app/Http/Livewire/OnboardingWizard.php`) — reuse its step logic.
- The library's `src/Widgets/OnboardingWidgetProcessor.php` and `src/Http/Livewire/SetupChecklist.php` (note: the library's `app_setup.php` config is incomplete — see the analysis doc).

### Constraints
- **cPanel-safe** — web-based, no CLI.
- **Tenant-scoped** — per company.
- **Do NOT break** the existing 130-test verification suite.

---

## 10. Pre-Code Checklist

- [ ] Read this entire document
- [ ] Confirm branch: `git branch --show-current` → `feature/multitenancy` (consuming app)
- [ ] Confirm the library is on `main` and the Composer path repo points to `C:/Projects/Laravel/ui-library`
- [ ] `php artisan optimize:clear`
- [ ] Run the 3 test files → expect **OK (130 tests, 234 assertions)**
- [ ] Read `docs/ai-handoff-session-continuation-v2.md` (primary handoff)
- [ ] Read `docs/project/onboarding-first-login-analysis.md` (onboarding analysis)
- [ ] Read `app/Http/Livewire/OnboardingWizard.php` (existing wizard)
- [ ] Read `app/Http/Middleware/EnsureCompanyOnboarded.php` (the gate)
- [ ] Read the library's `docs/consuming-app/multi-tenancy.md`

## 11. Post-Code Checklist

- [ ] `php artisan optimize:clear`
- [ ] Run the 3 test files (all pass)
- [ ] Verify the consuming app's `main` branch is NOT affected
- [ ] Commit with a descriptive message referencing this handoff
- [ ] Push to `feature/multitenancy` (consuming app) / `main` (library)
- [ ] **`php artisan queue:restart`** after code changes (a running worker holds old code)
- [ ] Update this handoff document if significant changes were made

---

## 12. Quick Reference

### Test command
```powershell
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php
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
