# Local Test Checklist — Before Moving to cPanel Staging

> **Date:** 2026-12-20 (updated 2026-12-29 — Session 4 onboarding checklist)
> **Branch:** `feature/multitenancy` (Session 4 head: `9d55657`)
> **Environment:** Local (Windows 11, MySQL, Herd PHP, CLI access)
> **Time estimate:** 45-60 minutes (+20 minutes for Step 7)
> **Covers:** Handoff v2 Tasks 1-3 (Database Pool UI, Demo→Signup Conversion, Shared Demo Environment) + Session 4 Persistent "Getting Started" Checklist + regression of the existing pipeline

---

## Step 0 — Local Setup Prerequisites

| # | Action | Command / Notes | ✅ |
|---|--------|-----------------|-----|
| 0.1 | Confirm branch | `git branch --show-current` → `feature/multitenancy` | |
| 0.2 | Pull latest | `git pull origin feature/multitenancy` | |
| 0.3 | Clear caches | `php artisan optimize:clear` | |
| 0.4 | Start queue worker | `php artisan queue:work` (restart after any code change: `php artisan queue:restart`) | |
| 0.5 | Run unit tests | `php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php` → expect **OK (130 tests, 234 assertions)** | |
| 0.5b | Run onboarding + deployment tests | `php vendor/bin/phpunit tests/Unit/CompanyOnboardingChecklistTest.php tests/Unit/ClientOnboardingTest.php tests/Unit/CompanyPolicyFormTest.php tests/Unit/CpanelDatabasePrefixTest.php tests/Unit/TenantHostRedirectTest.php --no-configuration --bootstrap vendor/autoload.php` → expect **OK (46 tests, 215 assertions)** | |
| 0.6 | Verify tenant DBs exist | `mysql -u root -pHonestee -e "SHOW DATABASES;"` → `client_001` … `client_010` | |
| 0.7 | Verify pool is seeded | `mysql -u root -pHonestee -e "SELECT COUNT(*) FROM honestee.database_pool WHERE status='available';"` → ≥ 1 | |
| 0.8 | **Subdomain routing setup** | Add to `/etc/hosts`: `127.0.0.1 demo.widelyhr.test` and `127.0.0.1 acme.widelyhr.test` (localhost/IP is always treated as central, so tenant routing MUST be tested via a hostname) | |
| 0.9 | Serve on port 80 or use the hostname | `php artisan serve --host=0.0.0.0 --port=8000` then visit `http://demo.widelyhr.test:8000` | |

---

## Step 1 — Database Pool UI (`/system/database-pool`)

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 1.1 | Log in as super_admin, visit `/system/database-pool` | Page loads with 4 stat cards: Total / Available / Assigned / Failed | |
| 1.2 | Check the pool table | Every `database_pool` row listed with status badge and assigned company name (or —) | |
| 1.3 | Check low-pool warning | If available < 5, yellow warning banner shows "Low database pool!" with remaining count | |
| 1.4 | Check SQL generator | Card shows `CREATE DATABASE IF NOT EXISTS client_011;` etc. for the next 5 unused names; Copy button copies to clipboard | |
| 1.5 | Add a valid DB name via "Add to Pool" | Enter `client_999` → success flash "1 database(s) added to the pool." → row appears as Available | |
| 1.6 | Add a duplicate name | Enter `client_999` again → "Skipped: client_999 (already in pool)" | |
| 1.7 | Add an invalid name | Enter `bad name!` → "Skipped: bad name! (invalid name)" | |
| 1.8 | Permission check | Log in as a platform_admin (no `manage_database_pool`) → `/system/database-pool` returns 403 | |
| 1.9 | Cleanup | Delete the `client_999` test row from `database_pool` | |

---

