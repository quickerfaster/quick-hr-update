# AI Handoff: Announcement System — Tiers 2 & 3

## Session Context

This is a continuation of a multi-session HR dashboard audit + ESS absence reporting + feedback system + announcement system implementation. **Tier 1 (Global Announcement Banner) is complete.** This session will implement Tiers 2 and 3.

---

## Project Structure

```
Library (UI framework):  /Users/mac/Projects/Libraries/ui-library/
Consuming HR app:       /Users/mac/Projects/LaravelProjects/hr-consuming-app/
HR module:              app/Modules/Hr/
```

---

## Library Philosophy (Critical Rules)

1. **Config-driven**: Everything is defined in PHP config files, not hardcoded in Blade
2. **Domain-agnostic**: The library (`src/`) knows nothing about HR, Payroll, Leave — only generic widgets, tables, forms
3. **Module isolation**: Each module owns its own dashboards, data configs, routes
4. **Two-domain test**: Library `src/` must NEVER reference `App\Modules\*`
5. **Composite dashboards**: Multiple config files can merge into one dashboard view
6. **Widget types**: Each widget type has a processor class that resolves config → rendered output

---

## What Was Already Implemented (Tier 1 — Complete)

### Announcement System
| File | Purpose |
|------|---------|
| `Database/Migrations/2026_11_29_000002_create_announcements_table.php` | `announcements` + `announcement_dismissals` tables |
| `src/Models/Announcement.php` | Model with severity, targeting, scheduling, `scopeActive()`, timezone mutators |
| `src/Models/AnnouncementDismissal.php` | Per-user dismissal tracking |
| `src/Resources/views/components/announcement-banner.blade.php` | Banner UI below topNav with dismiss, role/company filtering |
| `src/Resources/views/components/layouts/app-layout.blade.php` | Banner included between topNav and main content |
| `src/Routes/web.php` | `POST /announcements/{id}/dismiss` route |
| `src/Core/Admin/Data/announcement.php` | Admin data table config |
| `src/Core/Admin/Config/navigation.php` | Feedback → Announcements nav entry |
| `src/Core/Admin/Routes/web.php` | `/admin/announcements` route |
| `src/Core/Admin/Resources/views/admin/announcements.blade.php` | Admin view |

### Timezone-Aware Datetimepicker
| File | Change |
|------|--------|
| `src/Components/FieldTypes/DatetimepickerField.php` | `renderForm()` converts UTC → app timezone |
| `src/Http/Livewire/DataTables/DataTableForm.php` | `loadRecord()` formats datetimepicker in app timezone |
| `src/Resources/views/components/fields/datetimepicker.blade.php` | Alpine.js + flatpickr with manual UTC conversion |
| `public/assets/js/quicker-faster.js` | MutationObserver handles `[data-datetimepicker]` |

### Key Design Decisions
- **Announcements stored in UTC**, displayed in app timezone
- **Flatpickr with manual UTC conversion** in `onChange` (using `getUTC*` methods)
- **`scopeActive()`** filters by `is_active`, `starts_at <= now()`, `ends_at >= now()->startOfMinute()`
- **Role targeting**: comma-separated string (e.g., `"employee,manager"`) — DataTableForm handles natively
- **Company targeting**: single select dropdown (nullable = all companies)
- **Banner uses `session('current_company_id')`** for company filtering (not `Auth::user()->company_id`)
- **Dismissal**: per-user, persisted in `announcement_dismissals` table, smooth fade-out animation

### Published Files in Consuming App (MUST SYNC)
- `resources/views/vendor/qf/components/fields/datetimepicker.blade.php`
- `public/vendor/ui-library/assets/js/quicker-faster.js`

---

## What to Implement Now

### Tier 2: Dashboard Announcement Widget

A new dashboard widget type (`type: 'announcements'`) that shows company news/announcements as a scrollable list on the dashboard.

**Requirements:**
- New widget processor: `src/Widgets/AnnouncementsWidgetProcessor.php`
- New widget blade: `src/Resources/views/widgets/announcements.blade.php`
- Register in `src/Services/Widgets/WidgetProcessor.php` map
- Add to My Portal dashboard: `app/Modules/Hr/Data/dashboards/dashboard_my_portal.php`
- Shows active announcements for the current company (or all if no company filter)
- Scrollable list with severity badges (🔴🟡🔵🟢)
- Each item shows title + content preview
- Dismissible per-announcement (reuses `announcement_dismissals` table)

