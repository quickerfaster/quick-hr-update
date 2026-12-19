# Platform Staff Roles — Detailed Implementation Plan

> **Status:** ✅ Implemented (Phases A–I complete, 91 tests passing)
> **Date:** 2026-12-19
> **Branch:** `feature/multitenancy`
> **Predecessor:** [`ai-handoff-platform-staff-roles.md`](ai-handoff-platform-staff-roles.md) (analysis + decisions)

---

## Execution Order

Phases A → I must run in order. Each phase ends with passing tests before the next begins.

| Phase | Deliverable | Depends On |
|-------|-------------|------------|
| A | Platform permissions + staff roles seeded | — |
| B | `/system/*` routes gated by permission | A |
| C | Configurable bypass list; `admin` removed from bypass | A |
| D | Role hierarchy + admin→company_admin migration | C |
| E | Platform roles excluded from tenant sync | A |
| F | Demo notification targets staff roles | A |
| G | Login-as impersonation module | A, B |
| H | Refund workflow with threshold approval | A, B |
| I | Full test suite | A–H |

---

## Phase A — Platform Permissions + Staff Roles

### A.1 New Permissions (12)

Seed into Spatie `permissions` table (guard `web`):

| Permission | Purpose |
|-----------|---------|
| `manage_signup_requests` | Approve/reject signups, dispatch ProvisionAccount |
| `manage_demo_requests` | View/handle demo requests |
| `manage_plans` | CRUD plans |
| `manage_subscriptions` | CRUD subscriptions |
| `manage_invoices` | CRUD invoices, payments |
| `manage_client_accounts` | View/manage client accounts |
| `manage_devices` | Device management |
| `manage_platform_settings` | `/system/settings/*` — super_admin ONLY |
| `manage_database_pool` | Database pool management — super_admin ONLY |
| `view_platform_analytics` | Dashboard overviews |
| `initiate_refunds` | Create refund requests |
| `approve_refunds` | Approve refunds above threshold — super_admin ONLY |

### A.2 New Roles (3)

| Role | Permissions |
|------|-------------|
| `platform_admin` | manage_signup_requests, manage_demo_requests, manage_plans, manage_subscriptions, manage_invoices, manage_client_accounts, manage_devices, view_platform_analytics, initiate_refunds |
| `billing_admin` | manage_subscriptions, manage_invoices, initiate_refunds, view_platform_analytics |
| `support_agent` | view_signup_requests, view_demo_requests, view_subscriptions, view_client_accounts, view_platform_analytics |

> Note: `view_signup_requests`, `view_demo_requests`, `view_subscriptions`, `view_client_accounts` are read-only variants — add them to the permission list (total 16 permissions).

### A.3 Files to Change

| File | Change |
|------|--------|
| [`src/Core/Admin/Database/Seeders/RoleSeeder.php`](../../Libraries/ui-library/src/Core/Admin/Database/Seeders/RoleSeeder.php) | Add 16 permissions + 3 roles with permission assignments |
| [`src/Core/Admin/Config/permissions.php`](../../Libraries/ui-library/src/Core/Admin/Config/permissions.php) | Add platform permissions to `extra` array |
| [`app/Modules/Hr/Database/Seeders/HrRoleSeeder.php`](../app/Modules/Hr/Database/Seeders/HrRoleSeeder.php) | Ensure platform roles exist (defensive, like super_admin/company_admin) |

### A.4 Tests

- `tests/Unit/PlatformRolesTest.php` (new):
  - `platform_roles_exist_in_seeder` — RoleSeeder creates platform_admin, billing_admin, support_agent
  - `platform_permissions_exist` — all 16 permissions in seeder
  - `platform_admin_has_expected_permissions` — permission set matches A.2 table
  - `billing_admin_has_expected_permissions`
  - `support_agent_has_expected_permissions`
  - `super_admin_retains_all_permissions`

---

## Phase B — Permission-Gates on `/system/*` Routes

### B.1 Route → Permission Mapping

File: [`src/Core/System/Routes/web.php`](../../Libraries/ui-library/src/Core/System/Routes/web.php)

