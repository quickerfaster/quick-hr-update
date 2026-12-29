# Getting Started Checklist (Client Onboarding)

> **Type:** Feature reference
> **Date:** 2026-12-27 (updated 2026-12-29)
> **Branch:** `feature/multitenancy` (consuming app)
> **Status:** Implemented and physically verified on the local tenant `test-company-1`
> **Audience:** Tenant admins (`company_admin`) and developers maintaining client onboarding

---

## 1. What it is

A persistent, resumable **"Getting Started" checklist** shown at the top of the
admin dashboard (`/admin/dashboard`) for a new tenant admin. It tracks setup
progress per company, lets the admin **skip** a step and **resume** later, and
disappears once every task is completed or skipped.

The previous linear wizard at `/getting-started` (`onboarding.client`) still
exists as an optional guided walkthrough — linked from the checklist — and now
records progress into the same checklist instead of marking onboarding complete
prematurely.

```
Signup / convert  ──►  ProvisionAccount  ──►  First login
                                                  │
                                                  ▼
                               /admin/dashboard  +  Getting Started checklist
                               ├─ Complete your company profile   → /getting-started
                               ├─ Add departments & locations     → /hr/departments
                               ├─ Invite or import employees      → /hr/invitations
                               ├─ Set up your company policies    → /hr/company-policies
                               └─ Explore your HR dashboard       → /hr/dashboard
                                                  │
                              all completed or skipped
                                                  ▼
                              companies.onboarding_completed = true
```

---

## 2. Task definitions — `config/onboarding.php`

Tasks are config-driven. Each definition supports:

| Key | Purpose |
|-----|---------|
| `title` | Headline shown in the checklist |
| `description` | Supporting copy |
| `icon` | Font Awesome class |
| `cta` | CTA button label |
| `route` | Named route the CTA links to |
| `order` | Sort order (ascending) |
| `skippable` | Whether "Skip" is offered (`first_win` is non-skippable) |
| `detect` | Auto-detection strategy: `company_profile`, `structure`, `people`, `policies`, `manual` |

`ONBOARDING_CHECKLIST_ENABLED` can turn the widget off entirely.

---

## 3. Persistence — `company_onboarding_tasks`

| Column | Notes |
|--------|-------|
| `company_id` | Tenant company (indexed) |
| `task_key` | Task key from config |
| `status` | `pending` / `completed` / `skipped` |
| `completed_at` | Timestamp when completed |
| `skipped_at` | Timestamp when skipped |

`unique(company_id, task_key)` — one row per task per company.

**Where it lives:** the table is created wherever migrations run (central and
tenant DBs), but `App\Models\CompanyOnboardingTask` always reads/writes through
the **central** connection — mirroring `companies.onboarding_completed`, which
is the authoritative onboarding flag on the central company registry.

---

## 4. Service — `App\Services\Onboarding\CompanyOnboardingChecklist`

| Method | Behaviour |
|--------|-----------|
| `forCompany(Company)` / `forUser($user)` | Resolve a checklist for a company (central lookup) |
| `start()` | Create pending rows for every configured task (idempotent) |
| `sync()` | Apply auto-detection, persist completions, mark the company onboarded when resolved |
| `tasks()` | Definitions merged with status, resolved CTA URL and `auto` (whether the task is auto-detected vs manual) |
| `progress()` | `completed`, `skipped`, `pending`, `total`, `percent` (percent = completed / total) |
| `isResolved()` | Every task is `completed` or `skipped` |
| `hasStarted()` | Task rows exist (admin has seen the checklist or opened the wizard) |
| `complete($key)` / `skip($key)` / `reopen($key)` | Status transitions (`skip` is refused for non-skippable tasks) |

Auto-detection completes tasks from data set up through the normal UI:

- `company_profile` — company has a physical address set (signup email/phone
  alone do not count).
- `structure` — a department or location exists for the company (tenant DB).
- `people` — an invitation or employee exists for the company (tenant DB).
- `policies` — a company policy exists (tenant DB).
- `first_win` — manual only.

Detection failures (e.g. missing table) are caught and reported, never breaking
the dashboard.

---

## 5. Widget — `App\Http\Livewire\CompanyOnboardingChecklist`

Rendered on the admin dashboard above the dashboard widget grid:

```blade
<livewire:company-onboarding-checklist />
```

- Only visible to a `company_admin` with a company.
- Never shown on the shared demo subdomain.
- Hidden once resolved.
- Actions: **Mark done**, **Skip**, **Resume**, **Undo** — plus a CTA link per task.
  - **Undo** is only offered for **manual** tasks (e.g. `first_win`). Tasks
    completed by **auto-detection** show an "Auto-detected" label instead,
    because their data still exists and a reopen would immediately re-complete.
  - Auto-detection runs on initial component mount only; user actions
    (complete / skip / reopen) reload state without re-syncing.
- Links to the guided wizard (`onboarding.client`).

View: `resources/views/livewire/company-onboarding-checklist.blade.php`.

---

## 6. Gate & login integration

### `EnsureCompanyOnboarded`

1. Company already onboarded → pass.
2. Checklist resolved → mark `companies.onboarding_completed` and pass.
3. Checklist started (rows exist) → pass; the admin navigates freely while the
   dashboard widget keeps tracking progress.
4. Not yet started → redirect to `admin.dashboard` (checklist visible).

The dashboard, `/getting-started`, auth screens, invitation-accept routes and
the shared demo subdomain are never gated.

