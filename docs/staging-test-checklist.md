# Staging Physical Test Checklist

> **Date:** 2026-12-19 (updated 2026-12-29 — Session 4 onboarding checklist)
> **Branch:** `feature/multitenancy`
> **Environment:** Staging server (no CLI access)
> **Time estimate:** 45-60 minutes (+20 minutes for Step 13)

---

## Step 0 — Deploy to Staging

**How:** Push to `feature/multitenancy` and let cPanel auto-deploy (or trigger manually).

**What happens automatically:**
- Git pull
- `composer install`
- `php artisan migrate --force` ← This runs the auto-seed migration that creates all platform roles and permissions
- `php artisan optimize:clear`

**Session 4 deploy note (important):**
- `php artisan migrate --force` creates `company_onboarding_tasks` in the central DB.
- `optimize:clear` in CLI only clears the **central** cache. Because `CACHE_STORE=database`, tenant subdomains cache `Data/*.php` model configs in their own tenant DB (`client_XXX.cache`). After deploying Session 4, clear the tenant caches so the updated `policies.company_policy` config (Company selector) takes effect:
  ```bash
  php scripts/clear-tenant-model-config-cache.php
  ```
  (or visit `/clear-cache` on each tenant subdomain).
- Then `php artisan queue:restart` (workers hold old code).

**Session 5 (cPanel DB naming) env values:**
```dotenv
DB_DATABASE=widelyh_honestee
DB_USERNAME=widelyh_dbuser
TENANCY_APP_DOMAIN=widelyhr.com
TENANCY_CENTRAL_DOMAINS="widelyhr.com,www.widelyhr.com"
TENANCY_DEMO_DATABASE=widelyh_client_demo
TENANCY_DATABASE_PREFIX=widelyh_
```
- Database names are stored/used **fully prefixed** (no runtime prefixing). `TENANCY_DATABASE_PREFIX` only drives pool name suggestions.
- Register the full cPanel database names (e.g. `widelyh_client_001` or `widelyh_db-001`) via `/system/database-pool`; hyphens are accepted.
- See `docs/project/cpanel-deployment-readiness.md`.