## Step 2 — Demo→Signup Conversion

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 2.1 | Visit `/demo` and submit a demo request | Success page; `signup_requests` row with `source='demo'`, `status='pending'` | |
| 2.2 | Check notification | super_admin receives email (log driver: check `storage/logs/laravel.log`) with link to `/system/signup-requests?source=demo` | |
| 2.3 | Log in as super_admin → `/system/signup-requests?source=demo` | Only demo requests listed; each pending demo row shows a plan dropdown (Professional preselected) + blue **Convert** button | |
| 2.4 | Click Convert | Success flash: "…converted to signup! Provisioning started. Temporary password: XXXXXXXX" | |
| 2.5 | Check the demo request | Moves to the **Converted** tab with a "Converted" badge | |
| 2.6 | Check the new signup | Pending tab shows a new row with source **Trial**, the chosen plan, and an auto-generated subdomain | |
| 2.7 | Wait for the queue worker | `laravel.log` shows "Account provisioned successfully"; `companies` has the new company; `database_pool` row now `assigned` | |
| 2.8 | Log in on the new subdomain | Visit `http://<subdomain>.widelyhr.test:8000` (add to `/etc/hosts`), log in with the admin email + temporary password → lands on admin dashboard | |
| 2.9 | Negative test | Try converting an already-converted or non-demo request → error flash "Only pending demo requests can be converted." | |

---

## Step 3 — Shared Demo Environment (`demo.widelyhr.test`)

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 3.1 | Reset the demo database | `php artisan demo:reset --sync` → "Demo database reset complete." (~25s). (Or `php artisan demo:reset` to queue it.) | |
| 3.2 | Verify seeded data | `mysql -u root -pHonestee -e "SELECT (SELECT COUNT(*) FROM client_demo.employees) AS employees, (SELECT COUNT(*) FROM client_demo.attendances) AS attendance, (SELECT COUNT(*) FROM client_demo.payroll_payslips) AS payslips;"` → 15 / 315 / 15 | |
| 3.3 | Visit `http://demo.widelyhr.test:8000` | ResolveTenant routes to `client_demo` (check `laravel.log` for "Switched database for tenant … client_demo") | |
| 3.4 | Log in as `demo@widelyhr.com` / `demo123` | Redirects to `/admin/dashboard` (company_admin experience) | |
| 3.5 | Browse demo data | Employees (15), Attendance (30 days), Leave (3 types, 4 requests), Payroll (1 run, 15 payslips) all visible | |
| 3.6 | Verify demo DB is NOT in the pool | `mysql -u root -pHonestee -e "SELECT COUNT(*) FROM honestee.database_pool WHERE database_name='client_demo';"` → 0 | |
| 3.7 | Re-run the reset job | Data resets to identical counts (no duplicates, no leftovers) | |
| 3.8 | Verify schedule | `php artisan schedule:list` → `ResetDemoDatabase` weekly Sundays 03:00 | |
| 3.9 | On-demand freshen before a demo | `php artisan demo:reset --sync` resets + reseeds anytime (no need to wait for Sunday), or use the button on `/system/database-pool` | |
| 3.10 | Multi-company group seeded | `client_demo.companies` has 3 rows: Demo Company (parent) + Demo Foods (Lagos) + Demo Logistics (Abuja) | |
| 3.11 | Company switcher (admin) | Log in as `demo@widelyhr.com` → the switcher lists all 3 companies + "All Companies" mode | |
| 3.12 | Per-company isolation (scoped user) | Log in as `demo.manager@widelyhr.com` → sees ONLY "Demo Company" data (no subsidiaries) | |
| 3.13 | Send Demo Access (Sales-triggered) | On a demo request in `/system/signup-requests?source=demo`, click the envelope icon → "Demo access sent to …"; the prospect receives the demo URL + shared login (NOT on the public form) | |

---

## Step 4 — Regression: Existing Pipeline

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 4.1 | Full signup flow | `/signup` wizard → pending request → approve in `/system/signup-requests` → provisioning → login on subdomain | |
| 4.2 | Reject flow | Reject a pending request → status `rejected` | |
| 4.3 | Refund workflow | Initiate a refund below ₦100K → auto-approved; above → requires super_admin approval | |
| 4.4 | Impersonation | Support agent starts impersonation → banner appears → end impersonation → audit row in `impersonation_sessions` | |
| 4.5 | Landing page | `/` loads with stats banner, testimonials, comparison table; "Book a Demo" → `/demo`; "Start Free Trial" → `/signup` | |
| 4.6 | Unit tests | 108 tests, 168 assertions pass | |