| Route | Current Gate | New Gate |
|-------|-------------|----------|
| `/system/dashboard` | RequireSuperAdmin | `can:view_platform_analytics` |
| `/system/signup-requests` (GET) | RequireSuperAdmin | `can:manage_signup_requests` |
| `/system/signup-requests/{id}/approve` (POST) | RequireSuperAdmin | `can:manage_signup_requests` |
| `/system/signup-requests/{id}/reject` (POST) | RequireSuperAdmin | `can:manage_signup_requests` |
| `/system/plans` | RequireSuperAdmin | `can:manage_plans` |
| `/system/subscriptions` | RequireSuperAdmin | `can:manage_subscriptions` |
| `/system/invoices` | RequireSuperAdmin | `can:manage_invoices` |
| `/system/payments` | RequireSuperAdmin | `can:manage_invoices` |
| `/system/trials` | RequireSuperAdmin | `can:manage_subscriptions` |
| `/system/renewals` | RequireSuperAdmin | `can:manage_subscriptions` |
| `/system/accounts` | RequireSuperAdmin | `can:manage_client_accounts` |
| `/system/devices` | RequireSuperAdmin | `can:manage_devices` |
| `/system/announcements` | RequireSuperAdmin | `can:manage_platform_settings` |
| `/system/settings` + sub-pages | RequireSuperAdmin | `can:manage_platform_settings` |
| `/system/onboarding`, `/system/tours` | RequireSuperAdmin | `can:manage_platform_settings` |
| `/system/dashboard-*` overviews | RequireSuperAdmin | `can:view_platform_analytics` |

### B.2 Implementation Pattern

```php
// BEFORE
Route::middleware(['web', 'auth', RequireSuperAdmin::class])->group(function () {
    Route::get('/system/signup-requests', ...);
});

// AFTER
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/system/signup-requests', ...)
        ->middleware('can:manage_signup_requests');
    Route::get('/system/settings', ...)
        ->middleware('can:manage_platform_settings');
});
```

super_admin keeps access via the existing `Gate::before` bypass in [`AppServiceProvider`](../app/Providers/AppServiceProvider.php:45).

### B.3 Keep `RequireSuperAdmin` For

- `/system/settings/security`, `/system/settings/backups`, `/system/settings/system-logs` — infrastructure-critical, super_admin only (use `can:manage_platform_settings` + role check, or keep RequireSuperAdmin on these 3 routes)
- Database pool UI (when built) — `can:manage_database_pool`

### B.4 Tests

- `tests/Unit/SystemRouteGatesTest.php` (new):
  - `signup_routes_use_permission_gate` — file contains `can:manage_signup_requests`
  - `settings_routes_use_permission_gate` — file contains `can:manage_platform_settings`
  - `subscription_routes_use_permission_gate`
  - `security_routes_remain_super_admin_only`

---

## Phase C — Configurable Bypass List; Remove `admin`

### C.1 Files to Change

| File | Change |
|------|--------|
| [`src/Services/AccessControl/AuthorizationService.php`](../../Libraries/ui-library/src/Services/AccessControl/AuthorizationService.php) | `isBypassAllowed()` reads `config('ui-library.authorization.bypass_roles', self::ADMIN_ROLES_ARRAY)` |
| [`src/Config/ui-library.php`](../../Libraries/ui-library/src/Config/ui-library.php) | Add `authorization.bypass_roles` config key |
| [`src/Services/AccessControl/AuthorizationService.php`](../../Libraries/ui-library/src/Services/AccessControl/AuthorizationService.php) | Change `ADMIN_ROLES_ARRAY` default to `['super_admin', 'company_admin']` (remove `admin`) |

### C.2 Config Addition

```php
// src/Config/ui-library.php
'authorization' => [
    'bypass_roles' => ['super_admin', 'company_admin'],
],
```

### C.3 `isBypassAllowed()` Change

```php
public static function isBypassAllowed(?Authenticatable $user): bool
{
    if (!$user) {
        return false;
    }

    $bypassRoles = (array) config('ui-library.authorization.bypass_roles', self::ADMIN_ROLES_ARRAY);

    if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($bypassRoles)) {
        return true;
    }

    // SUPER_ADMIN_EMAIL fallback unchanged
    ...
}
```

### C.4 Give `admin` Explicit Permissions (Safety Net)

