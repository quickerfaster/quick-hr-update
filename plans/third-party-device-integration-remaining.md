# Third-Party Biometric Device Integration — Remaining Work

> **Status:** Phases 1–2 complete. Phases 3–4 + testing remain.  
> **Last Updated:** 2026-12-09

---

## Immediate: Test What's Already Built

### Database Setup

- [ ] Run `php artisan migrate` to create the four new tables
- [ ] Run `php artisan db:seed --class=HrRoleSeeder` to assign new permissions
- [ ] Verify tables exist: `third_party_devices`, `device_company_assignments`, `third_party_device_employee_mappings`, `unassigned_punches`

### Manual Smoke Tests (via Tinker or DB)

- [ ] Create a `ThirdPartyDevice` record (ZKTeco, serial=TEST001, protocol=iclock, status=active)
- [ ] Verify `api_key` was auto-generated
- [ ] Create a `DeviceCompanyAssignment` linking device to a company
- [ ] Create a `ThirdPartyDeviceEmployeeMapping` linking device PIN "1001" to an employee
- [ ] Verify `ThirdPartyDeviceEmployeeMapping::resolveEmployee('TEST001', '1001')` returns the correct employee

### API Endpoint Tests (via curl or Postman)

- [ ] **ZKTeco GET handshake:** `GET /api/devices/zkteco/iclock/cdata?SN=TEST001&api_key=...`
  - Expect: `GET OPTION FROM: TEST001\nATTLOGStamp=None\n...TimeZone=1...`
- [ ] **ZKTeco POST punch:** `POST /api/devices/zkteco/iclock/cdata?SN=TEST001&table=ATTLOG&api_key=...`
  - Body: `1001\t2026-12-09 08:00:00\t0\t1\t0\t0\t0`
  - Expect: `OK` (plain text)
  - Verify: `ClockEvent` created with `method=biometric`, `device_id=TEST001`
- [ ] **ZKTeco idempotency:** Send same punch twice → second should return `OK` but not create duplicate
- [ ] **ZKTeco unmapped PIN:** Send punch for PIN "9999" (no mapping) → should create `UnassignedPunch`
- [ ] **Hikvision event:** `POST /api/devices/hikvision/events?sn=TEST001&api_key=...`
  - Body: multipart/form-data with `AccessControllerEvent` JSON (majorEventType=5, subEventType=75, employeeNoString="1001", attendanceStatus="checkIn")
  - Expect: `{"status":"created"}`
- [ ] **Hikvision filter:** Send event with `majorEventType=3` (door sensor) → should be ignored
- [ ] **Hikvision filter:** Send event with `subEventType=99` (failed scan) → should be ignored
- [ ] **Batch endpoint:** `POST /api/devices/ingest/batch` with array of punches → verify counts

### Management UI Tests (via browser)

- [ ] Navigate to `/attendance/third-party-devices` as `hr_manager`
- [ ] Verify "Third-Party Devices" appears in Devices sidebar
- [ ] Create a new device via the data table drawer
- [ ] Edit device status (pending → active)
- [ ] Verify `last_seen_at` updates after a heartbeat/punch
- [ ] Verify `hr_officer` can view and create but NOT delete

### Attendance Pipeline Integration

- [ ] After a punch is ingested, verify `ProcessAttendanceJob` was dispatched
- [ ] Verify the `ClockEvent` appears in the Clock Events data table
- [ ] Verify attendance recalculation runs correctly for the affected employee/date

---

## Phase 3: Bridges (On-Demand — Build Only When a Paying Client Needs It)

### 3A: Local Sync Agent (Windows .exe)

- [ ] **Decision gate:** Only build when a client has legacy ZKTeco without ADMS, or DES20/30 units
- [ ] Choose language: Go (single binary, zero deps) or Node.js + `node-zklib`
- [ ] Implement TCP polling loop (port 4370) using `node-zklib` or `pyzk`
- [ ] Implement attendance log retrieval since last sync cursor
- [ ] Implement normalization (same format as `ZktecoIclockNormalizer`)
- [ ] Implement HTTP upload to `POST /api/devices/ingest/batch`
- [ ] Implement Windows Service registration (auto-restart after power outages)
- [ ] Build simple GUI: Tenant API Token field + Device IP field + Auto-scan button
- [ ] Package as single `.exe` (Go: `go build`, Node: `pkg`, Python: PyInstaller/Nuitka)
- [ ] Create installer script (NSIS or Inno Setup)
- [ ] Build Docker image as secondary artifact
- [ ] Write client-facing setup guide (PDF with screenshots)
- [ ] Test with physical ZKTeco K40 over TCP port 4370

### 3B: Hikvision ISUP Gateway