---

## Step 5 — cPanel-Specific Differences (What Changes on Staging)

| # | Local | cPanel Staging |
|---|-------|----------------|
| 5.1 | `root` user can `CREATE DATABASE` | MySQL user **cannot** — create `client_demo` + pool DBs manually in cPanel, then register them via the pool UI "Add to Pool" form |
| 5.2 | Reset job creates `client_demo` automatically | Create `client_demo` once in cPanel before the first scheduled reset |
| 5.3 | `php artisan queue:work` in a terminal | Queue worker via cron (cPanel cron job) — verify it restarts after deploys |
| 5.4 | Scheduler via `php artisan schedule:run` manually | cPanel cron: `* * * * * php /path/artisan schedule:run` |
| 5.5 | `/etc/hosts` for subdomains | Real DNS: wildcard `*.widelyhr.com` → server IP; set `TENANCY_CENTRAL_DOMAINS` env var |
| 5.6 | Default `demo`/`client_demo` config | Set `TENANCY_DEMO_SUBDOMAIN` / `TENANCY_DEMO_DATABASE` env vars if different |
| 5.7 | Mail via log driver | Real SMTP — verify demo request + welcome emails actually deliver |

---

## Step 6 — Session-2 Behaviours (new/updated)

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 6.1 | Log in on a tenant subdomain (fresh incognito) | No 419; lands on admin dashboard (session read/written from the tenant DB) | |
| 6.2 | Check a newly provisioned tenant admin's role | `company_admin` assigned **in the tenant DB** (not role-less) | |
| 6.3 | A role-less user hits `/hr/my-portal` | No infinite redirect loop | |
| 6.4 | Rapidly double-click Approve on a pending request | First click → Processing spinner; second rejected ("already being processed"); only one job runs | |
| 6.5 | Click Approve on a **demo** request | Rejected — "must be converted to an account, not approved" (no null-plan crash) | |
| 6.6 | Convert a demo request | Demo → Converted; new row shows Converted/**Processing** (spinner) — no Approve button while provisioning | |
| 6.7 | Open the welcome email for a converted client | Secure **"Set your password"** link (no plaintext password); trial email says "log in with your password" | |
| 6.8 | Open the reset link and submit | Email pre-filled from the link; password resets; login works on the tenant subdomain | |
| 6.9 | Set `TENANCY_LEAD_NOTIFICATION_EMAILS`, submit a trial/demo | Mail delivered to the extra addresses **and** the configured role users | |
| 6.10 | Approve a demo request (guard) | Rejected cleanly — no `plan_id cannot be null` crash | |

---

## Step 7 — Session 4: Persistent "Getting Started" Checklist

> **Prerequisite:** a tenant with a `company_admin` user and a host entry, e.g.
> `test-company-1.widelyhr.test` → `127.0.0.1` (admin `test-company-1-admin@test.com`).
> Quick reset helper (gitignored): `php storage\tmp\reset_onboarding_test.php test-company-1 Test@12345`
> (puts the company back in "not onboarded" state, clears checklist rows, sets a known password).
> Full reference: `docs/project/getting-started-checklist.md`.

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 7.1 | Run `php artisan migrate` | `company_onboarding_tasks` table exists in `honestee` (central DB) | |
| 7.2 | Run `php storage\tmp\reset_onboarding_test.php test-company-1 Test@12345` (or equivalent) | Company #10 `onboarding_completed = 0`; its `company_onboarding_tasks` rows cleared | |
| 7.3 | Log in at `http://test-company-1.widelyhr.test:8000` as `test-company-1-admin@test.com` | Lands on `/admin/dashboard` (not `/getting-started`) with the **Getting Started** card at the top | |
| 7.4 | Inspect auto-detection on the existing tenant | Profile, structure and people are ✓ **Auto-detected** (address `No 123`, 2 departments/locations, 2 invitations/employees); policies + first_win pending → **60%** | |
| 7.5 | Click **Skip** on policies, then **Resume** | Status toggles pending ⇄ skipped; progress bar updates; persists after F5 | |
| 7.6 | Click **Mark done** on a manual task (`Explore your HR dashboard`) | Task completes; progress updates; **Undo** appears | |
| 7.7 | Click **Undo** on the manual task | Task returns to pending and **stays pending** (no immediate auto re-complete) | |
| 7.8 | Open policies (`Manage policies`), click **Add** | In All Companies mode the form shows a **Company** selector at the top; saving a policy succeeds (no `company_id` SQL 1364 error) | |
| 7.9 | Return to the dashboard and refresh | Policy auto-detection ticks "Set up your company policies" (note: if the Company dropdown is missing, clear the tenant cache: `php scripts/clear-tenant-model-config-cache.php`) | |
| 7.10 | Complete/skip every remaining task | Checklist card disappears; `honestee.companies.onboarding_completed = 1` + `onboarding_completed_at` set for company #10 | |
| 7.11 | Log in as an employee (e.g. `employee1@test.com` with the password from 7.2) | No Getting Started card; gate does not interfere | |
| 7.12 | Log in on the shared demo (`http://demo.hr-consuming-app.test:8000`, `demo@widelyhr.com` / `demo123`) | No Getting Started card (shared demo is never onboarded) | |
| 7.13 | Optional fresh tenant: `/signup` → approve in `/system/signup-requests` → worker → welcome email → set password → login on new subdomain | Checklist shows **0%**, all 5 tasks pending (no address/departments/people/policies yet) | |

---

## Step 8 — Session 5: cPanel Deployment Readiness (DB naming + tenant hosts)

> Reference: `docs/project/cpanel-deployment-readiness.md`.

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 8.1 | Set `TENANCY_DATABASE_PREFIX=widelyh_` in `.env`, clear config, visit `/system/database-pool` | Suggested SQL names are `widelyh_client_001…`; placeholder shows them | |
| 8.2 | Add a hyphenated name via Add to Pool (e.g. `widelyh_db-001`) | Accepted; appears in the pool | |
| 8.3 | Visit `http://test-company-1.widelyhr.test:8000/` as a guest | **302 → `/login`** (no landing page) | |
| 8.4 | Log in, then visit `http://test-company-1.widelyhr.test:8000/` as company_admin | **302 → `/admin/dashboard`** | |
| 8.5 | Visit `http://test-company-1.widelyhr.test:8000/signup` or `/demo` as a guest | **302 → central domain** (`http://widelyhr.test:8000/signup` / `/demo` when `TENANCY_APP_DOMAIN=widelyhr.test`) | |
| 8.6 | Visit `http://foo.widelyhr.test:8000/` | **404** (unknown subdomain under the app domain) | |
| 8.7 | Visit `http://localhost:8000/` (or `http://hr-consuming-app.test:8000/`) | Landing page renders normally (central/dev host unaffected) | |
| 8.8 | Visit `http://demo.hr-consuming-app.test:8000/` as a guest; then log in | `/` → `/login`; demo login → `/admin/dashboard`, no checklist | |
| 8.9 | On a tenant subdomain, visit `/login` and sign in | Works normally (redirect middleware only intercepts `/`, `/signup`, `/demo`) | |

---

## Sign-Off Criteria

Move to cPanel staging only when:
- [ ] All unit tests pass (**130 tests / 234 assertions** tenant/demo + **46 tests / 215 assertions** onboarding/policy/deployment)
- [ ] Steps 1-8 above all pass locally
- [ ] `main` branch untouched (still `71bb1f6`)
- [ ] All work committed and pushed to `feature/multitenancy`
- [ ] `php artisan queue:restart` run after the final pull (workers hold old code)
- [ ] On staging: `php scripts/clear-tenant-model-config-cache.php` run after deploy (tenant DB cache holds Data configs)