In [`RoleSeeder.php`](../../Libraries/ui-library/src/Core/Admin/Database/Seeders/RoleSeeder.php), give `admin` the SAME permission set as `company_admin` so existing admin users keep working via explicit permissions until Phase D migrates them.

### C.5 Tests

- `tests/Unit/BypassConfigTest.php` (new):
  - `bypass_roles_config_exists` — config key present
  - `admin_not_in_default_bypass_list` — default array excludes `admin`
  - `is_bypass_allowed_reads_config` — static analysis: method contains `config('ui-library.authorization.bypass_roles'`

---

## Phase D — Role Hierarchy + admin→company_admin Migration

### D.1 Hierarchy Update

File: [`src/Config/ui-library.php`](../../Libraries/ui-library/src/Config/ui-library.php) `role_assignment.hierarchy`:

```php
'hierarchy' => [
    'super_admin'    => ['*'],
    'platform_admin' => ['support_agent', 'billing_admin', 'company_admin',
                         'hr_manager', 'hr_officer', 'payroll_officer',
                         'accountant', 'manager', 'supervisor', 'recruiter', 'employee'],
    'billing_admin'  => ['support_agent'],
    'support_agent'  => [],
    'company_admin'  => [ ...existing... ],
    // ... rest unchanged
],
```

### D.2 Migration Seeder (new file)

`database/seeders/AdminRoleMigrationSeeder.php` (consuming app):

```php
// 1. Reassign all 'admin' users to 'company_admin'
$adminRole = Role::findByName('admin');
foreach (User::role('admin')->get() as $user) {
    $user->removeRole('admin');
    $user->assignRole('company_admin');
}
// 2. Delete the 'admin' role
$adminRole->delete();
```

### D.3 Sweep ~73 References

Files containing `'admin'` in role arrays (configs, middleware, seeders). Replace `'admin'` with `'company_admin'` where it means client admin; remove where redundant. Key files:

| File | Change |
|------|--------|
| [`app/Http/Middleware/EnsureModuleDashboardAccess.php`](../app/Http/Middleware/EnsureModuleDashboardAccess.php) | `['super_admin', 'admin', 'company_admin']` → `['super_admin', 'company_admin']` |
| [`app/Providers/FortifyServiceProvider.php`](../app/Providers/FortifyServiceProvider.php) | Same replacement in redirect logic |
| Module `Config/navigation.php`, `Config/quick-actions.php` (7 modules) | Replace `'admin'` with `'company_admin'` |
| Module `Database/Seeders/*RoleSeeder.php` (4 modules) | Replace `'admin'` in `$adminRoles` arrays |
| [`src/Core/Admin/Config/permissions.php`](../../Libraries/ui-library/src/Core/Admin/Config/permissions.php) | No change (permissions, not roles) |

> Use `grep -rn "'admin'" app/ src/ --include="*.php"` to find all occurrences. Replace ONLY role-array occurrences, not permission names or route paths.

### D.4 Tests

- `tests/Unit/AdminRoleMigrationTest.php` (new):
  - `hierarchy_has_platform_roles` — config contains platform_admin, billing_admin, support_agent
  - `hierarchy_super_admin_can_assign_all`
  - `hierarchy_platform_admin_cannot_assign_super_admin`
  - `migration_seeder_exists`
  - `no_admin_role_in_bypass_or_middleware` — grep-style assertions on key files

---

## Phase E — Exclude Platform Roles from Tenant Sync

### E.1 Files to Change

| File | Change |
|------|--------|
| [`app/Observers/UserTenantSyncObserver.php`](../app/Observers/UserTenantSyncObserver.php) | Skip sync when user has any platform role |
| [`app/Listeners/SyncUserToTenantDatabase.php`](../app/Listeners/SyncUserToTenantDatabase.php) | Add platform-role guard in `sync()` and `remove()` |

### E.2 Platform Roles Constant

Add to [`app/Models/User.php`](../app/Models/User.php) or a new `app/Support/PlatformRoles.php`:

```php
public const PLATFORM_ROLES = ['super_admin', 'platform_admin', 'billing_admin', 'support_agent'];
```

### E.3 Guard Pattern

```php
// In UserTenantSyncObserver::created/updated/deleted
if ($user->hasAnyRole(PlatformRoles::PLATFORM_ROLES)) {
    return; // platform staff never sync to tenant DBs
}
```