**Session 6 (separate-repo + clean-sync deploy) — per environment:**
- cPanel → **Git Version Control**: clone the repo into a dedicated repo folder — `/home/quickerf/repos/widelyhr_staging` (branch `feature/multitenancy` for now; path must contain `widelyhr_staging`) and, only after staging passes, `/home/quickerf/repos/widelyhr` (branch `main`). Keep `/home/quickerf/widelyhr_staging` and `/home/quickerf/widelyhr` as **plain app folders**, not git clones. (If migrating from the earlier direct clone, delete the `.git` folder inside the app folder once, keeping `.env`, `storage/`, `vendor/`, `public/downloads/`.)
- Create `.env` in the app folder from `deploy/env.staging.example` / `deploy/env.production.example` — leave `APP_KEY` blank (deploy runs `key:generate`); fill `DB_PASSWORD`, `PRODUCTION_ADMIN_*`, SMTP.
- Add cPanel **Cron Jobs**: queue worker + scheduler for each environment (commands at the bottom of `.cpanel.yml`).
- Deploy from the repo clone. `.cpanel.yml` runs: `git pull --ff-only`, clean sync into the app folder via `rsync --delete` (preserving `.env`, `storage/`, `vendor/`, `bootstrap/cache/`, `public/downloads/*`, `public/build/`; tar fallback if rsync missing), composer install (temporarily switching the local path repo to GitHub VCS when `composer.json` **or `composer.lock`** references `C:/Projects/Laravel/ui-library`), migrations, `ProductionSeeder`, cache clears, tenant model-config cache clear, `queue:restart`, and docroot provisioning (`index.php`, `.htaccess` rewrite rules, `storage` symlink, and **copied** public assets: `vendor`, `downloads`, `images`, `favicon.ico`, `robots.txt`, `build`, plus legacy `/assets` and `/bootstrap` copies).
- Deploy logs: `/home/quickerf/deploy_logs/deploy_{staging|production}_*.log`.
- **Troubleshooting — first staging deploy failed at `composer install`** with `PathDownloader: Source path "C:/Projects/Laravel/ui-library" is not found`: `composer.json` was on GitHub VCS but `composer.lock` still had the path repo. Fixed by committing a `composer.lock` generated from the GitHub VCS repo; `.cpanel.yml` now also detects path references in the lock and aborts before migrations if composer fails. Re-deploy after pulling the fix.
- **Troubleshooting — second staging deploy failed at `artisan migrate`** with `Class "PHPUnit\Framework\TestCase" not found` (file `TestCase.php` line 12): `composer install --no-dev` has no PHPUnit, but library `DiscoveryRegistrar` scanned `app/Modules/*` PHP files and `class_exists()`-autoloaded module tests (`app/Modules/*/Tests/...`). Fixed in `ui-library` `main` commit `c5e72a2`; consuming app `composer.lock` now pins that commit. Re-deploy after pulling the fix.
- **Troubleshooting — staging site returns 404 after successful deploy**: check `/home/quickerf/widelyhr_staging/.env` was created from `deploy/env.staging.example`, NOT the repository root `.env.example`. Required: `APP_ENV=staging`, `APP_URL=https://staging.widelyhr.com`, `TENANCY_APP_DOMAIN=staging.widelyhr.com`, `TENANCY_CENTRAL_DOMAINS="staging.widelyhr.com"`, empty `TENANCY_DEMO_SUBDOMAIN` and `TENANCY_DEMO_DATABASE`, `TENANCY_DATABASE_PREFIX=quickerf_`. With `TENANCY_APP_DOMAIN=widelyhr.com`, `staging.widelyhr.com` is treated as an unknown tenant subdomain and `ResolveTenant` aborts 404. `.cpanel.yml` now aborts staging deploys when `TENANCY_APP_DOMAIN` is not `staging.widelyhr.com` or `APP_ENV=production`.
- **Troubleshooting — app pages unstyled (CSS/JS 404)**: layouts load `vendor/ui-library/assets/css/quicker-faster.css`, `vendor/ui-library/bootstrap/assets/css/soft-ui-dashboard.css`, `vendor/ui-library/assets/js/quicker-faster.js`, and legacy `app-layout`/`base-layout` paths `/assets/...` and `/bootstrap/...`. The docroot must contain **real copies** of these asset trees — `.cpanel.yml` now copies every top-level `public/*` entry and the legacy `assets`/`bootstrap` trees into each docroot (`Copied docroot asset: ...` lines in the deploy log). Symlinks pointing to valid targets still returned Laravel 404s on LiteSpeed, so do not replace the copies with symlinks. If missing, re-run deploy; verify `https://staging.widelyhr.com/vendor/ui-library/bootstrap/assets/css/soft-ui-dashboard.css` returns 200 (`text/css`).
- **Troubleshooting — `key:generate` fails with `bootstrap/cache directory must be present and writable`**: the app folder's `bootstrap/cache` was missing (fresh sync excludes it). `.cpanel.yml` now runs the storage skeleton (which creates `bootstrap/cache` and `storage/*`) immediately after sync and before composer/`key:generate`. Re-deploy after pulling the fix.
- **Troubleshooting — invitation/welcome emails land in Gmail Spam**: the queue worker is fine (check `jobs`/`failed_jobs` are empty and `queue-worker.log` shows runs); this is mail deliverability. Check cPanel → Email Deliverability (SPF/DKIM/DMARC) and Track Delivery, align `MAIL_FROM_ADDRESS` with the app domain, or use a transactional provider. See `docs/project/cpanel-deployment-readiness.md` §8 item 8.
- **Troubleshooting — profile photo/document uploads save but the image is broken (or `/storage/...` 404s)**: LiteSpeed does not follow the docroot `storage` symlink. The app now serves public files via `GET /storage/{path}` (`storage.public`) with the local disk `serve` route disabled. Ensure `storage/app/public` and `storage/app/private/livewire-tmp` exist/writable, raise `upload_max_filesize`/`post_max_size` (default 2M rejects larger images), and check `laravel.log` for Livewire upload errors. `scripts/storage-setup.php` is legacy and not needed.
- **New uploads are tenant-scoped:** after deploying the storage path resolver, new uploads go to `tenants/{database}/companies/{company_id}-{subdomain}/employees/{employee_id}-{employee_number}/...`. Verify a new profile photo/document URL contains that prefix and still loads via `/storage/...`; old uploads remain at their original paths.

