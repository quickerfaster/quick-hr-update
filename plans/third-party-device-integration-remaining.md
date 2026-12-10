# Third-Party Biometric Device Integration — Remaining Work

> **Status:** Phases 1–2 complete. Attendance pipeline fixed. UI polished.  
> **Last Updated:** 2026-12-10

---

## ✅ Completed (This Session)

### Phase 1: Foundation (Ingestion Pipeline)
- [x] 4 migrations: `third_party_devices`, `device_company_assignments`, `third_party_device_employee_mappings`, `unassigned_punches`
- [x] 4 models: `ThirdPartyDevice`, `DeviceCompanyAssignment`, `ThirdPartyDeviceEmployeeMapping`, `UnassignedPunch`
- [x] `NormalizedPunch` DTO
- [x] `DeviceIngestionService` (idempotent, dedup cache, quarantine, reconciliation)
- [x] `ZktecoIclockNormalizer` (ADMS/ICLOCK tab-separated protocol)
- [x] `HikvisionIsapiNormalizer` (ISAPI HTTP Listening, event filtering)
- [x] `DeviceIngestionController` + routes (`/api/devices/zkteco/iclock/cdata`, `/api/devices/hikvision/events`, `/api/devices/ingest/batch`)

### Phase 2: Management UI
- [x] `Data/third_party_device.php` data config
- [x] `Resources/views/third-party-devices.blade.php`
- [x] Navigation: "Third-Party Devices" in Devices sidebar (order 4)
- [x] Permissions: `view/create/edit/delete_third_party_device`
- [x] `HrRoleSeeder`: `hr_manager` full CRUD, `hr_officer` view+create+edit

### Attendance Pipeline Fix
- [x] **Root cause:** `AttendanceCalculator::calculateAttendanceMetrics()` threw `RuntimeException('No default attendance policy found.')` when no policy existed — 20 failed jobs on staging
- [x] **Fix:** Graceful fallback with `status='present_no_policy'`, `calculation_method='basic_no_policy'`, `needs_review=true`, warning note
- [x] **HR visibility:** `⚠️ Present (No Policy)` status, `⚠️ Basic (No Policy)` calculation method, `notes` + `calculation_method` in default list view

### Default Sort (Newest First)
- [x] **Library:** Added `applyDefaultSort()` to `DataTable.php` — reads `defaultSort` from data config
- [x] **6 data configs:** `attendance` (date desc), `clock_event` (timestamp desc), `attendance_session` (start_time desc), `attendance_adjustment` (created_at desc), `kiosk_device` (last_seen_at desc), `device_registration` (last_login_at desc)

### Devices Overview Dashboard
- [x] Navigation: Moved `kiosk_reports` to order 1, renamed "Overview" (chart-bar icon)
- [x] Context group `url` updated to `attendance/dashboard-kiosk-reports`
- [x] Dashboard title: `'Devices Overview'` (was `'Kiosk & Clock App Reports'`)
- [x] Blade overrides: `title:enabled=false`, `titleRow:enabled=false`, `breadcrumb:enabled=false` (matches Time/Scheduling/Policies pattern)

### Android Clock App — ESS Tab Fix
- [x] **Root cause:** Android WebView doesn't support CSS `position:fixed`/`z-index` used by UILibrary drawers/dropdowns
- [x] **Fix:** Replaced WebView with Chrome Custom Tabs (`androidx.browser:browser:1.8.0`)
- [x] Tapping ESS tab launches Chrome Custom Tab with full browser rendering
- [x] Auto-returns to Clock tab after launch

### Deployment Fixes
- [x] `.cpanel.yml`: `cp` errors suppressed with `2>/dev/null || true`
- [x] Migrations: `Schema::hasTable()` guards for idempotency
- [x] Migrations: Explicit short FK names (`indexName:`) to avoid MySQL 64-char limit

### Testing
- [x] `ThirdPartyDeviceIntegrationTest`: 18 tests, 84 assertions (data configs, navigation, permissions, FK names, defaultSort)

---

## 🔴 Immediate Testing (Before Production)