### E.4 Tests

- `tests/Unit/PlatformRoleSyncTest.php` (new):
  - `observer_skips_platform_roles` — file contains platform role guard
  - `sync_listener_skips_platform_roles`
  - `platform_roles_constant_exists`

---

## Phase F — Demo Notification Targets

### F.1 File to Change

[`app/Http/Livewire/DemoRequestForm.php`](../app/Http/Livewire/DemoRequestForm.php):

```php
// BEFORE
$superAdmins = User::role('super_admin')->get();

// AFTER
$notifyRoles = config('tenancy.demo_notification_roles', ['super_admin', 'platform_admin']);
$recipients = User::role($notifyRoles)->get();
```

### F.2 Config Addition

[`config/tenancy.php`](../config/tenancy.php):

```php
'demo_notification_roles' => ['super_admin', 'platform_admin'],
```

### F.3 Tests

- `tests/Unit/DemoNotificationTest.php` (new):
  - `demo_form_notifies_platform_roles` — file contains `demo_notification_roles`
  - `config_has_demo_notification_roles`

---

## Phase G — Login-as Impersonation (Largest Phase)

### G.1 New Model + Migration

`app/Models/ImpersonationSession.php` + migration `create_impersonation_sessions_table`:

| Column | Type | Purpose |
|--------|------|---------|
| `id` | bigint PK | |
| `support_user_id` | bigint FK users | Who impersonated |
| `target_user_id` | bigint FK users | Whom they impersonated |
| `company_id` | bigint nullable | Tenant company context |
| `token` | string(64) unique | Signed session token |
| `started_at` | timestamp | |
| `ended_at` | timestamp nullable | |
| `pages_visited` | json nullable | Audit trail of pages |

### G.2 New Controller

`app/Http/Controllers/ImpersonationController.php`:

| Route | Method | Action |
|-------|--------|--------|
| `POST /system/impersonate/{userId}` | start | Validate caller has `support_agent`+ role; target has client role; create session + token; redirect to tenant subdomain with token |
| `POST /impersonation/end` | end | End session, log ended_at, redirect support agent back to central domain |

### G.3 Token Flow (MT-aware)

```
1. Support agent (central domain) clicks "Login as" on /system/accounts
2. Controller validates: caller role ∈ {support_agent, platform_admin, super_admin}
   target role ∈ client roles (company_admin, hr_manager, ...) — NEVER platform roles
3. Creates ImpersonationSession in MAIN DB with signed token
4. Redirects to: https://{client-subdomain}.widelyhr.com/impersonation/{token}
5. Tenant request: ResolveTenant switches DB (subdomain → client DB)
6. Impersonation middleware validates token against MAIN DB session record
7. Auth logs in as target user (retrieved from TENANT DB)
8. Session flagged: impersonation_session_id in session
9. Banner renders on every page: "WidelyHR support is assisting you"
10. Logout or /impersonation/end → session ends, audit written to MAIN DB
```

### G.4 New Middleware

`app/Http/Middleware/ImpersonationBanner.php` — injects banner data into views when session has `impersonation_session_id`.

### G.5 Banner View

`resources/views/components/impersonation-banner.blade.php` — persistent top banner, dismissible only by ending the session.

### G.6 Security Controls (must all be implemented)

1. Caller role check: `support_agent`, `platform_admin`, `super_admin` only
2. Target role check: client roles only — reject `super_admin`, `platform_admin`, `billing_admin`, `support_agent`
3. Token: 64-char random, single-use, expires in 10 minutes if unused
4. Audit: every page view during impersonation appended to `pages_visited`
5. Banner: visible on every page, cannot be dismissed
6. Tenant-only: impersonation routes only work on tenant subdomains (ResolveTenant handles DB switch; central domain rejects the token route)
7. `ended_at` written on logout via event listener

### G.7 Files Summary

| File | Type |
|------|------|
| `app/Models/ImpersonationSession.php` | New model |
| `database/migrations/..._create_impersonation_sessions_table.php` | New migration |
| `app/Http/Controllers/ImpersonationController.php` | New controller |
| `app/Http/Middleware/ImpersonationBanner.php` | New middleware |
| `resources/views/components/impersonation-banner.blade.php` | New view |
| `routes/web.php` | Add impersonation routes |
| `app/Listeners/LogImpersonationPageView.php` | New listener (page view audit) |