**Widget Config Example:**
```php
[
    'type'  => 'announcements',
    'title' => 'Company Announcements',
    'icon'  => 'fas fa-bullhorn',
    'color' => 'primary',
    'width' => 6,
    'limit' => 5,
],
```

### Tier 3: "What's New" Modal

A modal that appears on first login after an app update, showing new features.

**Requirements:**
- New model/migration: `whats_new_items` table (version, title, description, icon, order)
- New admin data config: `src/Core/Admin/Data/whats_new.php`
- New blade partial: `src/Resources/views/components/whats-new-modal.blade.php`
- Dismissal tracking: store last seen version per user (in `user_meta` or similar)
- Trigger: check on app layout load if user's `last_seen_version < current_version`
- Modal shows items for the current version
- "Got it!" button dismisses and stores current version

---

## Files to Create/Modify

### Tier 2 — Dashboard Widget
```
CREATE: src/Widgets/AnnouncementsWidgetProcessor.php
CREATE: src/Resources/views/widgets/announcements.blade.php
MODIFY: src/Services/Widgets/WidgetProcessor.php (add 'announcements' to map)
MODIFY: app/Modules/Hr/Data/dashboards/dashboard_my_portal.php (add widget)
```

### Tier 3 — What's New Modal
```
CREATE: Database/Migrations/2026_11_29_000004_create_whats_new_items_table.php
CREATE: src/Models/WhatsNewItem.php
CREATE: src/Core/Admin/Data/whats_new.php
CREATE: src/Resources/views/components/whats-new-modal.blade.php
MODIFY: src/Resources/views/components/layouts/app-layout.blade.php (include modal)
MODIFY: src/Core/Admin/Config/navigation.php (add to Feedback context)
MODIFY: src/Core/Admin/Routes/web.php (add route)
```

---

## Database

- Main: `mysql://root:Honestee@127.0.0.1:3306/honestee`
- Test: `mysql://root:Honestee@127.0.0.1:3306/honestee_test`

⚠️ The test DB (`honestee_test`) is out of sync. Do not rely on DB-backed integration tests.

---

## Pre-Coding Checklist
- [ ] No library `src/` files reference `App\Modules\*` (two-domain test)
- [ ] Widget configs follow the library's widget schema
- [ ] All labels/text use translation keys or are human-readable
- [ ] New widget type registered in `WidgetProcessor.php` map

## Post-Coding Checklist
- [ ] `php -l` on every changed PHP file
- [ ] `php artisan optimize:clear`
- [ ] Refresh each dashboard in the browser — no blank pages, no 500s
- [ ] No `App\Modules\*` references leak into the library `src/`
- [ ] Run `php artisan test` — all existing tests still pass
- [ ] Sync published views in consuming app (`resources/views/vendor/qf/`)
- [ ] Sync published JS in consuming app (`public/vendor/ui-library/assets/js/`)

---

## Git Branches
```
Library:     main (https://github.com/quickerfaster/ui-library.git)
Consuming:   main (https://github.com/quickerfaster/quick-hr-update.git)
```

Latest commits:
- Library: `53927b5` — "fix: use manual UTC formatting in flatpickr onChange"
- Consuming: `a28b12b` — "fix: sync published datetimepicker with manual UTC formatting"

---

## Key Reference Docs
- Library widget system: `docs/library/07-component-catalog.md`
- Library engines: `docs/library/09-engines-and-services.md`
- HR user guide: `docs/user/hr/README.md`
- Absence report guide: `docs/user/attendance/absence-report.md`
- This handoff: `docs/ai-handoff-announcement-tiers-2-3.md`

---

## Existing Widget Processors (for reference)
```
src/Widgets/StatWidgetProcessor.php
src/Widgets/ActionCardWidgetProcessor.php
src/Widgets/PulseSurveyWidgetProcessor.php  ← Most similar to Tier 2
src/Widgets/ListWidgetProcessor.php
src/Widgets/ChartWidgetProcessor.php
```

## Existing Dashboard Configs (for reference)
```
app/Modules/Hr/Data/dashboards/dashboard_my_portal.php  ← Add Tier 2 widget here
```

## Existing Modal Pattern (for Tier 3 reference)
```
src/Resources/views/components/layouts/app-layout.blade.php  ← Global modals section
src/Http/Livewire/Modals/AlertModal.php
```
