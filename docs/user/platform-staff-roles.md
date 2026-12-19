# Platform Staff Roles — Operations Guide

> **For:** Platform owner (super_admin)
> **Date:** 2026-12-19
> **Status:** Implemented (all 9 phases)

---

## 1. Overview

You are the platform owner (`super_admin`). You employ staff who need to help run the platform — handling signup approvals, managing subscriptions, processing refunds, and supporting clients. Previously, the only option was to give staff `super_admin`, which granted EVERYTHING (client data, role management, platform settings, database pool).

Now you have three **platform staff roles** with precisely scoped permissions:

| Role | What They Can Do | What They CANNOT Do |
|------|-----------------|---------------------|
| **platform_admin** | Approve/reject signups, manage plans, subscriptions, invoices, client accounts, devices, initiate refunds | Role management, platform settings (branding/security/backups/logs), database pool, client data |
| **billing_admin** | Manage subscriptions, invoices, initiate refunds | Signups, plans, accounts, settings, client data |
| **support_agent** | View signup requests, demo requests, subscriptions, client accounts (read-only), impersonate client admins | Approve/reject, edit anything, settings |

---

## 2. How Platform Roles Work

### 2.1 Central vs Tenant Context

```
┌─────────────────────────────────────────────────────┐
│ CENTRAL DOMAIN (widelyhr.com)                       │
│                                                     │
│ super_admin, platform_admin, billing_admin,         │
│ support_agent                                        │
│                                                     │
│ Access: /system/* routes (signup requests, plans,   │
│ subscriptions, invoices, accounts, devices,         │
│ announcements, settings)                            │
└─────────────────────────────────────────────────────┘
                         │
                         │ Impersonation only
                         ▼
┌─────────────────────────────────────────────────────┐
│ TENANT SUBDOMAIN (acme.widelyhr.com)                │
│                                                     │
│ company_admin, hr_manager, employee, etc.            │
│                                                     │
│ Platform staff are NEVER synced to tenant DBs.      │
│ They CANNOT browse client data directly.            │
│ They CAN impersonate client admins for support.     │
└─────────────────────────────────────────────────────┘
```

### 2.2 Permission Model

Platform staff roles use **explicit permissions**, not bypass. This means:

- `platform_admin` has `manage_signup_requests` → can approve/reject signups
- `billing_admin` has `manage_subscriptions` → can manage subscriptions
- `support_agent` has `view_signup_requests` → can only view (read-only)

**super_admin** keeps the existing bypass (`Gate::before` grants everything). No change for you.

---

## 3. Assigning Roles to Staff

### 3.1 Via Admin UI (Recommended)

1. Log in as super_admin on the central domain (`widelyhr.com`)
2. Navigate to `/admin/access-control-management`
3. Select the staff user
4. Click "Assign Role"
5. Choose: `platform_admin`, `billing_admin`, or `support_agent`
6. Save

### 3.2 Via Database (if needed)

If you have database access:
```sql
-- Find the user
SELECT id, name, email FROM users WHERE email = 'staff@example.com';

-- Assign a role (using the user ID from above)
INSERT INTO model_has_roles (role_id, model_type, model_id)
SELECT r.id, 'App\Models\User', 123
FROM roles r WHERE r.name = 'platform_admin';
```

### 3.3 First-Time Setup (Already Handled)

The migration `seed_platform_staff_roles` runs automatically on deploy. It:
- Creates all 16 platform permissions
- Creates the 3 staff roles with their permissions
- Migrates any existing `admin` users to `company_admin`
- Deletes the deprecated `admin` role

No manual intervention needed.

---

## 4. Using Login-as Impersonation (Support)

### 4.1 When to Use

A client reports: "My employee can't clock in" or "My payroll didn't run." The support agent needs to see what the client sees.

### 4.2 How It Works

```
1. Support agent clicks "Login as" on /system/accounts
   → Selects the client admin they want to help

2. System creates an audit record in the main DB
   → Generates a single-use token (expires in 10 minutes)

3. Support agent is redirected to the client's subdomain
   → https://acme.widelyhr.com/impersonation/{token}

4. ResolveTenant switches to the client's database
   → Support agent is logged in as the client admin

5. An orange banner appears: "WidelyHR support is assisting you"
   → Every page visited is logged in the audit trail

6. Support agent clicks "End Session" or logs out
   → Session ends, audit record completed
```

