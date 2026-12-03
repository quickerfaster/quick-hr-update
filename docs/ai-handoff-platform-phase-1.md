# AI Handoff: Platform Layer — Phase 1 Complete, Next Steps

> **Date**: 2026-12-03
> **Session**: Multi-session — Announcement System Tiers 2 & 3 + Platform Layer Phase 1
> **Status**: Phase 1 complete. Ready for Phase 2 or polishing.

---

## What Was Built This Session

### Announcement System (Tiers 2 & 3)

| Component | Files | Status |
|-----------|-------|:---:|
| Dashboard Announcement Widget | `src/Widgets/AnnouncementsWidgetProcessor.php`, `src/Resources/views/widgets/announcements.blade.php` | ✅ |
| What's New Modal | `src/Resources/views/components/whats-new-modal.blade.php`, `src/Models/WhatsNewItem.php`, migration `2026_11_29_000004` | ✅ |
| Link URL support | Added `link_url` to `announcements` and `whats_new_items` tables. Banner shows `→`, widget makes title clickable, modal shows "Try it →" | ✅ |
| Multi-company fixes | `company_id` on `whats_new_items`, `target_companies` JSON→integer | ✅ |
| Unit tests | `AnnouncementConfigTest` (15), `GlobalAnnouncementConfigTest` (10), `AnnouncementModelTest` (17) — 42 tests | ✅ |

### Phase 1 — Platform Layer (System Module)

| Feature | Key Files | Status |
|---------|-----------|:---:|
| Route protection | `src/Core/System/Http/Middleware/RequireSuperAdmin.php` — gates `/system/*` | ✅ |
| Role-based redirect | `src/Routes/web.php` — `super_admin` → `/system/dashboard` | ✅ |
| Global announcements | `src/Models/GlobalAnnouncement.php`, migration `2026_12_01_000001`, CRUD at `/system/announcements` | ✅ |
| Sync job | `src/Jobs/SyncGlobalAnnouncement.php` — writes platform announcements to client DB | ✅ |
| Observer | `src/Observers/GlobalAnnouncementObserver.php` — dispatches sync on create/update | ✅ |
| Client-side columns | `source`, `platform_announcement_id`, `is_mandatory` on `announcements` table | ✅ |
| UI badges | Banner/widget show "From QuickHR" / "QuickHR" for platform announcements | ✅ |
| Mandatory flag | `is_mandatory` hides ✕ dismiss button | ✅ |
| Direct URL block | `src/Core/System/Http/Middleware/RedirectSuperAdminFromClientRoutes.php` | ✅ |

### TopNav Cleanup for super_admin

| Element | Status |
|---------|:---:|
| Module Switcher | 🔴 Hidden |
| Company Switcher (topNav) | 🔴 Hidden |
| Company Switcher (sidebar) | 🔴 Hidden |
| Quick Actions (Cmd+K + ⚡) | 🔴 Hidden |
| Background Jobs | 🔴 Hidden |
| Notifications Bell | 🔴 Hidden |
| My Portal (user menu) | 🔴 Hidden |
| Take the Tour (user menu) | 🔴 Hidden |

### Navigation

- Admin context group: "Feedback" → "Communication" (icon: `fa-bullhorn`)

---

## Config Required in Consuming App

### `.env`
```
WHATS_NEW_VERSION=1
```

### `config/app.php`
```php
'whats_new_version' => env('WHATS_NEW_VERSION', null),
```

### `config/ui-library.php` (consuming app override)
The `user_menu.links` should include "My Portal" only for client users. Currently hidden in blade for `super_admin` via role check.

---

## Database State

### New Tables
| Table | Purpose |
|-------|---------|
| `announcements` | Client-side announcements (Tier 1) |
| `announcement_dismissals` | Per-user dismissal tracking |
| `whats_new_items` | Versioned feature highlights |
| `whats_new_user_seen` | Per-user seen tracking |
| `global_announcements` | Platform-level announcements (Phase 1) |

### New Columns on `announcements`
| Column | Type | Purpose |
|--------|------|---------|
| `link_url` | `string(2048) nullable` | Clickable link |
| `source` | `string(20) default 'local'` | `'platform'` or `'local'` |
| `platform_announcement_id` | `unsignedBigInteger nullable` | FK to global_announcements |
| `is_mandatory` | `boolean default false` | Cannot dismiss |
| `target_companies` | `unsignedBigInteger nullable` | Changed from JSON |