### G.8 Tests

- `tests/Unit/ImpersonationTest.php` (new):
  - `impersonation_model_exists`
  - `impersonation_migration_exists`
  - `controller_rejects_platform_targets` — file contains platform role rejection
  - `controller_checks_caller_role`
  - `token_is_single_use_and_expiring`
  - `banner_middleware_exists`
  - `audit_listener_exists`

---

## Phase H — Refund Workflow with Threshold Approval

### H.1 New Model + Migration

`app/Models/Refund.php` + migration `create_refunds_table`:

| Column | Type | Purpose |
|--------|------|---------|
| `id` | bigint PK | |
| `invoice_id` | bigint FK invoices | |
| `amount` | decimal(12,2) | |
| `reason` | text | |
| `status` | string | `pending_approval`, `approved`, `rejected`, `processed` |
| `requested_by` | bigint FK users | billing_admin |
| `approved_by` | bigint FK users nullable | super_admin |
| `approved_at` | timestamp nullable | |
| `paystack_refund_code` | string nullable | |

### H.2 Threshold Config

[`config/tenancy.php`](../config/tenancy.php):

```php
'refund_approval_threshold' => env('REFUND_APPROVAL_THRESHOLD', 100000), // ₦100,000
```

### H.3 Flow

```
1. billing_admin initiates refund (amount, reason) → status=pending_approval
2. If amount <= threshold → auto-approved, processed via Paystack API
3. If amount > threshold → notification to super_admin
4. super_admin approves/rejects → status=approved/rejected
5. On approve → Paystack refund API call → status=processed
```

### H.4 Files Summary

| File | Type |
|------|------|
| `app/Models/Refund.php` | New model |
| `database/migrations/..._create_refunds_table.php` | New migration |
| `app/Http/Controllers/RefundController.php` | New controller |
| `app/Notifications/RefundApprovalRequest.php` | New notification |
| `routes/web.php` | Add refund routes (permission-gated) |

### H.5 Tests

- `tests/Unit/RefundWorkflowTest.php` (new):
  - `refund_model_exists`
  - `refund_migration_exists`
  - `threshold_config_exists`
  - `refund_routes_use_permission_gates` — `can:initiate_refunds`, `can:approve_refunds`

---

## Phase I — Full Test Suite

### I.1 Commands

```bash
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --class=RoleSeeder
php artisan db:seed --class=AdminRoleMigrationSeeder
php vendor/bin/phpunit tests/Unit/ --no-configuration --bootstrap vendor/autoload.php
```

### I.2 Manual Verification Checklist

- [ ] super_admin: full access to /system/* including settings/security
- [ ] platform_admin: signup approvals work; /system/settings 403s
- [ ] billing_admin: subscriptions/invoices work; /system/plans 403s
- [ ] support_agent: read-only views; approve buttons hidden/403
- [ ] admin role: gone from role list; former admin users now company_admin
- [ ] Impersonation: support agent logs in as client admin on tenant subdomain; banner shows; audit log written; logout ends session
- [ ] Refund: billing_admin initiates ₦50K refund → auto-approved; ₦500K refund → super_admin approval required
- [ ] Tenant sync: creating a platform_admin user does NOT create a row in any tenant DB
- [ ] Demo request: notification reaches platform_admin + super_admin

### I.3 Commit Strategy

One commit per phase (A–I), each with passing tests:

```bash
git add -A
git commit -m "feat(platform-roles): Phase A — permissions + staff roles"
git push origin feature/multitenancy
```

---

## Risk Register

| Risk | Mitigation |
|------|-----------|
| `admin` removal breaks existing users | Phase C gives admin explicit permissions BEFORE Phase D migrates users |
| Impersonation token abuse | Single-use, 10-min expiry, audit log, role restrictions |
| super_admin loses access after route re-gating | Gate::before bypass remains — super_admin passes all `can:` checks |
| Tenant sync accidentally syncs platform staff | Phase E guard + test |
| Refund threshold bypass | Server-side check in controller, not just UI |
