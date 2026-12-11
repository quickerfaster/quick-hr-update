# AI Handoff — Build Tenant Resolution Middleware

> Paste this entire document into a new AI session to continue development.

---

## Task

Build a **tenant resolution middleware** that switches the database connection based on the request subdomain. This enables true database-per-tenant without the complexity of Stancl/Tenancy.

**Goal:** When a user visits `acme.widelyhr.com`, the app switches to the `client_001` database (assigned to that company). When they visit `demo.widelyhr.com`, it switches to `client_002`.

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

### Staging Server
- **URL:** `https://agriwatts-demo.quickerfaster.com`
- **Deploy:** cPanel Git Version Control → Pull/Deploy
- **PHP:** `ea-php84`

---

## Current Architecture

### Multi-Tenancy Model (Two Levels)

```
Level 1: Database Isolation (per client)
─────────────────────────────────────────
acme.widelyhr.com    → client_001 database
demo.widelyhr.com    → client_002 database

Level 2: Company Scoping (within one database)
──────────────────────────────────────────────
client_001 database contains:
  ├─ Company: "Acme Nigeria Ltd" (company_id=1)
  ├─ Company: "Acme Subsidiary"   (company_id=2)
  └─ HasCompanyScope trait filters by company_id
```

### What's Already Built

| Component | File | Purpose |
|-----------|------|---------|
| `DatabasePool` model | [`app/Models/DatabasePool.php`](app/Models/DatabasePool.php) | Tracks pre-created databases (available/assigned) |
| `database_pool` table | Migration `2026_12_11_000002` | `database_name`, `status`, `company_id` |
| `ProvisionAccount` job | [`app/Jobs/ProvisionAccount.php`](app/Jobs/ProvisionAccount.php) | Assigns DB, runs migrations, creates company/user/subscription |
| `CheckDatabasePool` job | [`app/Jobs/CheckDatabasePool.php`](app/Jobs/CheckDatabasePool.php) | Alerts when pool is low |
| `companies` table | Existing | Has `subdomain` and `database_name` columns |
| Wildcard DNS | `*.widelyhr.com` on cPanel | Routes all subdomains to the app |

### The Gap (What Needs to Be Built)

When a user visits `acme.widelyhr.com`, the app still uses the **main database** (`honestee`). The client-specific database exists but is never switched to. We need middleware that:

1. Reads the subdomain from `request()->getHost()`
2. Looks up the company by subdomain in the `companies` table
3. Switches the database connection to `company->database_name`
4. Falls back to the main database for the central domain (`widelyhr.com`)

---

## What to Build

### 1. Tenant Resolution Middleware

**File:** `app/Http/Middleware/ResolveTenant.php`

```php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class ResolveTenant
{
    public function handle(Request $request, Closure $next)
    {
        $host = $request->getHost();
        
        // Central domain — use main database
        $centralDomains = [parse_url(config('app.url'), PHP_URL_HOST), 'widelyhr.com', 'hr-consuming-app.test'];
        if (in_array($host, $centralDomains)) {
            return $next($request);
        }
        
        // Extract subdomain
        $parts = explode('.', $host);
        $subdomain = $parts[0];
        
        // Look up company
        $company = \App\Modules\Hr\Models\Company::where('subdomain', $subdomain)->first();
        
        if ($company && $company->database_name) {
            Config::set('database.connections.mysql.database', $company->database_name);
            DB::purge('mysql');
            DB::reconnect('mysql');
        }
        
        return $next($request);
    }
}
```

### 2. Register Middleware

**File:** `bootstrap/app.php`

Add to the web middleware group:
```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->web(append: [
        \App\Http\Middleware\ResolveTenant::class, // ← ADD THIS FIRST
        'qf.resolve-company-context',
        // ... existing middleware
    ]);
})
```

### 3. Update Company Model (if needed)

Ensure the `Company` model has `subdomain` and `database_name` fillable/columns. Check [`app/Modules/Hr/Models/Company.php`](app/Modules/Hr/Models/Company.php).

### 4. Update ProvisionAccount Job

The [`ProvisionAccount`](app/Jobs/ProvisionAccount.php) job already sets `database_name` on the company record. Verify it's working correctly.

---

## UILibrary Philosophy (Context)

- The UILibrary is a **Laravel package** at `/Users/mac/Projects/Libraries/ui-library`
- It provides navigation, data tables, dashboards, workflows, and Livewire components
- The consuming app publishes views to `resources/views/vendor/qf-core/`
- Navigation is config-driven via `Config/navigation.php` files
- Multi-tenancy is handled at the consuming app level, not the library level
- The library uses `HasCompanyScope` for company-level data isolation within a database

