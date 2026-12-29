# Onboarding & First-Login Analysis — WidelyHR

> **Type:** Inspection / analysis (written 2026-12-26 before fixes)
> **Date:** 2026-12-26 · **Status updated:** 2026-12-29
> **Branch:** `feature/multitenancy` (consuming app) · `main` (ui-library)
> **Scope:** What happens when a **client signs up and logs in for the first time** — the onboarding experience — plus recommendations grounded in best practice, user expectations, and competitor approaches.
>
> **Status (2026-12-29):** Most P0/P1 items below have been fixed in Sessions 3–4
> (first-login gate, `/onboarding` collision, functional wizard, persistent
> Getting Started checklist on the admin dashboard, Fortify landing, welcome
> email copy). See **§13 Resolution status** for the per-defect breakdown and
> the remaining open items.

---

## 1. Executive summary

WidelyHR has **two completely separate "onboarding" systems**, and the one a **new client admin** needs is the one that is **not wired up**:

| Concept | Audience | State |
|---|---|---|
| **Client / tenant onboarding** (new company admin's first run) | The person who signed up | **Stub / broken / unreachable** |
| **Employee onboarding** (new hire self-service) | Invited employees | **Fully built — but its route is shadowed** |

Concretely, today a newly provisioned `company_admin`:

1. Signs up → a `SignupRequest` is stored as `pending` (manual review, "within 24 hours").
2. An admin approves/converts it → `ProvisionAccount` job creates the company, user, role, subscription and emails a welcome.
3. Logs in → **redirected straight to `/admin/dashboard`** (a platform user/role/permission screen).
4. Sees **no setup wizard, no checklist, no tour, no "getting started" guidance**.

The scaffolding for a great first-run experience exists (a 4-step client wizard, a library setup wizard + checklist, a Driver.js tour, a Spatie-Onboard task list, an onboarding widget) but **every piece is either a stub, misconfigured, disabled, or shadowed by a route collision**.

**Headline defects:**
- **No first-login onboarding gate** — new admins land on the admin dashboard.
- **`/onboarding` route collision** — a public stub overwrites the HR employee-onboarding wizard (`hr.onboarding.wizard` is missing from the route table).
- **The client onboarding wizard saves nothing** (`OnboardingWizard::complete()` is a no-op).
- **The library setup checklist/wizard and tour are misconfigured** (config keys don't match what the code reads).
- **The onboarding task widget is commented out** in the layouts.

---

## 2. Method

- Static inspection of the consuming app (`hr-consuming-app/`) and the package (`ui-library/`).
- Ground-truth route table via `php artisan route:list`.
- No code was modified; this document is the deliverable.

---

## 3. Two distinct "onboarding" concepts (disambiguation)

This is the single most important thing to understand before changing anything.

### 3.1 Client / tenant onboarding (the gap)
The **company admin** who signs up needs to: set up the company profile, branding, structure (departments/locations), invite/import employees, and configure policies — then reach first value (e.g. first attendance/payroll).

- App-level: [`app/Http/Livewire/OnboardingWizard.php`](../app/Http/Livewire/OnboardingWizard.php) + [`resources/views/onboarding.blade.php`](../resources/views/onboarding.blade.php) + [`resources/views/livewire/onboarding-wizard.blade.php`](../resources/views/livewire/onboarding-wizard.blade.php)
- Library-level: `SetupWizard`, `SetupChecklist`, `app_setup.php`, `app_onboarding.php`, `app_tour.php`

### 3.2 Employee onboarding (built, but shadowed)
The **new hire** (invited employee) needs to complete their employee record, profile, bank details, documents, preferences, and acknowledge policies.

- [`app/Modules/Hr/Http/Livewire/Onboarding/EmployeeOnboardingWizard.php`](../app/Modules/Hr/Http/Livewire/Onboarding/EmployeeOnboardingWizard.php) — a real, working 6-step wizard.
- Config: [`app/Modules/Hr/Config/onboarding.php`](../app/Modules/Hr/Config/onboarding.php)
- Steps: `Step1EmployeeRecord` … `Step6CompanyPolicies` under `app/Modules/Hr/Http/Livewire/Onboarding/Steps/`.

> ⚠️ Both are exposed at the **same URI `/onboarding`** — see defect **D2**.

---

## 4. Current first-login flow (step by step)

### 4.1 Signup (self-service trial)
- Route: `GET /signup` → [`routes/web.php:91`](../routes/web.php:91) → `view('signup')`.
- Component: [`app/Http/Livewire/SignupWizard.php`](../app/Http/Livewire/SignupWizard.php) — 4 steps (plan → company → admin → review).
- On submit ([`SignupWizard::submit()`](../app/Http/Livewire/SignupWizard.php:108)):
  - Creates a `SignupRequest` with `status = 'pending'`, `source = 'signup'`.
  - Notifies internal leads via `LeadNotifier`.
  - Shows: *"We will set up your account and contact you within 24 hours."*
- **There is no instant provisioning** — signup is a lead, not an account.

### 4.2 Approval / conversion → provisioning
- Admin acts on `/system/signup-requests` (approve, or convert a demo request).
- [`app/Jobs/ProvisionAccount.php`](../app/Jobs/ProvisionAccount.php) (queued, `ShouldBeUnique`, idempotent) then:
  1. Claims a database from the pool.
  2. Runs migrations on the tenant DB.
  3. Creates the `companies` row (main DB).
  4. Creates the admin `users` row (main DB) **and replicates it into the tenant DB**.
  5. Assigns `company_admin` in **both** DBs.
  6. Creates a `Subscription` (only if `plan_id` set).
  7. Marks the pool DB `assigned`; sets signup `approved`.
  8. Sends [`WelcomeNotification`](../app/Notifications/WelcomeNotification.php).
- **No onboarding state is created** — no "setup pending" flag, no checklist rows, no first-login marker.

### 4.3 Welcome email
[`WelcomeNotification`](../app/Notifications/WelcomeNotification.php) has two flavours:
- **Trial** (self-service): "log in with the email and password you chose" + a portal link.
- **Admin-provisioned** (demo→signup): a secure "set your password" link.

Neither links to an onboarding wizard or checklist. The trial email lists *"prepare your employee list / gather policies / download the Clock App"* as plain text — good intent, but not actionable in-app.

### 4.4 First login → where the user lands
[`app/Providers/FortifyServiceProvider.php:57`](../app/Providers/FortifyServiceProvider.php:57) defines the `LoginResponse`:

| Role | Redirect |
|---|---|
| `employee` (ESS, not admin) | `/hr/my-portal` |
| `super_admin`, `company_admin` | **`/admin/dashboard`** |
| `payroll_officer` (if module enabled) | `/payroll/dashboard` |
| `hr_manager` | `/hr/dashboard` |
| default | `/hr/my-portal` |

**A brand-new `company_admin` lands on `/admin/dashboard`** — a platform user/role/permission screen — with **no onboarding gate, no wizard, no checklist, no tour**.

> Note: the library `/home` route ([`ui-library/src/Routes/web.php:46`](../../ui-library/src/Routes/web.php:46)) *also* redirects `admin`/`company_admin` to `/admin/dashboard`, so the "getting started" cards in [`resources/views/vendor/qf/home.blade.php`](../resources/views/vendor/qf/home.blade.php) are **never seen by a company admin**.

### 4.5 What the user actually sees
- `/admin/dashboard` — admin panel (users, roles, permissions).
- A Driver.js tour *may* fire (see D6 — it has no steps).
- Nothing else.

---

## 5. Inventory of onboarding machinery (what exists)

### 5.1 App-level (consuming app)
| File | Role | State |
|---|---|---|
| [`app/Http/Livewire/OnboardingWizard.php`](../app/Http/Livewire/OnboardingWizard.php) | 4-step client wizard (Company Profile, Departments & Locations, Invite Employees, Done) | **Stub** — `complete()` saves nothing |
| [`resources/views/onboarding.blade.php`](../resources/views/onboarding.blade.php) | Standalone page hosting the wizard | Public, no auth |
| [`resources/views/livewire/onboarding-wizard.blade.php`](../resources/views/livewire/onboarding-wizard.blade.php) | Wizard markup | Present |
| [`routes/web.php:124`](../routes/web.php:124) | `GET /onboarding` → `view('onboarding')` | **Public, no auth, collides with HR wizard** |
| [`app/Http/Livewire/SignupWizard.php`](../app/Http/Livewire/SignupWizard.php) | Signup (pre-account) | Working |
| [`app/Jobs/ProvisionAccount.php`](../app/Jobs/ProvisionAccount.php) | Provisioning | Working |
| [`app/Notifications/WelcomeNotification.php`](../app/Notifications/WelcomeNotification.php) | Welcome email | Working (no onboarding link) |

### 5.2 Library-level (ui-library)
| File | Role | State |
|---|---|---|
| `src/Http/Livewire/Wizards/SetupWizard.php` | Setup wizard driven by `config('app_setup')` | **Broken** — expects `completion` + `setup.link_map` keys that don't exist |
| `src/Http/Livewire/SetupChecklist.php` | Checklist driven by `config('app_setup.items')` | **Broken** — `app_setup.php` has no `items` key |
| `src/Core/Common/Config/app_setup.php` | Setup steps | Only `steps` defined |
| `src/Core/Common/Config/app_onboarding.php` | Spatie-Onboard steps (Complete Your Profile, Explore the Dashboard) | Present |
| `src/Core/Common/Config/app_tour.php` | Tour steps | Defines `steps`; view reads `app_tour.workspace` → **mismatch** |
| `src/Http/Middleware/CheckSetup.php` | Redirects to `setup.wizard` until `SystemSetting.setup_completed` | **Not registered** (commented out) |
| `src/Resources/views/components/onboarding/app-onboarding-tour.blade.php` | Driver.js tour | Active, but no steps |
| `src/Resources/views/components/onboarding/app-onboarding-tasks.blade.php` | Spatie-Onboard task list | **Commented out** in layouts |
| `src/Widgets/OnboardingWidgetProcessor.php` | `onboarding` dashboard widget | Available, not used on first login |
| `src/Routes/web.php:77` | `GET /setup` → `qf::setup` → `qf.setup-checklist` | Public, no auth, broken checklist |
| `src/Core/System/Routes/web.php` | `/system/onboarding`, `/system/setup/wizard`, `/system/tours` | **Placeholder pages** ("will be implemented in the future") |

### 5.3 HR module (employee onboarding — built)
| File | Role |
|---|---|
| [`app/Modules/Hr/Http/Livewire/Onboarding/EmployeeOnboardingWizard.php`](../app/Modules/Hr/Http/Livewire/Onboarding/EmployeeOnboardingWizard.php) | 6-step employee wizard (Step 1 required, rest optional/skippable) |
| [`app/Modules/Hr/Config/onboarding.php`](../app/Modules/Hr/Config/onboarding.php) | Step definitions + conditions |
| `app/Modules/Hr/Conditions/*` | `EmployeeProfileCreated`, `EmployeeProfileComplete`, `BankDetailsAdded`, `DocumentsUploaded`, `NotificationPreferencesSet`, `PoliciesAcknowledged` |
| [`app/Modules/Hr/Providers/HrsServiceProvider.php:136`](../app/Modules/Hr/Providers/HrsServiceProvider.php:136) | Registers Spatie-Onboard step "Employee Onboarding" → `/onboarding` |
| `app/Modules/Hr/Data/dashboards/onboarding_overview.php`, `incomplete_onboarding.php` | HR onboarding dashboards |
| [`app/Modules/Hr/Database/Seeders/OnboardingTaskSeeder.php`](../app/Modules/Hr/Database/Seeders/OnboardingTaskSeeder.php) | **Fully commented out** |

### 5.4 User model plumbing
- [`app/Models/User.php`](../app/Models/User.php) uses `HasUILibraryUser` (which composes `GetsOnboarded` from Spatie Onboard) and implements `Onboardable`.
- `has_seen_tour` column exists (migration `add_has_seen_tour_to_users_table`).
- `onboarding()` (Spatie) is available but **never consulted on login**.

---

## 6. Defects & gaps

Severity: **P0** = blocks the first-run experience · **P1** = major gap · **P2** = polish.

| # | Sev | Defect | Evidence |
|---|---|---|---|
| **D1** | **P0** | **No first-login onboarding gate.** New `company_admin` → `/admin/dashboard`; no wizard/checklist/tour. | [`FortifyServiceProvider.php:57`](../app/Providers/FortifyServiceProvider.php:57) |
| **D2** | **P0** | **`/onboarding` route collision.** The public app stub overwrites the HR employee wizard; `hr.onboarding.wizard` is **absent** from `route:list`. Invited employees hit the client stub. | [`routes/web.php:124`](../routes/web.php:124) vs [`app/Modules/Hr/Routes/web.php:147`](../app/Modules/Hr/Routes/web.php:147); `route:list --name=hr.onboarding` → only `hr.onboarding-overview` |
| **D3** | **P0** | **Client wizard is a no-op.** `complete()` only sets `step = 5`; nothing is saved (no company profile, departments, locations, invites). | [`OnboardingWizard.php:78`](../app/Http/Livewire/OnboardingWizard.php:78) |
| **D4** | **P1** | **`/onboarding` and `/setup` are public** (no `auth`), exposing setup UI to unauthenticated users. | [`routes/web.php:124`](../routes/web.php:124); [`ui-library/src/Routes/web.php:77`](../../ui-library/src/Routes/web.php:77) |
| **D5** | **P1** | **Library setup checklist/wizard misconfigured.** `SetupChecklist` reads `app_setup.items`; `SetupWizard` reads `app_setup.completion` + `setup.link_map` — none exist. | [`SetupChecklist.php:20`](../../ui-library/src/Http/Livewire/SetupChecklist.php:20); [`SetupWizard.php:15`](../../ui-library/src/Http/Livewire/Wizards/SetupWizard.php:15); [`app_setup.php`](../../ui-library/src/Core/Common/Config/app_setup.php) |
| **D6** | **P1** | **Tour has no steps.** Config defines `app_tour.steps`; the view reads `config('app_tour.workspace')`. | [`app_tour.php`](../../ui-library/src/Core/Common/Config/app_tour.php) vs [`app-onboarding-tour.blade.php:18`](../resources/views/vendor/qf/components/onboarding/app-onboarding-tour.blade.php:18) |
| **D7** | **P1** | **Onboarding task list disabled.** `<x-qf::onboarding.app-onboarding-tasks />` is commented out in both layouts. | [`base-layout.blade.php:51`](../resources/views/vendor/qf/components/layouts/base-layout.blade.php:51); [`layouts/app.blade.php:63`](../resources/views/vendor/qf/layouts/app.blade.php:63) |
| **D8** | **P1** | **Setup gate disabled.** `CheckSetup` middleware exists but is not registered. | [`CheckSetup.php`](../../ui-library/src/Http/Middleware/CheckSetup.php); commented in tour partial |
| **D9** | **P2** | **`OnboardingTaskSeeder` disabled** (entire body commented). | [`OnboardingTaskSeeder.php:16`](../app/Modules/Hr/Database/Seeders/OnboardingTaskSeeder.php:16) |
| **D10** | **P2** | **Placeholder admin/system pages** for onboarding, setup wizard, tours. | `resources/views/vendor/qf-core/{admin,system}/...` |
| **D11** | **P2** | **`SystemSetting` model inconsistency** — `SetupWizard::finish()` uses the library model; `SetupChecklist::markComplete()` uses `App\Models\SystemSetting`. | [`SetupWizard.php:54`](../../ui-library/src/Http/Livewire/Wizards/SetupWizard.php:54); [`SetupChecklist.php:72`](../../ui-library/src/Http/Livewire/SetupChecklist.php:72) |
| **D12** | **P2** | **Welcome email has no onboarding CTA** (no wizard/checklist link). | [`WelcomeNotification.php`](../app/Notifications/WelcomeNotification.php) |
| **D13** | **P2** | **Getting-started cards unreachable for admins** (they're on `qf::home`, but admins are redirected away). | [`home.blade.php:75`](../resources/views/vendor/qf/home.blade.php:75) |

---

## 7. What a good first-run experience needs

A new client admin's mental model on day one: *"I just signed up — what do I do now, and how fast can I see value?"*

Best-practice first-run onboarding for HR SaaS typically includes:

1. **A guided setup checklist** (persistent, resumable, progress %) — the single most common pattern.
2. **Company profile & branding first** (name, logo, currency, timezone, address) — makes the product feel "theirs".
3. **Structure setup** (departments, locations, job titles) — often skippable with sensible defaults.
4. **Bring in people** — CSV import *and* email invites (import is the #1 time-to-value lever).
5. **Configure policies** (attendance, leave, payroll) — with templates/defaults.
6. **A "first win"** — e.g. run a sample payroll preview, clock in a test employee, or view a dashboard with sample data.
7. **Contextual guidance** — a short product tour *after* setup, plus empty-state CTAs.
8. **Progress + resumability** — never lose the user's place; allow skip and return.
9. **Multi-channel nudges** — in-app checklist + a short email drip.
10. **A clear "done" state** — celebrate completion and point to the next milestone.

---

## 8. Recommendations (prioritised)

### P0 — Make first login work (small, high-impact)
1. **Resolve the `/onboarding` collision (D2).** Move the client wizard to a distinct URI (e.g. `/setup/company` or `/onboarding/company`) and restore the HR employee wizard at `/onboarding`. Add a regression test asserting both routes exist.
2. **Add a first-login onboarding gate (D1).** In the `LoginResponse` (and/or a `EnsureOnboardingComplete` middleware), redirect a `company_admin` whose company setup is incomplete to the client onboarding wizard instead of `/admin/dashboard`. Persist a `setup_completed`/`onboarding_completed` flag (per company) so it only fires once.
3. **Make the client wizard functional (D3).** Wire `complete()` to actually persist: company profile (name/logo/currency/timezone/address), departments, locations, and invitations (reuse the existing HR invitation service). Each step should save independently (like the employee wizard already does).
4. **Protect the routes (D4).** Put `/onboarding` (client) and `/setup` behind `auth` (+ company context).

### P1 — A credible setup experience
5. **Fix the library setup config (D5).** Either add `items`/`completion`/`link_map` to `app_setup.php` (and publish an app override) or replace the library checklist with the app's own checklist component. Align the `SystemSetting` model usage (D11).
6. **Fix the tour (D6).** Point the view at `app_tour.steps` (or rename the config key), and gate it on `app_tour.enabled`.
7. **Re-enable the onboarding task list (D7)** and register the `CheckSetup` gate (D8) — or replace both with the app's own checklist to avoid the library's broken config.
8. **Add a "Getting Started" checklist to the admin dashboard** (or a dedicated `/getting-started` page) with: company profile, add structure, import/invite employees, set policies, first payroll preview. Show progress and allow skip/resume.
9. **Add an onboarding CTA to the welcome email (D12)** linking to the checklist.

### P2 — Polish & depth
10. **Seed sample data / demo mode** for new tenants (a few departments, job titles, a sample employee) so dashboards aren't empty.
11. **Empty-state CTAs** on every list/dashboard ("No employees yet → Import or Invite").
12. **Implement the placeholder admin/system pages (D10)** or remove them from navigation.
13. **Re-enable `OnboardingTaskSeeder` (D9)** if the `onboarding_tasks` table is still used.
14. **Instrument onboarding** (events: started, step completed, skipped, finished) to measure time-to-value and drop-off.

---

## 9. Competitor comparison

| Product | First-run approach | Takeaway for WidelyHR |
|---|---|---|
| **BambooHR** | "Get Started" checklist on the home screen; company setup → add people → policies; strong empty states. | Checklist-first, persistent, progress-driven. |
| **Gusto** | Linear, friendly setup flow; payroll-first; "you're all set" celebration. | Short, opinionated, celebratory completion. |
| **Rippling** | Modular setup with a progress rail; heavy on integrations. | Step rail + resumability. |
| **Deel** | Guided onboarding for global hiring; compliance checklists. | Compliance/policy steps as first-class. |
| **HiBob / Personio** | Setup wizard + sample data + tours. | Sample data to avoid empty dashboards. |
| **Zoho People** | Setup checklist + import wizard. | CSV import as the primary "add people" path. |
| **SeamlessHR (NG)** | Guided setup, localised payroll/leave, onboarding checklists. | Localisation (NGN, PAYE, leave types) is a differentiator. |
| **Workpay / Bento (Africa)** | Fast payroll onboarding, employee self-service. | Time-to-first-payroll is the value metric. |

**Common denominator:** a **persistent, resumable setup checklist** that ends in a **first win** (usually payroll or attendance), supported by **import**, **sample data**, and a **short tour**.

---

## 10. Proposed target flow

```
Signup (/signup)  ──►  SignupRequest (pending)  ──►  Admin approve/convert
                                                          │
                                                          ▼
                                              ProvisionAccount (company, user,
                                              role, subscription, welcome email)
                                                          │
                                                          ▼
   First login ──► [GATE: company setup incomplete?] ──yes──►  Client Onboarding
                                                          │        (checklist/wizard)
                                                          │       1. Company profile & branding
                                                          │       2. Structure (depts/locations)
                                                          │       3. Import / invite employees
                                                          │       4. Policies (attendance/leave/payroll)
                                                          │       5. First win (payroll preview / sample data)
                                                          │       6. Done → dashboard + short tour
                                                          │
                                                          no
                                                          ▼
                                                   Normal dashboard
```

Employee onboarding (invited hire) stays on its own route (`/onboarding`) and is **not** the client flow.

---

## 11. Alignment with the intended business model (cPanel, demo/trial, two-level tenancy)

### 11.1 The intended model (as stated by the product owner)
- Deployed on **shared cPanel** (no CLI).
- Prospects request a **demo** or a **trial**.
- **Staff** (owner/employees) work `/system/signup-requests` to approve trials and convert demos.
- **Trial**: staff approve → the client logs in and tries the product.
- **Demo**: staff email shared demo credentials → the client explores the shared demo → staff **convert** → the client gets their own account.
- **Converted**: the **first login should run client onboarding**.
- **Level-1 tenancy**: one **database per client**.
- **Level-2 tenancy**: the client admin can **add more companies** and **assign users to specific companies**.
- `/system` is **staff-only** (subscription/control).

### 11.2 Verdict
The **lead → demo → trial → convert → provision** pipeline **respects** this model well. The **onboarding layer does not** — it is not triggered, not tenant-aware, and not functional.

### 11.3 Requirement-by-requirement

| # | Requirement | Current behaviour | Respected? |
|---|---|---|---|
| 1 | cPanel, no CLI | Onboarding is web (Livewire); demo reset has a web trigger | ⚠️ Web-based, but the wizard is a stub |
| 2 | `/system` staff-only | `/system/*` gated by `can:*` permissions (e.g. `can:manage_signup_requests`) | ✅ |
| 3 | Trial approve → client logs in | `ProvisionAccount` + trial welcome email | ✅ pipeline / ❌ no onboarding on login |
| 4 | Demo credentials emailed | `DemoAccessController` + `DemoAccessNotification` (shared demo) | ✅ |
| 5 | Demo → convert → own account | `convertToSignup()` + `ProvisionAccount` + set-password link | ✅ |
| 6 | **Converted first login → onboarding** | Lands on `/admin/dashboard` | ❌ |
| 7 | **Trial first login → onboarding** | Lands on `/admin/dashboard` | ❌ |
| 8 | Level-1: DB per client | `ResolveTenant` + database pool | ✅ |
| 9 | Level-2: add companies + assign users | Library multi-company (`CompanyScope`, `OrganizationSwitchController`, `UserCompanyAssignment`) | ✅ feature exists / ❌ not part of onboarding |
| 10 | Onboarding distinguishes demo vs real tenant | No distinction | ❌ |

### 11.4 Specific mismatches
- **M1** — No first-login onboarding gate for **either** trial or converted tenants.
- **M2** — No **per-tenant / per-company onboarding state** (no `onboarding_completed` flag anywhere).
- **M3** — The client onboarding wizard is a **stub** — even if triggered, it would not set up the company.
- **M4** — `/onboarding` is **public** and **collides** with the HR employee wizard.
- **M5** — The **shared demo sandbox is not excluded** from onboarding (it must never be onboarded).
- **M6** — **Level-2 multi-company** (add company, assign users) is **not part of onboarding**.
- **M7** — `/system` staff-only is respected (good), but the onboarding route being public is a security gap.

### 11.5 Should the trial first login also onboard?
**Yes.** Both **trial** and **converted** tenants are real tenants with their own database, so both should onboard — with a different emphasis:

| Path | Password | Onboarding emphasis |
|---|---|---|
| **Trial** (self-service) | Chosen by the client at signup | Full guided setup (they haven't seen the product) |
| **Converted** (from demo) | Auto-generated → set-password link | Shorter "set up your real workspace" (they already know the product) |
| **Shared demo** | Shared sandbox login | **No onboarding** — show a "Convert to account" CTA instead |

### 11.6 Recommended model (respects the architecture)
1. **Onboarding is tenant-level**, gated **per company** — add `companies.onboarding_completed` (or a `company_onboarding` table).
2. **Trigger on first login**: in the `LoginResponse` and/or an `EnsureCompanyOnboarded` middleware, if the user's active company is not onboarded → redirect to onboarding (instead of `/admin/dashboard`).
3. **Applies to trial + converted**; **excluded for the shared demo subdomain**.
4. **Steps**: company profile & branding → structure (departments/locations) → invite/import employees → policies → first win.
5. **Level-2**: when the admin adds a company, offer a lightweight per-company setup (or inherit tenant defaults).
6. **Keep `/system` staff-only**; onboarding lives in the tenant app, **auth-protected** (e.g. `/getting-started`).
7. **cPanel-safe**: entirely web-based; no artisan required.

---

## 12. Appendix — key file map

**Client onboarding (app):**
- `app/Http/Livewire/OnboardingWizard.php` (stub)
- `resources/views/onboarding.blade.php`, `resources/views/livewire/onboarding-wizard.blade.php`
- `routes/web.php:124` (`GET /onboarding`, public)
- `app/Providers/FortifyServiceProvider.php:57` (login redirect)
- `app/Jobs/ProvisionAccount.php`, `app/Notifications/WelcomeNotification.php`

**Library onboarding/setup/tour:**
- `ui-library/src/Http/Livewire/Wizards/SetupWizard.php`
- `ui-library/src/Http/Livewire/SetupChecklist.php`
- `ui-library/src/Core/Common/Config/{app_setup,app_onboarding,app_tour}.php`
- `ui-library/src/Http/Middleware/CheckSetup.php`
- `ui-library/src/Resources/views/components/onboarding/{app-onboarding-tour,app-onboarding-tasks}.blade.php`
- `ui-library/src/Routes/web.php:77` (`GET /setup`), `:83`/`:89` (tour complete/restart)
- `ui-library/src/Widgets/OnboardingWidgetProcessor.php`

**Employee onboarding (HR):**
- `app/Modules/Hr/Http/Livewire/Onboarding/EmployeeOnboardingWizard.php`
- `app/Modules/Hr/Http/Livewire/Onboarding/Steps/Step1..Step6`
- `app/Modules/Hr/Config/onboarding.php`
- `app/Modules/Hr/Conditions/*`
- `app/Modules/Hr/Providers/HrsServiceProvider.php:136`
- `app/Modules/Hr/Database/Seeders/OnboardingTaskSeeder.php` (disabled)

**Layouts:**
- `resources/views/vendor/qf/components/layouts/base-layout.blade.php:51-52`
- `resources/views/vendor/qf/layouts/app.blade.php:63-64`

**Session 4 (checklist) — added:**
- `config/onboarding.php`
- `database/migrations/2026_12_27_000001_create_company_onboarding_tasks_table.php`
- `app/Models/CompanyOnboardingTask.php`
- `app/Services/Onboarding/CompanyOnboardingChecklist.php`
- `app/Http/Livewire/CompanyOnboardingChecklist.php`
- `resources/views/livewire/company-onboarding-checklist.blade.php`
- `resources/views/vendor/qf-core/admin/dashboard.blade.php` (correct published override path)
- `scripts/clear-tenant-model-config-cache.php`
- `tests/Unit/CompanyOnboardingChecklistTest.php`, `tests/Unit/CompanyPolicyFormTest.php`
- Feature reference: `docs/project/getting-started-checklist.md`

---

## 13. Resolution status (updated 2026-12-29)

### Defects (from §6)

| # | Status | Notes |
|---|--------|-------|
| D1 | ✅ Fixed (Sessions 3–4) | `EnsureCompanyOnboarded` + Fortify landing; new admins land on `/admin/dashboard` with the persistent checklist |
| D2 | ✅ Fixed (Session 3) | `/onboarding` restored to the HR employee wizard (`hr.onboarding.wizard`); client flow lives at `/getting-started` (`onboarding.client`) |
| D3 | ✅ Fixed (Sessions 3–4) | `OnboardingWizard` persists profile/structure/invitations and records checklist tasks |
| D4 | ⚠️ Partially fixed | `/getting-started` is behind `auth`; the library's `/setup` route is still public (out of app scope) |
| D5 | ➖ Superseded | Library setup checklist/wizard replaced by the app-level Getting Started checklist; library `app_setup.php` remains incomplete |
| D6 | ❌ Open | Tour still reads `app_tour.workspace` while config defines `app_tour.steps` |
| D7 | ➖ Superseded | Library onboarding task list not needed; checklist lives on the admin dashboard |
| D8 | ➖ Superseded | App `EnsureCompanyOnboarded` gate used instead of library `CheckSetup` |
| D9 | ❌ Open / obsolete | HR `OnboardingTaskSeeder` still fully commented out |
| D10 | ❌ Open | Placeholder admin/system onboarding pages |
| D11 | ❌ Open | Library `SystemSetting` model inconsistency |
| D12 | ⚠️ Partially fixed | Welcome emails mention first-login setup but do not link directly to the checklist yet |
| D13 | ✅ Fixed (Session 4) | Getting Started checklist now shown on `/admin/dashboard` for admins |

### Recommendations (from §8)

| Item | Status |
|------|--------|
| P0-1 `/onboarding` collision | ✅ Done (Session 3) |
| P0-2 First-login gate | ✅ Done (Sessions 3–4, checklist-aware) |
| P0-3 Functional wizard | ✅ Done (Sessions 3–4) |
| P0-4 Protect routes | ✅ `/getting-started` auth-protected (library `/setup` still open) |
| P1-5 Fix library setup config | ➖ Superseded by app-level checklist |
| P1-6 Fix tour | ❌ Open (library) |
| P1-7 Re-enable tasks / gate | ➖ Replaced by app checklist + `EnsureCompanyOnboarded` |
| P1-8 "Getting Started" checklist on dashboard with progress + skip/resume | ✅ Done (Session 4) |
| P1-9 Onboarding CTA in welcome email | ⚠️ Copy only; direct checklist link still to add |
| P2-10 Sample data / demo mode | ❌ Open |
| P2-11 Empty-state CTAs | ❌ Open |
| P2-12 Placeholder admin/system pages | ❌ Open |
| P2-13 Re-enable `OnboardingTaskSeeder` | ❌ Open / obsolete |
| P2-14 Onboarding instrumentation/events | ❌ Open |

### Issues found & fixed during Session 4 physical testing

- **Dashboard view override path** — published `qf-core` views resolve from `resources/views/vendor/qf-core` root; added `vendor/qf-core/admin/dashboard.blade.php` (the older `admin/admin/` copy is ignored).
- **Company Policy create in All Companies mode** — `policies.company_policy` config was missing `company_id` fieldDefinition + field group; added them plus a `CompanyPolicy` creating fallback (`tests/Unit/CompanyPolicyFormTest.php`).
- **Tenant-side config cache** — with `CACHE_STORE=database`, tenant subdomains cache Data configs in `client_XXX.cache`; clear with `php scripts/clear-tenant-model-config-cache.php` or `/clear-cache` on the tenant subdomain after changing a Data config.
- **Checklist Undo** — Undo is now only offered for manual tasks; auto-detected completions show an "Auto-detected" label; user actions reload state without re-running auto-detection.

### Remaining onboarding work (priority order)

1. Welcome email → direct checklist/dashboard CTA (D12 / P1-9).
2. Onboarding instrumentation events (P2-14).
3. Optional reminder emails for unfinished checklists.
4. Level-2 per-company checklist when an admin adds a company.
5. First-win depth (sample data or payroll/attendance preview once those modules are enabled).
6. Sample data / empty-state CTAs (P2-10/11).
7. Library follow-ups: tour config (D6), placeholder pages (D10), `SystemSetting` (D11), public `/setup` (D4).
