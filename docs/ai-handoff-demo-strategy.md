# Demo Strategy & Database Pool UI — Recommendations

> **Status:** Analysis complete — NO code changes yet
> **Date:** 2026-12-20
> **Context:** Signup provisioning pipeline is working. Now designing the demo flow and pool management.

---

## 1. Demo Subdomain Strategy

### Question
Should we have a constant `demo.widelyhr.com` shared by all prospects, or a separate subdomain per demo client?

### Recommendation: **Shared `demo.widelyhr.com` with a pre-seeded database**

**Rationale:**

| Factor | Shared demo.widelyhr.com | Per-client subdomain |
|--------|--------------------------|---------------------|
| Infrastructure cost | 1 database, 1 subdomain, 1 DNS record | N databases, N subdomains, N DNS records |
| Provisioning time | Instant (pre-seeded) | 23 seconds per demo |
| Pool consumption | Zero | Consumes pool slots |
| Data isolation | None (all demos see same data) | Full isolation |
| Professional feel | Standard (HubSpot, Salesforce, Stripe all use shared demos) | More personalized |
| Transition to paid | Prospect signs up → new isolated DB | Demo DB becomes their production DB |
| Cleanup | Reset demo DB periodically | Delete per-client DBs |

**Industry standard is the shared demo.** The purpose of a demo is to SHOW the product, not to give each prospect a private instance. HubSpot, Salesforce, Stripe, and Intercom all use a single demo environment.

### Implementation Sketch (for later)

```
demo.widelyhr.com → client_demo database (pre-seeded, NOT in database_pool)
  ├─ Company: "Demo Company" (subdomain=demo)
  ├─ Pre-seeded employees, attendance, leave, payroll data
  ├─ Demo admin user: demo@widelyhr.com / demo123
  └─ Reset job: truncate + re-seed nightly (or weekly)

ResolveTenant: demo.widelyhr.com → client_demo (hardcoded or config)
```

**Key detail:** The `client_demo` database must NOT be in the `database_pool` table — it's a permanent fixture, not a pool resource.

---

## 2. Demo-to-Signup Conversion

### Question
When a demo is completed, can we automate provisioning similar to signup?

### Recommendation: **YES — "Convert to Account" button on the demo request**

**Flow:**

```
1. Prospect submits demo request (source=demo) → signup_requests row
2. Sales team conducts demo on demo.widelyhr.com
3. Prospect says "yes, let's sign up"
4. Platform admin clicks "Convert to Account" on the demo request
5. System:
   a. Creates a NEW signup_request with source=signup
      - Pre-fills: company_name, admin_name, admin_email from demo request
      - Subdomain: auto-generated from company name (or admin enters)
      - Plan: admin selects (defaults to Professional)
      - admin_password: auto-generated, sent via email
   b. Dispatches ProvisionAccount (same pipeline as signup approval)
   c. Marks the demo request as converted (new status: 'converted')
   d. Sends welcome email with credentials
6. Prospect gets their own isolated subdomain + database
```

**Why not reuse the demo request directly?**
- Demo requests lack: subdomain, plan_id, admin_password
- Keeping them separate preserves the audit trail (demo → converted → signup)
- The signup pipeline is already tested and working — reuse it

**Data migration from demo DB?**
- NO — the demo DB is shared and contains fake data. The prospect starts fresh.
- This is standard practice. The demo shows the product; the real account starts clean.

### Implementation Sketch (for later)

```php
// New route: POST /system/signup-requests/{id}/convert
// New status: 'converted' on signup_requests
// New method on SignupRequest: convertToSignup(array $overrides)
//   - Creates new SignupRequest with source=signup
//   - Copies company_name, admin_name, admin_email, company_email, company_phone
//   - Generates random password
//   - Dispatches ProvisionAccount
//   - Marks original as converted
```

---

## 3. Database Pool UI

### Question
UI for checking available database pool + refresh button to create additional empty databases?

### Recommendation: **YES — `/system/database-pool` page with stats + "Add Databases" button**

**Page contents:**

```
┌─────────────────────────────────────────────────┐
│ Database Pool                                    │
│                                                  │
│ Total: 10   Available: 7   Assigned: 3           │
│                                                  │
│ ⚠️ Low pool warning when available < 5           │
│                                                  │
│ [Add 5 Databases] [Add 10 Databases]             │
│                                                  │
│ ┌─────────────────────────────────────────────┐ │
│ │ Database    │ Status     │ Company   │ Date  │ │
│ │ client_001  │ assigned   │ Acme Ltd  │ Dec 19│ │
│ │ client_002  │ available  │ —         │ —     │ │
│ │ client_003  │ available  │ —         │ —     │ │
│ └─────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────┘
```

**"Add Databases" button behavior:**

1. Admin clicks "Add 5 Databases"
2. System:
   a. Finds the next available names (client_011, client_012, ...)
   b. Creates the physical MySQL databases: `CREATE DATABASE client_011; ...`
   c. Inserts rows into `database_pool` with status=available
3. Success message: "5 databases added to pool"

**Permission:** `manage_database_pool` (super_admin only — infrastructure-level)

**Important caveat:** On cPanel hosting, creating databases via PHP requires the MySQL user to have CREATE DATABASE privilege. If the cPanel MySQL user lacks this privilege, the button will fail. Fallback: the button generates the SQL for the admin to run in phpMyAdmin.

### Implementation Sketch (for later)

```php
// New route: GET /system/database-pool (view)
// New route: POST /system/database-pool/add (creates N databases)
// Permission: can:manage_database_pool (super_admin only)
// New method on DatabasePool: addDatabases(int $count)
//   - Determines next names from existing max
//   - DB::statement("CREATE DATABASE {$name}")
//   - Inserts pool rows
// New view: resources/views/admin/database-pool.blade.php
```

---

## 4. Summary of Recommendations

| # | Question | Recommendation |
|---|----------|----------------|
| 1 | Demo subdomain | **Shared `demo.widelyhr.com`** with pre-seeded `client_demo` DB (not in pool) |
| 2 | Demo→signup conversion | **"Convert to Account" button** — creates signup_request, dispatches ProvisionAccount, marks demo as converted |
| 3 | Database pool UI | **`/system/database-pool` page** — stats, table, "Add N Databases" button (super_admin only) |

### Proposed Implementation Order

| Phase | Work | Priority |
|-------|------|----------|
| D1 | Database pool UI (stats + add button) | 🔴 High — operational need |
| D2 | Demo→signup conversion button | 🟠 Medium — sales workflow |
| D3 | Shared demo.widelyhr.com + pre-seeded DB | 🟡 Low — can use existing demo flow until then |

### Open Questions for the User

1. Should the demo database be reset nightly (fresh data every day) or weekly?
2. Should the "Convert to Account" flow let the admin choose the plan, or default to Professional?
3. On cPanel, does your MySQL user have CREATE DATABASE privilege? (Determines if the "Add Databases" button can create DBs directly or must generate SQL for phpMyAdmin.)
