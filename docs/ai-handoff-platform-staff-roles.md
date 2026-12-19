# Platform Staff Roles — Authorization Analysis & Recommendation

> **Status:** ✅ Implemented (Phases A–I complete, all tests passing)
> **Date:** 2026-12-19
> **Context:** Super admin needs to delegate platform activities to employed staff without granting full super_admin. The recommended design was accepted and implemented.

---

## 1. Current Infrastructure (As-Built)

### 1.1 Roles (Spatie/laravel-permission)

| Role | Purpose | Bypass? | /system/* access? |
|------|---------|---------|-------------------|
| `super_admin` | Platform owner | ✅ YES | ✅ YES (RequireSuperAdmin) |
| `admin` | Ambiguous legacy role | ✅ YES | ❌ NO (403 from RequireSuperAdmin) |
| `company_admin` | Client-side admin | ✅ YES | ❌ NO |
| `hr_manager`, `hr_officer`, `payroll_officer`, `accountant`, `manager`, `supervisor`, `recruiter`, `employee`, `finance_manager`, `organization_manager` | Module roles | ❌ No | ❌ No |

### 1.2 The Bypass Mechanism (Core Issue)

[`AuthorizationService::isBypassAllowed()`](../../Libraries/ui-library/src/Services/AccessControl/AuthorizationService.php:66) returns TRUE for:
- `super_admin`, `admin`, `company_admin` (ADMIN_ROLES_ARRAY)
- Any user whose email matches `SUPER_ADMIN_EMAIL` env fallback

The consuming app amplifies this in [`AppServiceProvider::registerAdminGateBypass()`](../app/Providers/AppServiceProvider.php:45):
```php
Gate::before(function ($user, $ability) {
    if (AuthorizationService::isBypassAllowed($user)) {
        return true;  // ALL abilities granted
    }
    return null;
});
```

**Result:** super_admin, admin, and company_admin bypass EVERY permission check in the entire system — data tables, navigation, exports, imports, approvals, workflows, everything.

### 1.3 Context Separation (Library Design)

```
/system/*  → RequireSuperAdmin middleware (super_admin ONLY)
             - signup-requests (approve/reject → ProvisionAccount)
             - plans, subscriptions, invoices, payments, trials, renewals
             - accounts, devices, announcements, settings/*
             - dashboard-* overviews

/admin/*   → web + auth (any authenticated user; EnsureModuleDashboardAccess
             skips checks for super_admin/admin/company_admin)

/hr/*, /payroll/*, /attendance/*, etc. → client modules (tenant subdomains)
```

[`RedirectSuperAdminFromClientRoutes`](../../Libraries/ui-library/src/Core/System/Http/Middleware/RedirectSuperAdminFromClientRoutes.php:21) redirects super_admin away from client routes → `/system/dashboard`. Registered in the library's web group.

### 1.4 Central-Domain Admin Surfaces (all super_admin-only)

| Surface | Route | Sensitive? |
|---------|-------|-----------|
| Signup requests (approve/reject) | `/system/signup-requests` | Medium — triggers ProvisionAccount |
| Plans | `/system/plans` | Medium |
| Subscriptions | `/system/subscriptions` | High — billing data |
| Invoices / Payments | `/system/invoices`, `/system/payments` | High — financial |
| Trials / Renewals | `/system/trials`, `/system/renewals` | Medium |
| Accounts | `/system/accounts` | High — client accounts |
| Devices | `/system/devices` | Medium |
| Settings (branding, email, security, backups, logs) | `/system/settings/*` | Critical — platform config |
| Database pool | (no UI yet — ProvisionAccount internal) | Critical — infrastructure |

---

## 2. Problems Identified

### P1: All-or-Nothing super_admin
To delegate ANY platform activity (e.g., approving signups), staff must be given `super_admin` — which grants:
- ALL permissions (RoleSeeder gives super_admin every permission)
- Bypass of every Gate check (Gate::before)
- Access to /system/settings/* (branding, security, backups, logs)
- Role assignment of ANY role (hierarchy: super_admin → ['*'])
- Access to client data on tenant subdomains (bypass everywhere)

### P2: `admin` Role Ambiguity
`admin` is in the bypass list (ADMIN_ROLES_ARRAY) but CANNOT access /system/* (RequireSuperAdmin 403s it). So `admin` is a "bypass everything except /system" role — a dangerous half-super-admin with no clear purpose.

### P3: `company_admin` Bypass Scope
`company_admin` bypasses all permission checks — correct within their tenant, but the bypass is NOT context-scoped. If a company_admin's session somehow lands on the central domain, they bypass central-domain checks too (though RequireSuperAdmin still blocks /system/*).

### P4: No Granular Platform Permissions
There are no permissions like `manage_signup_requests`, `manage_subscriptions`, `manage_plans`, `manage_database_pool`. The /system/* routes are gated by ROLE (super_admin), not by PERMISSION. This makes delegation impossible without full super_admin.

### P5: Demo Notification Targets All super_admins
[`DemoRequestForm`](../app/Http/Livewire/DemoRequestForm.php:65) notifies `User::role('super_admin')` — with staff roles, this should target the right staff (e.g., sales/support team).

### P6: MT Sync of Platform Staff
[`UserTenantSyncObserver`](../app/Observers/UserTenantSyncObserver.php) syncs users to tenant databases. Platform staff (super_admin + future staff roles) should NOT be synced to tenant DBs — they have no business there. (Currently super_admin has company_id=null so sync is skipped, but new staff roles must also be excluded.)

---

## 3. Recommended Design

### 3.1 New Platform Staff Roles (central-domain only)

| Role | Can Do | Cannot Do |
|------|--------|-----------|
| `platform_admin` | Approve/reject signups, manage plans, subscriptions, invoices, accounts, devices, announcements, view trials/renewals | Role management, platform settings, database pool, client data |
| `billing_admin` | Manage subscriptions, invoices, payments, renewals only | Signups, plans, accounts, settings |
| `support_agent` | View signup requests, demo requests, accounts, subscriptions (read-only) | Approve/reject, edit anything |

### 3.2 Granular Platform Permissions

```
manage_signup_requests    → approve/reject signups, dispatch ProvisionAccount
manage_demo_requests      → view/handle demo requests
manage_plans              → CRUD plans
manage_subscriptions      → CRUD subscriptions
manage_invoices           → CRUD invoices, payments
manage_client_accounts    → view/manage client accounts
manage_devices            → device management
manage_platform_settings  → /system/settings/* (super_admin ONLY)
manage_database_pool      → database pool management (super_admin ONLY)
view_platform_analytics   → dashboard overviews
```

### 3.3 Route Gating Change

Replace role-gate with permission-gate on /system/* routes:

```php
// BEFORE (current)
Route::middleware(['web', 'auth', RequireSuperAdmin::class])->group(...)

// AFTER (recommended)
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/system/signup-requests', ...)
        ->middleware('can:manage_signup_requests');
    Route::get('/system/subscriptions', ...)
        ->middleware('can:manage_subscriptions');
    Route::get('/system/settings', ...)
        ->middleware('can:manage_platform_settings');
});
```

super_admin keeps everything via the existing Gate::before bypass. Staff roles get explicit permissions.

### 3.4 Bypass List Fix

Make the bypass list configurable and context-aware:

```php
// config/ui-library.php
'authorization' => [
    'bypass_roles' => ['super_admin', 'company_admin'],  // remove 'admin'
],
```

- `super_admin` bypasses on central domain
- `company_admin` bypasses on tenant subdomains
- `admin` role: deprecate or remove from bypass (migrate existing admin users to company_admin)

### 3.5 Role Assignment Hierarchy Update

```php
'role_assignment' => [
    'hierarchy' => [
        'super_admin'    => ['*'],
        'platform_admin' => ['support_agent', 'billing_admin', ...client roles],
        'billing_admin'  => ['support_agent'],
        'support_agent'  => [],
        // ... existing client hierarchy unchanged
    ],
],
```

### 3.6 MT Sync Exclusion

`UserTenantSyncObserver` and `SyncUserToTenantDatabase` must skip platform roles (super_admin, platform_admin, billing_admin, support_agent). These users exist ONLY in the main database.

### 3.7 Demo Notification Routing

Notify `platform_admin` + `super_admin` (configurable list) instead of only super_admin.

---

## 4. Implementation Phases (Proposed)

| Phase | Work | Files |
|-------|------|-------|
| A | Add platform permissions + staff roles to seeders | RoleSeeder, AccessControlPermissionSeeder |
| B | Replace RequireSuperAdmin with permission gates on /system/* routes | System Routes/web.php |
| C | Make bypass list configurable; remove `admin` from bypass | AuthorizationService, ui-library.php config |
| D | Update role assignment hierarchy | ui-library.php config |
| E | Exclude platform roles from tenant sync | UserTenantSyncObserver, SyncUserToTenantDatabase |
| F | Update DemoRequestForm notification targets | DemoRequestForm |
| G | Tests for all of the above | tests/Unit/ |

---

## 5. Mermaid — Target Authorization Model

```mermaid
flowchart TD
    subgraph Central[Central Domain - widelyhr.com]
        SA[super_admin - everything]
        PA[platform_admin - signups, plans, subscriptions, accounts]
        BA[billing_admin - subscriptions, invoices only]
        SP[support_agent - read-only views]
    end

    subgraph Tenant[Tenant Subdomain - client1.widelyhr.com]
        CA[company_admin - bypasses within tenant]
        HR[hr_manager]
        PO[payroll_officer]
        EM[employee]
    end

    SA -->|assigns| PA
    SA -->|assigns| BA
    PA -->|assigns| SP
    SA -->|assigns| CA
    CA -->|assigns| HR
    CA -->|assigns| PO
    CA -->|assigns| EM

    PA -.->|can manage_signup_requests| SR[Signup Requests]
    BA -.->|can manage_subscriptions| SU[Subscriptions]
    SP -.->|can view only| SR
    SA -.->|bypass all| SR
    SA -.->|bypass all| SU
```

---

## 6. Open Questions — Recommendations (Best Practice)

### Q1: Should `admin` be deprecated entirely or kept as an alias for `company_admin`?

**Recommendation: Deprecate `admin` entirely — migrate now while user count is tiny.**

Rationale:
- The platform is pre-launch (staging not yet deployed). There are likely fewer than 5 real `admin` users. Migration cost is minimal NOW and grows forever.
- Two roles meaning the same thing (`admin` + `company_admin`) is a permanent source of confusion for admins assigning roles, for support staff, and for future developers.
- Best practice (GitHub, Slack, Stripe): one clear role per concept. "Company Admin" is the unambiguous name for the client-side admin.
- The `admin` role's current state (bypass everything but 403 on /system/*) is a trap — nobody can explain what it's for.

Migration path (2 steps, no user impact):
1. **Step 1 (immediate):** Remove `admin` from the bypass list. Give the `admin` role the same explicit permissions as `company_admin` so existing admin users keep working via explicit permissions (not bypass).
2. **Step 2 (same release):** Seeder reassigns all `admin` users to `company_admin`, then deletes the `admin` role. Update the ~73 config/middleware references in one sweep.

### Q2: Should `support_agent` see client employee data or only account-level data?

**Recommendation: Account-level read-only by default + impersonation for deep dives (see Q4).**

Rationale:
- Employee data includes salaries, bank details, and personal information. Giving support staff browse-all access to this is a privacy and compliance risk (NDPR in Nigeria).
- 80% of support tickets are answerable from account-level data: subscription status, plan limits, device registrations, signup status, error logs, payment history.
- For the 20% that need client data ("my employee can't clock in"), impersonation (Q4) is the correct tool — the support agent sees exactly what the client admin sees, with the client's awareness (banner), and every session is audited.
- This mirrors Stripe/Shopify support models: support staff see account metadata, not customer PII, unless they enter an audited elevated session.

So: `support_agent` gets `view_client_accounts`, `view_signup_requests`, `view_subscriptions` (read-only). No employee-data permissions. Deep dives go through impersonation.

### Q3: Should `billing_admin` handle Paystack webhooks/refunds?

**Recommendation: Webhooks = system-only (no role). Refunds = billing_admin with a threshold guardrail.**

Rationale:
- Paystack webhooks are server-to-server calls handled by `PaymentWebhookController` without auth. They are automated system events — no human role should be involved. Keep this as-is.
- Refunds are a human financial action. `billing_admin` should initiate refunds — that's their job.
- BUT large refunds need dual control (standard financial practice): refunds above a threshold (e.g., ₦100,000) require `super_admin` approval. This prevents a single compromised billing account from draining revenue.
- `billing_admin` should NOT change plan pricing — that's `platform_admin`/`super_admin` territory (pricing changes affect all clients).

### Q4: Should platform staff impersonate client admins (login-as)?

**Recommendation: YES — implement login-as with full audit trail. This is the single most valuable support feature.**

Rationale:
- Every serious SaaS has it (Stripe, Shopify, Intercom, Zendesk). Users EXPECT support to "see what I see" without sharing passwords.
- It solves Q2 elegantly: no need to grant employee-data permissions to support staff; they impersonate the client admin and see exactly what the client sees.
- It reduces support friction dramatically: no back-and-forth screenshots, no "what do you see on your screen" questions.

Required controls (non-negotiable):
1. Only `support_agent`, `platform_admin`, and `super_admin` can impersonate.
2. Can ONLY impersonate client roles (`company_admin`, `hr_manager`, etc.) — never `super_admin` or other platform staff.
3. Every session is logged in the main DB: who impersonated, whom, when, duration, and pages visited.
4. The impersonated user sees a persistent banner: "WidelyHR support is assisting you in this session."
5. Impersonation only works on tenant subdomains (never the central domain).
6. Session ends on logout; support agent returns to their own account.
7. MT note: the impersonation token carries the target user ID; `ResolveTenant` switches to the tenant DB; auth retrieves the target user from the tenant DB. The audit log writes to the main DB.

---

## 7. Final Decisions (Locked)

| # | Decision | Verdict |
|---|----------|---------|
| Q1 | Deprecate `admin` entirely | ✅ Migrate users → `company_admin`, delete role, remove from bypass |
| Q2 | support_agent data access | ✅ Account-level read-only + impersonation for deep dives |
| Q3 | Paystack webhooks | ✅ System-only (unchanged). Refunds: billing_admin + ₦100K threshold approval |
| Q4 | Login-as impersonation | ✅ Yes, with audit trail, banner, role restrictions, tenant-only |

### Revised Implementation Phases

| Phase | Work | Notes |
|-------|------|-------|
| A | Platform permissions + staff roles in seeders | Includes `initiate_refunds`, `approve_refunds` |
| B | Permission-gates on /system/* routes | Replaces RequireSuperAdmin role-gate |
| C | Bypass list configurable; remove `admin` | Step 1 of Q1 |
| D | Role hierarchy update + admin→company_admin migration | Step 2 of Q1 |
| E | Exclude platform roles from tenant sync | UserTenantSyncObserver |
| F | Demo notification targets platform_admin + super_admin | Configurable list |
| G | Login-as impersonation (audit log, banner, token) | New module — largest phase |
| H | Refund workflow with threshold approval | billing_admin + super_admin approval |
| I | Tests for all phases | Unit + feature |