### `FortifyServiceProvider::adminLanding`

A new tenant admin lands on `/admin/dashboard` (checklist visible). If the
checklist is already resolved, the company is marked onboarded.

---

## 7. Guided wizard integration

`App\Http\Livewire\OnboardingWizard` (served at `/getting-started`) maps its
steps to checklist tasks:

| Wizard action | Checklist effect |
|---------------|------------------|
| `saveProfile()` | `company_profile` → completed |
| `saveStructure()` | `structure` → completed |
| `skipStructure()` | `structure` → skipped |
| `sendInvites()` | `people` → completed |
| `skipInvites()` | `people` → skipped |

Opening the wizard calls `start()` (counts as started). The wizard no longer
marks the company onboarded on its own — the remaining tasks (`policies`,
`first_win`) stay on the dashboard checklist.

---

## 8. Tests

- `tests/Unit/CompanyOnboardingChecklistTest.php` — config, migration, model,
  service, widget (including scoped Undo / `auto` flag), view, dashboard
  integration, gate/Fortify/wizard wiring.
- `tests/Unit/ClientOnboardingTest.php` — updated for the checklist-aware gate
  and dashboard landing.
- `tests/Unit/CompanyPolicyFormTest.php` — regression test for the Company
  Policy form's `company_id` field in All Companies mode.

Structure-based tests matching the repo style (no Laravel boot). The service
can be exercised transactionally against the live local DB.

Current suites: **OK (130 tests, 234 assertions)** (tenant/demo) +
**OK (46 tests, 215 assertions)** (onboarding, policy form, cPanel naming, tenant-host redirect).

---

## 9. Key files

| File | Role |
|------|------|
| `config/onboarding.php` | Task definitions |
| `database/migrations/2026_12_27_000001_create_company_onboarding_tasks_table.php` | Persistence table |
| `app/Models/CompanyOnboardingTask.php` | Central-connection model |
| `app/Services/Onboarding/CompanyOnboardingChecklist.php` | Checklist logic |
| `app/Http/Livewire/CompanyOnboardingChecklist.php` | Dashboard widget |
| `resources/views/livewire/company-onboarding-checklist.blade.php` | Widget markup |
| `resources/views/vendor/qf-core/admin/dashboard.blade.php` | Widget placement (published `qf-core::admin.dashboard` override) |
| `app/Http/Middleware/EnsureCompanyOnboarded.php` | Gate |
| `app/Providers/FortifyServiceProvider.php` | Login landing |
| `app/Http/Livewire/OnboardingWizard.php` | Guided wizard task sync |
| `app/Modules/Policies/Data/company_policy.php` | Policy form `company_id` field + Company group |
| `app/Modules/Policies/Models/CompanyPolicy.php` | `company_id` creating fallback |
| `scripts/clear-tenant-model-config-cache.php` | Clears cached Data configs in every tenant DB |

---

## 10. Troubleshooting & gotchas

### Published `qf-core` view overrides
The `qf-core` view namespace root is `resources/views/vendor/qf-core`, so the
admin-dashboard override must be at:

```
resources/views/vendor/qf-core/admin/dashboard.blade.php   ✅ used
resources/views/vendor/qf-core/admin/admin/dashboard.blade.php   ❌ ignored
```

The older published copies one level too deep are **not** picked up by the view
finder — the library's `Core/Admin/Resources/views/admin/dashboard.blade.php` is
used instead.

### Tenant-side config cache (`CACHE_STORE=database`)
On a tenant subdomain the database cache store points at the **tenant DB**
(`client_XXX.cache`), and `ModelConfigRepository` caches `Data/*.php` configs
for 24 hours. `php artisan optimize:clear` in CLI only clears the central
`honestee` cache. After changing a `Data/*.php` config (for example
`policies.company_policy`), clear the tenant caches:

```powershell
php scripts/clear-tenant-model-config-cache.php
```

or visit `/clear-cache` on the tenant subdomain. Otherwise the tenant keeps
serving the old cached config (e.g. the Company Policy form keeps hiding
`company_id` and the insert fails with SQL 1364).

### Company Policy save in "All Companies" mode
`company_admin` defaults to All Companies mode (session
`current_company_id = 0`), so `DataTableForm` does not auto-inject
`company_id`. The policy config now declares a `company_id` field + `company`
field group (so the form shows a Company selector) and `CompanyPolicy` has a
`creating` fallback to the authenticated user's company / session company.

### Local test reset helper (gitignored)
`storage/tmp/reset_onboarding_test.php [subdomain] [password]` puts a tenant
back into the "not onboarded" state, clears its checklist rows (central DB) and
optionally resets the tenant users' password:

```powershell
php storage\tmp\reset_onboarding_test.php test-company-1 Test@12345
```

---

## 11. Commit history (Session 4 — consuming app `feature/multitenancy`)

| Commit | Summary |
|--------|---------|
| `0a2af84` | feat: persistent Getting Started checklist with progress/resume |
| `640d576` | fix: detect company profile from physical address, not signup email/phone |
| `0458361` | fix: render checklist from the admin dashboard view the view finder resolves |
| `d5fc893` | fix: declare `company_id` in the policy form + model fallback |
| `f510007` | chore: helper to clear tenant-side model config cache + docs |
| `9d55657` | fix: scope checklist Undo to manual tasks; no auto re-detect on user actions |

Library (`ui-library` `main`): unchanged at `924d56c`.