### 4.3 Security Controls (Automatic)

- Only `support_agent`, `platform_admin`, and `super_admin` can impersonate
- Can NEVER impersonate platform staff (super_admin, platform_admin, etc.)
- Tokens expire after 10 minutes if unused
- Every page visit is logged (last 50 URLs)
- Persistent orange banner cannot be dismissed
- Only works on tenant subdomains (never central domain)

---

## 5. Refund Workflow

### 5.1 Normal Refund (≤ ₦100,000)

1. `billing_admin` initiates refund with amount and reason
2. Amount is ≤ ₦100,000 → auto-approved
3. Refund processed via Paystack API

### 5.2 Large Refund (> ₦100,000)

1. `billing_admin` initiates refund with amount and reason
2. Amount exceeds threshold → status: `pending_approval`
3. `super_admin` receives email + in-app notification
4. `super_admin` approves or rejects
5. On approval → processed via Paystack API

### 5.3 Threshold Configuration

In `config/tenancy.php` (or `.env`):
```php
'refund_approval_threshold' => env('REFUND_APPROVAL_THRESHOLD', 100000),
```

Set to `0` to require approval for ALL refunds. Set to a very high number to never require approval.

---

## 6. Common Operations

### 6.1 Approving a New Signup

1. Log in as `platform_admin` (or `super_admin`)
2. Go to `/system/signup-requests`
3. Click the green checkmark on a pending request
4. `ProvisionAccount` job fires → database assigned → migrations run → company created → welcome email sent

### 6.2 Viewing Demo Requests

1. Log in as `platform_admin` (or `support_agent`)
2. Go to `/system/signup-requests?source=demo`
3. Contact the prospect to schedule a walkthrough

### 6.3 Managing a Client Subscription

1. Log in as `platform_admin` or `billing_admin`
2. Go to `/system/subscriptions`
3. View/update subscription status, plan, billing cycle

---

## 7. Troubleshooting

### "I can't see /system/* pages"

**Check:** Does your role have the right permission?
- `platform_admin` → `manage_signup_requests`, etc.
- `billing_admin` → `manage_subscriptions`, etc.
- `support_agent` → `view_signup_requests`, etc.

**Fix:** Run the seed migration or visit `/system/seed-platform-roles` (POST).

### "My staff can't access anything"

**Check:** Have they been assigned a platform role?

**Fix:** Go to `/admin/access-control-management`, find the user, assign a role.

### "Impersonation isn't working"

**Check:** Is the staff member a `support_agent`, `platform_admin`, or `super_admin`?

**Fix:** Assign the appropriate role.

### "The admin role is gone"

This is intentional. `admin` was deprecated and migrated to `company_admin`. If you had admin users, they were automatically migrated during deployment.

---

## 8. Role Cheat Sheet

| Action | super_admin | platform_admin | billing_admin | support_agent |
|--------|:-----------:|:--------------:|:-------------:|:-------------:|
| Approve signups | ✅ | ✅ | ❌ | ❌ |
| View signups | ✅ | ✅ | ❌ | ✅ |
| Manage plans | ✅ | ✅ | ❌ | ❌ |
| Manage subscriptions | ✅ | ✅ | ✅ | ❌ |
| View subscriptions | ✅ | ✅ | ✅ | ✅ |
| Manage invoices | ✅ | ✅ | ✅ | ❌ |
| Process refunds | ✅ | ✅ (≤ ₦100K) | ✅ (≤ ₦100K) | ❌ |
| Approve large refunds | ✅ | ❌ | ❌ | ❌ |
| Manage accounts | ✅ | ✅ | ❌ | ❌ |
| View accounts | ✅ | ✅ | ❌ | ✅ |
| Manage devices | ✅ | ✅ | ❌ | ❌ |
| Platform settings | ✅ | ❌ | ❌ | ❌ |
| Role assignment | ✅ | ❌ | ❌ | ❌ |
| Database pool | ✅ | ❌ | ❌ | ❌ |
| Impersonate clients | ✅ | ✅ | ❌ | ✅ |
| View analytics | ✅ | ✅ | ✅ | ✅ |