**Verify:**
```bash
# If you can access the server via cPanel file manager or a PHP script:
# Check that these tables exist:
# - impersonation_sessions
# - refunds
# - company_onboarding_tasks
# - signup_requests (should have 'source' + 'employee_count' columns)
```

---

## Step 1 — Verify the Landing Page

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 1.1 | Visit `https://your-staging-domain.com/` | Landing page loads with new design (stats banner, testimonials, comparison table) | |
| 1.2 | Scroll to comparison table | 16-row feature matrix (Starter / Professional / Enterprise) | |
| 1.3 | Click "Book a Demo" button | Takes you to `/demo` page | |
| 1.4 | Click "Start Free Trial" button | Takes you to `/signup` page | |
| 1.5 | View on mobile (Chrome DevTools → mobile mode) | Buttons stack vertically, table scrolls horizontally | |
| 1.6 | Check testimonials section | 3 testimonial cards with star ratings and names | |
| 1.7 | Check stats banner | "500+ Nigerian Businesses", "25,000+ Employees", "₦2B+ Payroll", "99.9% Uptime" | |

---

## Step 2 — Test the Demo Request Flow

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 2.1 | Visit `/demo` | Demo request form loads (company name, your name, email, phone, employee count dropdown, notes) | |
| 2.2 | Fill all required fields and submit | Success page: "Thank You!" with name and email displayed | |
| 2.3 | Check database | `signup_requests` table has a new row with `source = 'demo'` | |
| 2.4 | Check admin notification | super_admin receives email + in-app notification about the demo request | |

---

## Step 3 — Test the Signup Flow (Free Trial)

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 3.1 | Visit `/signup` | Multi-step wizard loads (Select Plan → Company Details → Admin Account → Review) | |
| 3.2 | Select Professional plan | Moves to Step 2 (Company Details) | |
| 3.3 | Fill company name → subdomain auto-fills | Subdomain field auto-populates from company name | |
| 3.4 | Complete company details and proceed | Moves to Step 3 (Admin Account) | |
| 3.5 | Complete admin details and proceed | Moves to Step 4 (Review) | |
| 3.6 | Submit the signup | Success message: "Your signup request has been submitted!" | |
| 3.7 | Check database | `signup_requests` has new row with `source = 'signup'` and `status = 'pending'` | |

---

## Step 4 — Test Admin Signup Approval (Platform Staff)

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 4.1 | Log out and log in as your super_admin account | Redirected to `/system/dashboard` (or `/admin/dashboard`) | |
| 4.2 | Navigate to `/system/signup-requests` | See list of pending signup requests with new "Source" column (Trial/Demo badges) | |
| 4.3 | Click approve on the signup from Step 3 | "Approved! Provisioning started." message appears | |
| 4.4 | Wait 30 seconds, then check database | `signup_requests` row now has `status = 'approved'` | |
| 4.5 | Check `companies` table | New company row created with `database_name` filled in | |
| 4.6 | Check `database_pool` table | The assigned database row has `status = 'assigned'` | |
| 4.7 | Check tenant database | All module tables created (employees, payroll, attendance, leave, etc.) | |
| 4.8 | Check `users` table | New admin user created in main DB AND replicated to tenant DB | |

---

## Step 5 — Test Platform Staff Roles

