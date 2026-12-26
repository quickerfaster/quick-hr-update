# Sales & Lead Workflow — Platform Admin Guide

> **Audience:** Platform staff (super_admin, platform_admin, sales)
> **Where:** `/system/signup-requests`
> **Last updated:** 2026-12-26

This guide explains how to handle incoming **trial signups** and **demo requests**, and what each button does. If you ever wonder *"why does a demo request show both Convert and an envelope?"* — this is the answer.

---

## 1. The two kinds of leads

| Source | Comes from | What the prospect wants |
|--------|-----------|-------------------------|
| **Trial** (`source=signup`) | `/signup` wizard | A self-service free trial — they chose their own password |
| **Demo** (`source=demo`) | `/demo` form | A guided demo — a contact request, no password |

Both land in the same list: **`/system/signup-requests`**.

---

## 2. The buttons (and when to use them)

| Button | Appears on | What it does |
|--------|-----------|--------------|
| ✅ **Approve** | Trial / manual requests (pending) | Provisions the account → client gets a welcome email ("log in with the password you chose") |
| 🚀 **Convert** | Demo requests (pending) | Turns the demo into a customer account → client gets a **"set your password"** email |
| ✉️ **Send Demo Access** | Demo requests (not yet converted) | Emails the prospect the **shared demo sandbox** login |
| ✕ **Reject** | Any pending request | Declines the lead |

> ### ⚠️ Why a pending demo request shows BOTH "Convert" and "Send Demo Access"
> They are **different stages**, not alternatives:
> - **Send Demo Access** = *pre-sale* — give the prospect the shared sandbox to explore.
> - **Convert** = *post-sale* — create their own account.
>
> A lead usually goes through **both**: send access → run the demo → convert (or reject).
> Once **converted**, the envelope disappears (you can't send the shared login to a customer).

---

## 3. The recommended sequence

### Trial signup
```
/signup submitted
   → [✅ Approve]
   → account provisioned
   → client logs in with the password they chose
```

### Demo request
```
/demo submitted
   → [✉️ Send Demo Access]      prospect receives the shared demo login
   → demo call happens
   → [🚀 Convert]  (they buy)   OR   [✕ Reject]  (they don't)
   → converted client receives a "set your password" email for their OWN account
```

---

## 4. Statuses

| Status | Meaning |
|--------|---------|
| `pending` | New lead, awaiting action |
| `processing` | Being provisioned — a spinner shows and buttons are locked (prevents double-submits) |
| `approved` | Trial account provisioned |
| `converted` | Demo turned into a customer account |
| `rejected` | Declined |

---

## 5. The shared demo environment

- **URL:** `demo.widelyhr.com` (config: `TENANCY_DEMO_SUBDOMAIN` / `TENANCY_APP_DOMAIN`)
- **Login:** `demo@widelyhr.com` / `demo123` (config: `TENANCY_DEMO_ACCESS_EMAIL` / `TENANCY_DEMO_ACCESS_PASSWORD`)
- It's a **shared sandbox** — every prospect sees the same data, so it is reset **weekly** (and on demand via the **Reset Demo Database** button on `/system/database-pool`).
- It's seeded as a **multi-company group** (Demo Company + 2 subsidiaries) so you can demonstrate the company switcher and per-company isolation.

---

## 6. Common questions

**Q: The client got two emails — is that a bug?**
No. "Send Demo Access" (shared sandbox) and "Convert" (their own account) are different emails for different stages. After conversion the envelope disappears, so you can't send the shared login to a customer.

**Q: I clicked Approve on a demo request and it errored.**
Demo requests have no plan — use **Convert**, not Approve. (The system now blocks this with a clear message.)

**Q: The demo data looks messy.**
Reset it: `/system/database-pool` → **Reset Demo Database** (or `php artisan demo:reset --sync`).

**Q: Where do leads go if a prospect submits from a tenant subdomain?**
Always to the **central** database — the lead-capture flow is bound to the central connection, so it doesn't matter which subdomain the form was submitted from.

---

## Related

- Platform staff roles: [`docs/user/platform-staff-roles.md`](../platform-staff-roles.md)
- Developer handoff: [`docs/ai-handoff-session-continuation-v2.md`](../../ai-handoff-session-continuation-v2.md)