### Database
- [ ] Run `php artisan migrate` on staging (all 4 migrations pass)
- [ ] Run `php artisan db:seed --class=HrRoleSeeder` on staging
- [ ] Verify tables: `third_party_devices`, `device_company_assignments`, `third_party_device_employee_mappings`, `unassigned_punches`

### API Endpoint Tests (curl/Postman)
- [ ] ZKTeco GET handshake → returns `GET OPTION FROM: {SN}\n...TimeZone=1...`
- [ ] ZKTeco POST punch → returns `OK`, creates `ClockEvent` with `method=biometric`
- [ ] ZKTeco idempotency → duplicate returns `OK` without creating duplicate
- [ ] ZKTeco unmapped PIN → creates `UnassignedPunch`
- [ ] Hikvision valid event → creates `ClockEvent`
- [ ] Hikvision filter (door sensor, failed scan) → ignored
- [ ] Batch endpoint → correct counts

### Management UI
- [ ] Navigate to `/attendance/third-party-devices` as `hr_manager`
- [ ] Create/edit/delete device via data table
- [ ] Verify `hr_officer` can view/create but NOT delete
- [ ] Verify Devices sidebar shows: Overview → Kiosk Devices → Device Registrations → Third-Party Devices

### Attendance Pipeline
- [ ] Clock in as employee without policy → attendance created with `⚠️ Present (No Policy)` status
- [ ] Clock in as employee with policy → normal attendance calculation
- [ ] Verify `ProcessAttendanceJob` dispatches and completes
- [ ] Verify default sort: newest attendance on page 1

### Android Clock App
- [ ] Rebuild APK with Chrome Custom Tabs
- [ ] Tap ESS tab → Chrome Custom Tab opens with full ESS portal
- [ ] Close tab → returns to Clock screen
- [ ] Verify drawers, dropdowns, module/company switcher all work in Chrome Custom Tab

---

## 🟡 Phase 3: Bridges (On-Demand)

### 3A: Local Sync Agent (Windows .exe)
- [ ] **Gate:** Only build when a client has legacy ZKTeco without ADMS, or DES20/30
- [ ] Choose language: Go (single binary) or Node.js + `node-zklib`
- [ ] TCP polling loop (port 4370)
- [ ] Attendance log retrieval with sync cursor
- [ ] HTTP upload to `POST /api/devices/ingest/batch`
- [ ] Windows Service registration (auto-restart after power outages)
- [ ] Simple GUI: Tenant API Token + Device IP + Auto-scan
- [ ] Package as single `.exe`
- [ ] Docker image (secondary)

### 3B: Hikvision ISUP Gateway
- [ ] **Gate:** Only build when a client has DS-K1A802AMF (no HTTP Listening)
- [ ] Deploy Hikvision Device Gateway middleware on VM
- [ ] Configure ISUP port (TCP 7660) + webhook forward URL
- [ ] Test with physical device

---

## 🟢 Phase 4: Advanced (Future)

- [ ] Two-way sync (SaaS → Device: enroll/deactivate employees)
- [ ] Device health monitoring dashboard widget
- [ ] Multi-branch map view
- [ ] Unassigned punches queue UI (badge, assign, resolve, bulk credit)
- [ ] Third-party device widgets on Devices Overview dashboard

---

## 🔴 Operational (Before Production)

- [ ] cPanel deploy for staging
- [ ] Budget approval: ~₦250,000–400,000 for test devices
- [ ] Purchase 1× ZKTeco K40/MB160
- [ ] Purchase 1× Hikvision DS-K1T331W/DS-K1A802AMF
- [ ] Real device integration testing (all scenarios)
- [ ] Client onboarding guide: "How to Connect Your ZKTeco Device"
- [ ] Client onboarding guide: "How to Connect Your Hikvision Device"
- [ ] Setup card template (printable PDF)
- [ ] Rate limiting verification (60 punches/min/device)
- [ ] Load test: 50 devices during 8am rush
- [ ] Monitoring + alerting setup
- [ ] Remove diagnostic route (`/debug/attendance-pipeline`) from `routes/web.php`
