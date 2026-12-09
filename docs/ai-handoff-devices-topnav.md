# AI Handoff — Move Device Links to "Devices" TopNav Group

> Paste this entire document into a new AI session to continue development.

---

## Task

Move the three device-related sidebar links out of the **Time** context group into a new **Devices** topNav context group:

| Current Location | Link | Route |
|-----------------|------|-------|
| Time sidebar (order 6) | Device Registrations | `/attendance/device-registrations` |
| Time sidebar (order 7) | Kiosk Devices | `/attendance/kiosk-devices` |
| Time sidebar (order 2) | Kiosk Reports | `/attendance/dashboard-kiosk-reports` |

**Goal:** Create a new `devices` context_group that appears as a topNav tab, with these three links as its sidebar items.

---

## Project Overview

**WidelyHR** — HR management system with:
- **Laravel 11** backend with `QuickerFaster/UILibrary` package
- **Android Kiosk App** — face recognition clock-in/out
- **Android Clock App** — personal phone clock-in/out

### Locations
| Component | Path |
|-----------|------|
| Laravel backend | `/Users/mac/Projects/LaravelProjects/hr-consuming-app` |
| Android Kiosk | `/Users/mac/Projects/LaravelProjects/hr-consuming-app/android-kiosk` |
| Android Clock App | `/Users/mac/Projects/LaravelProjects/hr-consuming-app/android-clock-app` |
| UI Library (package) | `/Users/mac/Projects/Libraries/ui-library` |

### Staging Server
- **URL:** `https://agriwatts-demo.quickerfaster.com`
- **Deploy:** cPanel Git Version Control → Pull/Deploy
- **PHP:** `ea-php84`

---

## Current Navigation Structure

### File: `app/Modules/Attendance/Config/navigation.php`

```php
'context_groups' => [
    'dashboard' => [...],
    'time' => [
        'label' => 'Time',
        'icon' => 'fas fa-user-clock',
        'order' => 999,
        'roles' => ['*'],
        'route' => NULL,
        'url' => 'attendance/dashboard-time-overview',
    ],
    'scheduling' => [...],
    'policies' => [...],
],
'contexts' => [
    'time' => [
        // order 1: Overview
        // order 2: Kiosk Reports     ← MOVE to devices
        // order 2: Attendance
        // order 3: Clock Events
        // order 4: Attendance Sessions
        // order 5: Attendance Adjustments
        // order 6: Device Registrations ← MOVE to devices
        // order 7: Kiosk Devices        ← MOVE to devices
    ],
    'scheduling' => [...],
    'policies' => [...],
],
```

### Current TopNav Tabs
Dashboard | **Time** | Scheduling | Policies

---

## UILibrary Navigation Philosophy

### Context Groups (TopNav Tabs)
Defined in `context_groups` array. Each group:
- `label` — display name on the topNav tab
- `icon` — Font Awesome icon class
- `order` — sort order (lower = first)
- `roles` — `['*']` for all, or specific role names
- `route` — usually `NULL` (first child's route is used)
- `url` — fallback URL

### Contexts (Sidebar Items)
Defined in `contexts` array, keyed by context_group key. Each item:
- `key` — unique identifier
- `label` — display name
- `icon` — Font Awesome icon class
- `route` — Laravel route path
- `permission` — required permission (uses Spatie)
- `order` — sort order within the group

### How It Works
1. `NavigationManager` reads `config('ui-library.navigation.sidebar')` first
2. If no published sidebar config, falls back to per-module `Config/navigation.php` files
3. Context groups become topNav tabs
4. Context items become sidebar links under the active tab
5. The first context_group with `route => NULL` that has items matching the current URL is highlighted

### Key Rule
The `order` values within a context_group should be unique. Currently Kiosk Reports and Attendance both have `order => 2` — this should be fixed.

---

## What Needs to Change

### 1. Add new `devices` context_group
```php
'devices' => [
    'label' => 'Devices',
    'icon' => 'fas fa-tablet-alt',
    'order' => 500,  // between dashboard (0) and time (999)
    'roles' => ['*'],
    'route' => NULL,
    'url' => 'attendance/kiosk-devices',
],
```

### 2. Create new `devices` context with the three links
Move from `contexts['time']` to `contexts['devices']`:
- `kiosk_device` (Kiosk Devices) — order 1
- `device_registration` (Device Registrations) — order 2
- `kiosk_reports` (Kiosk Reports) — order 3

### 3. Fix order conflicts in `time` context
After removing the three items, renumber remaining items:
- Overview: order 1
- Attendance: order 2
- Clock Events: order 3
- Attendance Sessions: order 4
- Attendance Adjustments: order 5

### 4. Permissions
The device links currently use `'permission' => 'view_clock_event'`. The `hr_manager` and `hr_officer` roles already have these permissions from `HrRoleSeeder`:
- `view_kiosk_device`, `create_kiosk_device`, `edit_kiosk_device`, `delete_kiosk_device`
- `view_device_registration`, `create_device_registration`, `edit_device_registration`, `delete_device_registration`
- `view_dashboard_kiosk_reports`

Consider updating the permissions to use the more specific kiosk permissions instead of the generic `view_clock_event`.

---

## Files to Modify

| File | Change |
|------|--------|
| `app/Modules/Attendance/Config/navigation.php` | Add `devices` context_group, move 3 items to new `devices` context, fix order numbers |

---

## Pre-Code Checklist
- [ ] Read `app/Modules/Attendance/Config/navigation.php` fully
- [ ] Understand UILibrary's `NavigationManager.php` context_group/context system
- [ ] Check `HrRoleSeeder.php` for kiosk/device permissions already assigned

## Post-Code Checklist
- [ ] Commit and push: `git add -A && git commit -m "feat: move device links to Devices topNav group" && git push`
- [ ] Trigger cPanel deploy for `agriwatts-demo`
- [ ] Clear model config cache if needed
- [ ] Verify topNav shows: Dashboard | **Devices** | Time | Scheduling | Policies
- [ ] Verify Devices sidebar shows: Kiosk Devices, Device Registrations, Kiosk Reports
- [ ] Verify Time sidebar no longer shows device links
- [ ] Test with `hr_manager` role (should see all device links)
- [ ] Test with `hr_officer` role (should see device links)

---

## Quick Commands
```bash
# Git commit + push
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
git add -A && git commit -m "feat: move device links to Devices topNav group" && git push

# Clear model config cache (if needed)
php artisan tinker --execute="app(\QuickerFaster\UILibrary\Services\Config\ModelConfigRepository::class)->forget('attendance.kiosk_device');"
```
