# WidelyHR — Post-Phase 1 Roadmap

> **Date**: 2026-12-03
> **Status**: Phase 1 complete. Brand rename + next phases planned.

---

## Step 1: Rename QuickHR → WidelyHR

| # | Task | Location |
|---|------|----------|
| 1.1 | Update `.env`: `APP_NAME=WidelyHR` | Consuming app `.env` |
| 1.2 | Update `config/app.php`: `'name' => env('APP_NAME', 'WidelyHR')` | Consuming app |
| 1.3 | Rename GitHub repos: `quickerfaster/ui-library`, `quickerfaster/quick-hr-update` → `quickerfaster/widelyhr-library`, `quickerfaster/widelyhr-app` | GitHub |
| 1.4 | Update `composer.json`: package name `quicker-faster/widelyhr-library` | Library |
| 1.5 | Update consuming app `composer.json`: require `quicker-faster/widelyhr-library` | Consuming app |
| 1.6 | Update Android app: `applicationId`, strings.xml | Android |
| 1.7 | Search-and-replace "QuickHR" in docs, blade views, tests | Both repos |
| 1.8 | Git remotes: `git remote set-url origin` | Both repos |
| 1.9 | Update PSR-4 namespace if needed (optional — `QuickerFaster` prefix can stay) | Library |

---

## Step 2: Polish Phase 1 — AnnouncementService

| # | Task | Files |
|---|------|-------|
| 2.1 | Create `src/Services/Announcements/AnnouncementService.php` | New — centralize filtering logic |
| 2.2 | Migrate `announcement-banner.blade.php` to use service | Remove 22 lines of inline PHP |
| 2.3 | Migrate `AnnouncementsWidgetProcessor.php` to use service | Remove duplicate filtering |
| 2.4 | Create `src/Services/WhatsNew/WhatsNewService.php` | New |
| 2.5 | Migrate `whats-new-modal.blade.php` to use service | Remove inline PHP |
| 2.6 | Dispatch `AnnouncementCreated` / `AnnouncementDismissed` events | New events |
| 2.7 | Add `AnnouncementProvider` contract | New contract |

---

## Step 3: Phase 2 — Client Lifecycle (Platform Layer)

| # | Task | Dependencies |
|---|------|-------------|
| 3.1 | `clients` table + `Client` model in Platform DB | None |
| 3.2 | Client listing page (replace `/system/accounts` placeholder) | 3.1 |
| 3.3 | Client onboarding wizard (replace `/system/setup/wizard` placeholder) | 3.1 |
| 3.4 | `subscriptions` table + `Subscription` model | 3.1 |
| 3.5 | `plans` table + `Plan` model | None |
| 3.6 | Update `SyncGlobalAnnouncement` to target specific client DBs | 3.1 |
| 3.7 | `platform_users` seeder (your employees) | None |

---

## Step 4: Android Kiosk App — Rebuild

| # | Task | Tech |
|---|------|------|
| 4.1 | Scaffold new Kotlin project (minSdk 26) | Android Studio + AI agent |
| 4.2 | Room entities: `Employee`, `ClockEvent` (lean, ~15 fields each) | Room |
| 4.3 | Retrofit API: `POST /api/clock-events`, `POST /api/clock-events/batch` | Retrofit |
| 4.4 | Face detection + embedding (CameraX + quantized TFLite) | CameraX, TFLite |
| 4.5 | Offline queue + WorkManager sync | WorkManager |
| 4.6 | Enrollment flow (admin downloads employees, captures faces) | Compose UI |
| 4.7 | Clock-in flow (walk up → face scan → clocked) | Compose UI |
| 4.8 | Kiosk mode (screen pinning) | `startLockTask()` |

---

## Step 5: ZKTeco Integration (Backend)

| # | Task |
|---|------|
| 5.1 | Research ZKTeco TCP/IP push protocol |
| 5.2 | Create `POST /api/device/zkteco/push` endpoint |
| 5.3 | Create CSV import page for USB export files |
| 5.4 | Map ZKTeco event types → `clock_events.event_type` |

---

## Step 6: Android Personal Phone App

| # | Task |
|---|------|
| 6.1 | Scaffold Kotlin + Compose project |
| 6.2 | Biometric/PIN login |
| 6.3 | One-tap clock in/out + GPS |
| 6.4 | Today's timeline |
| 6.5 | Online-first (no offline queue needed) |

---

## Step 7: What's New Modal — Testing

| # | Test |
|---|------|
| 7.1 | Create What's New item with matching version |
| 7.2 | Verify modal appears on page load |
| 7.3 | Verify "Got it!" dismiss persists |
| 7.4 | Test with `company_id` scoping |

---

## Immediate Next Actions (This Week)

1. ✅ Rename QuickHR → WidelyHR (Step 1, ~30 min)
2. Start Step 2.1 (AnnouncementService, ~1-2 hours)
3. Test What's New modal (Step 7, ~15 min)