---

## Key Files to Reference

| File | Relevance |
|------|-----------|
| [`app/Models/DatabasePool.php`](app/Models/DatabasePool.php) | Database pool model |
| [`app/Jobs/ProvisionAccount.php`](app/Jobs/ProvisionAccount.php) | Account provisioning job |
| [`app/Jobs/CheckDatabasePool.php`](app/Jobs/CheckDatabasePool.php) | Pool monitoring job |
| [`bootstrap/app.php`](bootstrap/app.php) | Middleware registration |
| [`app/Modules/Hr/Models/Company.php`](app/Modules/Hr/Models/Company.php) | Company model (check subdomain/database_name) |
| [`config/database.php`](config/database.php) | Database connections |
| [`app/Modules/Attendance/Config/navigation.php`](app/Modules/Attendance/Config/navigation.php) | Example navigation config |
| [`docs/user/devices/README.md`](docs/user/devices/README.md) | User-facing docs |
| [`plans/third-party-device-integration-remaining.md`](plans/third-party-device-integration-remaining.md) | Remaining work checklist |

---

## What Was Achieved This Session

### Device Integration
- Phases 1-2: Ingestion pipeline (ZKTeco + Hikvision), management UI
- Attendance calculator fix (no-policy fallback with `present_no_policy` status)
- Default sort (library + 6 data configs)
- Devices overview dashboard with proper navigation
- Setup guides (inline + docs)

### Android Apps
- Chrome Custom Tabs for ESS (replaced WebView)
- Download links on My Portal + Kiosk Devices
- Build scripts auto-copy APKs to `public/downloads/`
- QR setup page for Clock App auto-configuration

### Signup/Onboarding
- Landing page with per-employee pricing (₦500–₦1,000/employee)
- 4-step signup wizard (Livewire)
- Billing infrastructure (Paystack, subscriptions, invoices)
- Trial period (14 days) + onboarding wizard
- Signup requests admin page at `/system/signup-requests`
- Demo-first CTA strategy

### Account Provisioning
- `DatabasePool` model + migration
- `ProvisionAccount` job (DB assignment, migrations, company/user creation, welcome email)
- `CheckDatabasePool` job (low pool alert)
- Approve button dispatches provisioning

### Testing
- 50+ unit tests across all features
- All migrations and seeders verified

---

## Pre-Code Checklist
- [ ] Read [`app/Jobs/ProvisionAccount.php`](app/Jobs/ProvisionAccount.php) to understand the provisioning flow
- [ ] Read [`app/Models/DatabasePool.php`](app/Models/DatabasePool.php) to understand the pool
- [ ] Read [`bootstrap/app.php`](bootstrap/app.php) to see existing middleware
- [ ] Check [`app/Modules/Hr/Models/Company.php`](app/Modules/Hr/Models/Company.php) for `subdomain` and `database_name` columns
- [ ] Understand the two-level multi-tenancy: database-per-client + HasCompanyScope within DB

## Post-Code Checklist
- [ ] Run `php artisan optimize:clear` after adding middleware
- [ ] Test with a company that has `database_name` set
- [ ] Test that the central domain still uses the main database
- [ ] Test that subdomain without a matching company falls back to main DB
- [ ] Write unit test for the middleware
- [ ] Commit and push both repos (consuming app + UILibrary if changed)
- [ ] Deploy to staging and verify

---

## Unit Test Requirements

Write a test similar to existing tests in `tests/Unit/`:

1. **Test that middleware class exists** — file exists at `app/Http/Middleware/ResolveTenant.php`
2. **Test that middleware is registered** — `bootstrap/app.php` references `ResolveTenant::class`
3. **Test that Company model has required columns** — `subdomain` and `database_name` exist
4. **Test that ProvisionAccount job sets database_name** — verify in the job code
5. **Test that DatabasePool model works** — `getNextAvailable()` and `availableCount()`

Use the pattern from existing tests:
- Extend `PHPUnit\Framework\TestCase` (no Laravel boot)
- Use `#[Test]` attribute
- Load configs/files directly via `require` or `file_get_contents`

---

## Quick Commands
```bash
# Clear cache after middleware changes
php artisan optimize:clear

# Run unit tests
php vendor/bin/phpunit tests/Unit/

# Run specific test
php vendor/bin/phpunit tests/Unit/TenantMiddlewareTest.php

# Git commit + push
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
git add -A && git commit -m "feat: add tenant resolution middleware" && git push

# Update UI Library if changed
cd /Users/mac/Projects/Libraries/ui-library
git add -A && git commit -m "feat: tenant middleware support" && git push
```