- [ ] **Decision gate:** Only build when a client has entry-level Hikvision DS-K1A802AMF (no HTTP Listening)
- [ ] Download Hikvision Device Gateway middleware from partner portal
- [ ] Deploy on dedicated Linux VM (or existing infrastructure)
- [ ] Configure ISUP port (TCP 7660) and webhook forward URL
- [ ] Test with physical Hikvision DS-K1A802AMF
- [ ] Document setup steps for client IT/installer

---

## Phase 4: Advanced Features (Future)

### 4A: Two-Way Sync (SaaS → Device)

- [ ] Research ZKTeco ADMS command queue protocol
- [ ] Research Hikvision ISAPI device management endpoints
- [ ] Implement "Push Employee to Device" action in UI
- [ ] Implement "Deactivate Employee on Device" action
- [ ] Implement "Sync All Employees" bulk action
- [ ] Add sync status column to `third_party_device_employee_mappings`

### 4B: Device Health Monitoring

- [ ] Dashboard widget: device online/offline status (green/red dot)
- [ ] Alert: device hasn't checked in for X hours (configurable threshold)
- [ ] Alert: device battery low (for UPS-equipped devices)
- [ ] Device uptime/availability report

### 4C: Multi-Branch Dashboard

- [ ] Map view of all device locations (Leaflet/Google Maps)
- [ ] Per-branch attendance summary widget
- [ ] Device utilization report (punches per day, peak hours)

### 4D: Unassigned Punches Queue UI

- [ ] Badge in topNav/sidebar: "⚠️ N unassigned punches"
- [ ] Dedicated page: list of unassigned punches grouped by device + PIN
- [ ] "Assign to Employee" action with employee search/select
- [ ] "Assign & Credit All Past Punches" bulk action
- [ ] "Ignore" action for test/unknown PINs
- [ ] Auto-reconcile when a new `ThirdPartyDeviceEmployeeMapping` is created

---

## Operational Tasks

### Infrastructure

- [ ] cPanel deploy for staging (`agriwatts-demo.quickerfaster.com`)
- [ ] Run migrations on staging
- [ ] Run seeder on staging
- [ ] Clear config cache: `php artisan config:clear`
- [ ] Clear model config cache if needed

### Device Procurement

- [ ] Budget approval: ~₦250,000–400,000
- [ ] Purchase 1× ZKTeco K40 or MB160 (from Computer Village Mart / Colony Technologies / Jiji)
- [ ] Purchase 1× Hikvision DS-K1T331W or DS-K1A802AMF
- [ ] Skip DES20 unless a paying client specifically requests it

### Integration Testing with Real Devices

- [ ] Configure ZKTeco K40 ADMS URL to staging subdomain
- [ ] Enroll test employee on device with PIN matching SaaS mapping
- [ ] Perform clock-in → verify punch appears in SaaS within seconds
- [ ] Perform clock-out → verify
- [ ] Test break-in/break-out if supported
- [ ] Test face verification (verify code 15)
- [ ] Test fingerprint verification (verify code 1)
- [ ] Test offline buffering: unplug device network → clock in → reconnect → verify punches flush
- [ ] Test idempotency: send same punch twice via device retry
- [ ] Configure Hikvision DS-K1T331W HTTP Listening URL
- [ ] Repeat all tests for Hikvision
- [ ] Test Hikvision event filtering (door sensor, tamper, failed scan ignored)
- [ ] Test multi-company: same device, two companies, different PIN ranges

### Documentation

- [ ] Client onboarding guide: "How to Connect Your ZKTeco Device"
- [ ] Client onboarding guide: "How to Connect Your Hikvision Device"
- [ ] Setup card template (printable PDF with server URL, device key, PIN ranges, QR code)
- [ ] Troubleshooting guide: common issues (wrong timezone, firewall, retry storms)
- [ ] Internal runbook: how to diagnose ingestion failures

### Production Readiness

- [ ] Rate limiting: verify 60 punches/min/device limit works
- [ ] Load test: simulate 50 devices pushing simultaneously during 8am rush
- [ ] Monitoring: add ingestion metrics to existing monitoring (prometheus/datadog/etc.)
- [ ] Alerting: alert if ingestion rate drops to zero for > 5 minutes
- [ ] Backup: verify `unassigned_punches` and `clock_events` are in backup rotation
- [ ] GDPR/data retention: document that raw payloads in `unassigned_punches` may contain PII

---

## Summary

| Category | Items | Priority |
|----------|-------|----------|
| Immediate testing | 20+ checks | 🔴 Before any client uses this |
| Phase 3: Bridges | 2 sub-projects | 🟡 Only when a paying client needs it |
| Phase 4: Advanced | 4 feature areas | 🟢 After Phases 1–3 are stable in production |
| Operational | 15+ tasks | 🔴 Before production deployment |