**Prerequisite:** You need at least 2 user accounts besides your super_admin.

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 5.1 | Log in as super_admin, go to `/admin/access-control-management` | Role assignment page loads | |
| 5.2 | Assign `platform_admin` to User A | Role appears in User A's role list | |
| 5.3 | Assign `billing_admin` to User B | Role appears in User B's role list | |
| 5.4 | Assign `support_agent` to User C | Role appears in User C's role list | |
| 5.5 | Log in as User A (platform_admin) | Redirected to system dashboard | |
| 5.6 | Navigate to `/system/signup-requests` | PAGE LOADS — platform_admin can access signup requests | |
| 5.7 | Navigate to `/system/settings` | **403 FORBIDDEN** — platform_admin should NOT access platform settings | |
| 5.8 | Log in as User B (billing_admin) | Redirected to system dashboard | |
| 5.9 | Navigate to `/system/subscriptions` | PAGE LOADS — billing_admin can access subscriptions | |
| 5.10 | Navigate to `/system/signup-requests` | **403 FORBIDDEN** — billing_admin should NOT access signups | |
| 5.11 | Log in as User C (support_agent) | Redirected to system dashboard | |
| 5.12 | Navigate to `/system/signup-requests` | PAGE LOADS — support_agent can VIEW (but approve/reject buttons hidden/disabled) | |

---

## Step 6 — Test Login-as Impersonation

**Prerequisite:** A tenant database exists with a company_admin user (from Step 4).

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 6.1 | Log in as support_agent (User C) on central domain | Support dashboard loads | |
| 6.2 | Visit a URL like `/system/accounts` (or any page with a "Login As" button for a client admin) | See list of client accounts | |
| 6.3 | Submit a POST to `/system/impersonate/{targetUserId}` where targetUserId is the client admin's ID | Redirected to tenant subdomain URL | |
| 6.4 | You land on the tenant subdomain as the client admin | Dashboard loads on the tenant subdomain | |
| 6.5 | Orange banner appears at the top | "WidelyHR support is assisting you in this session." with "End Session" button | |
| 6.6 | Browse a few pages (e.g., /hr/employees, /payroll/dashboard) | Banner stays visible on every page | |
| 6.7 | Check `impersonation_sessions` table in main DB | New row with `support_user_id`, `target_user_id`, `token`, `started_at` | |
| 6.8 | Click "End Session" button in the banner | Logged out, redirected to central domain login page | |
| 6.9 | Check `impersonation_sessions` table again | Same row now has `ended_at` filled in, `pages_visited` has JSON array | |

**If you can't access the POST URL directly,** create a simple test form:
```html
<form method="POST" action="/system/impersonate/{TARGET_USER_ID}">
    @csrf
    <button>Impersonate</button>
</form>
```
Replace `{TARGET_USER_ID}` with the actual user ID of the client admin.

---

## Step 7 — Test Refund Workflow

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 7.1 | Log in as billing_admin | Dashboard loads | |
| 7.2 | POST to `/system/refunds` with `amount=50000, reason=test` (use curl or a form) | "Refund approved and processing." (₦50K ≤ ₦100K threshold) | |
| 7.3 | Check `refunds` table | New row with `status = 'approved'`, `approved_at` timestamp | |
| 7.4 | POST to `/system/refunds` with `amount=500000, reason=test` | "Refund submitted for approval." (₦500K > ₦100K threshold) | |
| 7.5 | Check `refunds` table | New row with `status = 'pending_approval'` | |
| 7.6 | Log in as super_admin, check notifications | Refund approval notification received | |
| 7.7 | POST to `/system/refunds/{id}/approve` | "Refund approved." message | |
| 7.8 | Check `refunds` table | Row now has `status = 'approved'`, `approved_by` set, `approved_at` filled | |

**Test forms for Step 7:**
```html
<!-- Initiate refund (billing_admin) -->
<form method="POST" action="/system/refunds">
    @csrf
    <input type="number" name="amount" value="50000" step="0.01">
    <textarea name="reason">Test refund</textarea>
    <button>Submit Refund</button>
</form>

<!-- Approve refund (super_admin) -->
<form method="POST" action="/system/refunds/1/approve">
    @csrf
    <button>Approve</button>
</form>
```