### New Columns on `whats_new_items`
| Column | Type | Purpose |
|--------|------|---------|
| `link_url` | `string(2048) nullable` | Clickable link |
| `company_id` | `unsignedBigInteger nullable` | Company scope |

---

## URLs for UI Testing

| URL | Purpose | Auth |
|-----|---------|:---:|
| `https://hr-consuming-app.test/login` | Login | Any |
| `https://hr-consuming-app.test/home` | See banner | Any |
| `https://hr-consuming-app.test/admin/announcements` | Client-side announcements CRUD | Client admin |
| `https://hr-consuming-app.test/admin/whats-new` | What's New CRUD | Client admin |
| `https://hr-consuming-app.test/system/dashboard` | Platform dashboard | super_admin |
| `https://hr-consuming-app.test/system/announcements` | Global announcements CRUD | super_admin |

---

## What to Do Next

### Priority 1: Polish Phase 1 (Medium Effort)

| # | Task | Why |
|---|------|-----|
| 1.1 | Create `AnnouncementService` with `getActiveForUser()` | Eliminates duplicated filtering in banner + widget (22 identical lines) |
| 1.2 | Migrate banner + widget to use service | Pure refactor, zero behavioral change |
| 1.3 | Create `WhatsNewService` with `getUnseenItems()` | Same pattern for what's-new modal |
| 1.4 | Dispatch `AnnouncementCreated` / `AnnouncementDismissed` events | Enables audit logging, analytics |
| 1.5 | Add `AnnouncementProvider` / `WhatsNewProvider` contracts | Consuming app modules can type-hint against contracts |

### Priority 2: Test Remaining Features (Small Effort)

| # | Test | URL |
|---|------|-----|
| 2.1 | What's New modal — create item, refresh page | Any page |
| 2.2 | Mandatory flag — create global announcement with `is_mandatory=true`, verify ✕ hidden | `/home` |
| 2.3 | Link URL — add link_url, verify clickable | `/home` banner |
| 2.4 | Widget — check My Portal dashboard for announcements widget | HR module dashboard |
| 2.5 | Dismiss — click ✕ on non-mandatory banner, verify fade-out | `/home` |

### Priority 3: Phase 2 — Client Lifecycle (Large Effort)

| # | Task | Dependencies |
|---|------|-------------|
| 3.1 | `clients` table + `Client` model in platform DB | None |
| 3.2 | Client listing page (replace placeholder at `/system/accounts`) | 3.1 |
| 3.3 | Client onboarding wizard (the setup wizard at `/system/setup/wizard`) | 3.1 |
| 3.4 | `subscriptions` table + model | 3.1 |
| 3.5 | `plans` table + model | None |

### Priority 4: Docs & Handoff (Small Effort)

| # | Task |
|---|------|
| 4.1 | Update `docs/CHANGELOG.md` in consuming app |
| 4.2 | Update `docs/library/07-component-catalog.md` if not already done |
| 4.3 | Create user guide for announcement system |

---

## Git Branches

```
Library:     main (https://github.com/quickerfaster/ui-library.git)
Consuming:   main (https://github.com/quickerfaster/quick-hr-update.git)
```

Latest library commits:
- `2f1fb1b` — feat: redirect super_admin away from client routes
- `96dfe51` — fix: hide sidebar company switcher for super_admin
- `f8d57d8` — fix: hide notifications, background jobs, and � dropdown for super_admin
- `64912a7` — fix: hide My Portal and Take the Tour from super_admin user menu
- `c322456` — fix: hide company switcher and quick actions for super_admin
- `a841af1` — fix: hide module switcher for super_admin users
- `64d638b` — refactor: rename 'Feedback' context group to 'Communication'
- `761a6e2` — fix: copy full default connection config for client_sync
- `7949e05` — fix: use dispatchSync for Phase 1
- `945f20f` — fix: add GlobalAnnouncement observer + sync job
- `7b78dc7` — fix: create RequireSuperAdmin middleware
- `ef392d7` — feat: Phase 1 platform auth + global announcements

Latest consuming commits:
- `9c2cd2b` — test: add unit tests for announcement system
- `fe908bd` — feat: add announcements widget + configure whats_new_version

---

## Key Reference Docs

- Library widget system: `docs/library/07-component-catalog.md`
- Library engines: `docs/library/09-engines-and-services.md`
- Library directory map: `docs/library/02-directory-map.md`
- HR user guide: `docs/user/hr/README.md`
- This handoff: `docs/ai-handoff-platform-phase-1.md`