---

## Step 8 — Test Tenant Subdomain Access

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 8.1 | From Step 4, note the subdomain of the approved company | E.g., `acme.your-staging-domain.com` | |
| 8.2 | Visit the tenant subdomain in a new browser/incognito window | Login page appears | |
| 8.3 | Log in with the admin credentials from Step 3 | Successfully logged in, redirected to dashboard | |
| 8.4 | Navigate to HR, Payroll, Attendance modules | All module pages load correctly | |
| 8.5 | Check that data is scoped to the company | No data from other companies visible | |
| 8.6 | If you have a second company on the same database | Company switcher dropdown appears, switching works | |

---

## Step 9 — Test Cross-Tenant Isolation

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 9.1 | Log in as a user from Company A on `a.your-staging-domain.com` | Dashboard loads | |
| 9.2 | In the same browser, navigate to `b.your-staging-domain.com` | Redirected to login page (auth fails because user doesn't exist in Company B's database) | |
| 9.3 | Log in as super_admin on central domain, navigate to `a.your-staging-domain.com` | Redirected away by RedirectSuperAdminFromClientRoutes middleware | |

---

## Step 10 — Test Platform Role Tenant Isolation

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 10.1 | Create a new platform_admin user in the main DB | User exists in main DB `users` table | |
| 10.2 | Check tenant databases for this user | **NOT found** — platform staff are never synced to tenant DBs | |
| 10.3 | Try logging in as this platform_admin on a tenant subdomain | Login fails (user doesn't exist in tenant DB) → correct behavior | |

---

## Step 11 — Run the Test Suite (if possible)

If you can access the server via cPanel's "Terminal" feature or can create a PHP script:

```php
<?php
// test-runner.php — place in public/ directory, visit once, then DELETE
echo "<pre>";
chdir(dirname(__DIR__));
$output = shell_exec('php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php tests/Unit/TenantInfrastructureTest.php tests/Unit/DemoEnvironmentTest.php --no-configuration --bootstrap vendor/autoload.php 2>&1');
echo $output;
$output2 = shell_exec('php vendor/bin/phpunit tests/Unit/CompanyOnboardingChecklistTest.php tests/Unit/ClientOnboardingTest.php tests/Unit/CompanyPolicyFormTest.php tests/Unit/CpanelDatabasePrefixTest.php tests/Unit/TenantHostRedirectTest.php --no-configuration --bootstrap vendor/autoload.php 2>&1');
echo $output2;
echo "</pre>";
```

**Expected:** **130 tests / 234 assertions** (tenant/demo) + **46 tests / 215 assertions** (onboarding/policy/deployment).

**⚠️ DELETE this file after use — never leave test runners in public/**

---

## Step 12 — Verify Caches

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 12.1 | Visit any page | No "Class not found" or "View not found" errors | |
| 12.2 | Check that the `source` badge shows on `/system/signup-requests` | Demo = blue "Demo" badge, Trial = blue "Trial" badge | |
| 12.3 | Check that `admin` role is gone | In `/admin/roles`, `admin` should NOT appear. `company_admin` should be present | |
| 12.4 | After any `Data/*.php` deploy, run `php scripts/clear-tenant-model-config-cache.php` (or visit `/clear-cache` on a tenant subdomain) | Tenant `model_config_*` cache rows cleared; changed form config (e.g. policy Company selector) appears | |

---

## Step 13 — Session 4: Persistent "Getting Started" Checklist

> Reference: `docs/project/getting-started-checklist.md`.

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 13.1 | Log in as a newly provisioned `company_admin` on their tenant subdomain | Lands on `/admin/dashboard` with the **Getting Started** card at the top (not `/getting-started`) | |
| 13.2 | Inspect the tasks | Checklist shows progress %, per-task CTAs, and auto-detected tasks ticked (e.g. profile if address set, structure/people if data exists) | |
| 13.3 | Click **Skip** on a pending task, reload | Status persists as Skipped; **Resume** restores pending | |
| 13.4 | Open Company Policies from the checklist (or `/hr/company-policies`), click **Add** | In All Companies mode the form shows a **Company** selector; saving succeeds | |
| 13.5 | Return to dashboard and refresh | Policy auto-detection ticks "Set up your company policies"; progress updates | |
| 13.6 | **Mark done** then **Undo** on the manual task ("Explore your HR dashboard") | Completed → Undo returns it to pending and it stays pending; auto-detected completed tasks show "Auto-detected" instead of Undo | |
| 13.7 | Complete or skip every task | Card disappears; `companies.onboarding_completed = 1` with `onboarding_completed_at` | |
| 13.8 | Open `/getting-started` manually | Guided wizard still loads and saves tasks (profile/structure/people) | |
| 13.9 | Log in on the shared demo subdomain | No Getting Started card (demo never onboarded) | |
| 13.10 | Log in as an employee user | No Getting Started card; gate does not interfere | |

---

## Step 14 — Session 5: cPanel DB Naming & Tenant Host Redirects

> Reference: `docs/project/cpanel-deployment-readiness.md`.

| # | Action | Expected Result | ✅ |
|---|--------|-----------------|-----|
| 14.1 | Visit `/system/database-pool` (super_admin) | Suggested `CREATE DATABASE` SQL uses the configured prefix (e.g. `widelyh_client_001`); placeholder matches | |
| 14.2 | Create a DB in cPanel named e.g. `widelyh_db-001`, then add it via **Add to Pool** | Accepted (hyphens allowed); row appears in the pool; invalid/too-long names are skipped | |
| 14.3 | Approve a signup so provisioning uses a prefixed DB | Migrations run in the prefixed physical DB; admin user replicated; company `database_name` = exact physical name | |
| 14.4 | Log in on the new tenant subdomain | Login works; `companies`, sessions and cache are in the prefixed tenant DB; checklist appears | |
| 14.5 | Visit `https://<tenant>.widelyhr.com/` as a guest | **302 → `/login`** (no marketing landing page) | |
| 14.6 | Visit `https://<tenant>.widelyhr.com/` as an authenticated admin / employee | **302 → `/admin/dashboard`** (admin) / **`/hr/my-portal`** (employee) | |
| 14.7 | Visit `https://<tenant>.widelyhr.com/signup` or `/demo` as a guest | **302 → `https://widelyhr.com/signup`** (or `/demo`) | |
| 14.8 | Visit `https://unknown-subdomain.widelyhr.com/` | **404** (unknown subdomain under the app domain) | |
| 14.9 | Visit `https://widelyhr.com/` and `https://www.widelyhr.com/` | Marketing landing page renders normally | |
| 14.10 | Visit `https://demo.widelyhr.com/` as a guest; then log in | `/` → `/login`; demo login lands on the admin dashboard with no checklist | |
| 14.11 | Run `php artisan demo:reset --sync` (or web reset) with the prefixed demo DB | Completes even if the cPanel user lacks `CREATE DATABASE` privilege (warning logged only) | |

---

## Summary

| Step | What | Critical? |
|------|------|:---------:|
| 0 | Deploy | ✅ |
| 1 | Landing page | |
| 2 | Demo request flow | |
| 3 | Signup flow | ✅ |
| 4 | Admin signup approval | ✅ |
| 5 | Platform staff roles | ✅ |
| 6 | Login-as impersonation | |
| 7 | Refund workflow | |
| 8 | Tenant subdomain access | ✅ |
| 9 | Cross-tenant isolation | ✅ |
| 10 | Platform role tenant isolation | ✅ |
| 11 | Test suite | ✅ |
| 12 | Verify caches | |
| 13 | Getting Started checklist | ✅ |
| 14 | cPanel DB naming & tenant host redirects | ✅ |

**If any critical step fails, do NOT merge to main.** Report the failure with the exact URL, action taken, and expected vs actual result.
