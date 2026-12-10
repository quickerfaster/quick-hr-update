# Third-Party Biometric Device Integration Plan

> **Status:** Phases 1–2 Complete | Attendance Pipeline Fixed | UI Polished
> **Date:** 2026-12-10
> **Context:** Nigerian HR SaaS (WidelyHR) — Laravel 11 + UILibrary

---

## 1. Executive Summary

Integrate ZKTeco, Hikvision, and DES clocking devices into the existing HR SaaS using a **push-first architecture** (devices push attendance logs to the cloud), with a **local sync agent fallback** for older/offline devices. The existing codebase already has 80% of the infrastructure needed — the `ClockEvent` model, batch ingestion endpoint, idempotency, and attendance recalculation pipeline are all in place.

### 1.1 Alignment with Existing Multi-Tenancy Architecture

The SaaS uses a two-level multi-tenancy model that this plan fully respects:

| Level | Mechanism | What It Means for Devices |
|-------|-----------|--------------------------|
| **Level 1: Database isolation** | Subdomain → separate database per client (e.g., `client-a.my-domain.com` → `client_a.db`) | Each client's devices, employees, and punches are in a completely isolated database. The device pushes to its client-specific subdomain URL. |
| **Level 2: Workspace scoping** | `HasCompanyScope` trait + company switcher on TopNav (multiple companies within one database) | A single physical device can serve multiple companies within the same client workspace (e.g., holding company with subsidiaries). The `device_company_assignments` pivot maps device → companies, and punch routing resolves `(device_serial, PIN) → Employee → company_id`. |

**Key principle:** The plan never crosses Level 1 boundaries. A device registered in `client_a.db` cannot affect `client_b.db`. The subdomain URL the device is configured with determines which database receives its punches.

---

## 2. Existing Infrastructure (What We Already Have)

### 2.1 ClockEvent Model & Table
[`app/Modules/Attendance/Models/ClockEvent.php`](app/Modules/Attendance/Models/ClockEvent.php)

| Field | Current Use | Relevance |
|-------|-------------|-----------|
| `method` | `web`, `mobile`, `biometric`, `kiosk`, `api`, `manual` | **Already has `biometric` and `api`** — perfect for third-party devices |
| `device_id` | Android device ID string | Maps to third-party device serial number |
| `device_name` | Android device name | Maps to third-party device model name |
| `sync_status` | `pending` / `synced` | Already supports offline→sync workflow |
| `sync_attempts` | Retry counter | Already supports retry logic |
| `employee_id` + `event_type` + `timestamp` | Unique constraint | **Built-in deduplication** — prevents duplicate punches |

### 2.2 Existing API Endpoints
[`app/Modules/Attendance/Routes/web.php`](app/Modules/Attendance/Routes/web.php)

| Endpoint | Method | Purpose |
|----------|--------|---------|
| `POST /api/clock-events` | Single event | Already handles Android app clock-ins |
| `POST /api/clock-events/batch` | Batch events | **Directly reusable** for device batch uploads |
| `POST /api/kiosk/activate` | Kiosk activation | Pattern for device registration |
| `GET /api/kiosk/employees` | Employee sync | Pattern for employee→device sync |

### 2.3 Existing Services
| Service | File | Role |
|---------|------|------|
| `ClockEventRecorderService` | [`Services/ClockEventRecorderService.php`](app/Modules/Attendance/Services/ClockEventRecorderService.php) | Idempotent clock-in/out with geofence |
| `ProcessAttendanceJob` | [`Jobs/ProcessAttendanceJob.php`](app/Modules/Attendance/Jobs/ProcessAttendanceJob.php) | Recalculates attendance after new events |
| `GeofenceValidator` | [`Services/GeofenceValidator.php`](app/Modules/Attendance/Services/GeofenceValidator.php) | Location validation |

### 2.4 Existing Models
| Model | Table | Role |
|-------|-------|------|
| `KioskDevice` | `kiosk_devices` | Android kiosk app devices (activation code, API token, config) |
| `DeviceRegistration` | `device_registrations` | Employee-to-device binding (for phone clock app) |
| `Employee` | `employees` | Has `kiosk_pin` field for PIN-based clock-in |

---

## 3. Architecture Decision: Push-First, Agent-Fallback

```
┌──────────────────────────────────────────────────────────────────┐
│                        HR SaaS (Cloud)                           │
│                                                                  │
│  ┌─────────────────────┐  ┌──────────────────────────────────┐  │
│  │  ZKTeco Ingestion   │  │  Hikvision Ingestion             │  │
│  │  /api/devices/      │  │  /api/devices/                   │  │
│  │  zkteco/iclock/     │  │  hikvision/events                │  │
│  │  cdata              │  │                                  │  │
│  └────────┬────────────┘  └──────────────┬───────────────────┘  │
│           │                              │                       │
│           └──────────┬───────────────────┘                       │
│                      ▼                                           │
│  ┌─────────────────────────────────────────────────────────────┐ │
│  │              DeviceIngestionService                         │ │
│  │  • Protocol detection & normalization                       │ │
│  │  • Device serial → tenant/company resolution                │ │
│  │  • Employee PIN → employee_id mapping                       │ │
│  │  • Idempotency (composite key dedup)                        │ │
│  │  • ClockEvent creation + ProcessAttendanceJob dispatch      │ │
│  └─────────────────────────────────────────────────────────────┘ │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────────┐ │
│  │              ThirdPartyDevice Model (NEW)                   │ │
│  │  • device_type: zkteco | hikvision | des                    │ │
│  │  • device_serial: unique identifier from device             │ │
│  │  • protocol: iclock | isapi | isup | des_cloud              │ │
│  │  • api_key: for device→server auth                          │ │
│  │  • company_id: tenant scoping                               │ │
│  │  • last_seen_at, firmware_version, status                   │ │
│  └─────────────────────────────────────────────────────────────┘ │
└──────────────────────────────────────────────────────────────────┘
           ▲                              ▲
           │ (push)                        │ (push)
           │                              │
┌──────────┴──────────┐    ┌──────────────┴───────────────────────┐
│  ZKTeco Device      │    │  Hikvision Device                    │
│  (K40, MB160,       │    │  (DS-K1A802, DS-K1T331W)             │
│   iClock 880)       │    │                                      │
│                     │    │  Configured to POST to:               │
│  ADMS URL set to:   │    │  /api/devices/hikvision/events       │
│  /api/devices/      │    │                                      │
│  zkteco/iclock/cdata│    │                                      │
└─────────────────────┘    └──────────────────────────────────────┘

           ┌──────────────────────────────────────┐
           │  Fallback: Local Sync Agent          │
           │  (Node.js / Python / Go)             │
           │                                      │
           │  • Polls device over TCP/IP :4370    │
           │  • Forwards to SaaS REST API         │
           │  • Runs on office PC / Raspberry Pi  │
           │  • Handles older ZKTeco without ADMS │
           └──────────────────────────────────────┘
```

### Why Push-First?

| Concern | Push (ADMS/ISAPI) | Poll (TCP/IP :4370) |
|---------|-------------------|---------------------|
| NAT/Firewall | Device initiates outbound HTTP — no port forwarding | Requires port forwarding or LAN agent |
| Dynamic IP | Device doesn't need static IP | Server must know device IP |
| Power outages | Device buffers locally, flushes on reconnect | Same, but agent must also survive |
| Setup complexity | Configure one URL on device | Install agent software on client PC |
| Security | HTTPS + API key | Raw TCP, needs LAN isolation |

---

## 4. Implementation Phases

### Phase Overview

| Phase | What | Middleware Required? | Effort |
|-------|------|---------------------|--------|
| **1. Direct Push (MVP)** | API endpoints for ZKTeco ADMS + Hikvision ISAPI HTTP Listening, device registration, setup card, `DeviceIngestionService`, protocol normalizers | **None** — device pushes directly to SaaS | Core Laravel dev |
| **2. Management UI** | Data tables, blade views, navigation, permissions, unassigned punches queue with assign/resolve UI | None | UI work |
| **3. Bridges (on-demand)** | Windows `.exe` local agent for legacy ZKTeco/DES, Hikvision ISUP Gateway VM for entry-level models | **Yes** — only for clients with older hardware | Separate projects |
| **4. Advanced** | Two-way sync, health monitoring dashboard, multi-branch map | None | Future |

**Phase 1 is the MVP and requires zero middleware.** Modern ZKTeco devices (K40, MB160, iClock 880 with ADMS firmware) and Hikvision devices (DS-K1T331W, DS-K1T804AMF with HTTP Listening) push attendance directly to the SaaS API — the HR admin simply enters the subdomain URL in the device's settings menu. No Windows PC, no VM, no agent.

**Phases 3–4 are only built when needed:**
- Phase 3 (bridges): When a client has older non-ADMS ZKTeco or DES20/30 units and refuses to buy new hardware.
- Phase 4 (advanced): When the direct-push pipeline is stable in production with paying clients.

### Which Devices Work With Phase 1 Alone

| Device | Direct Push? | Configuration |
|--------|-------------|---------------|
| ZKTeco K40, MB160, iClock 880 (ADMS firmware) | ✅ Yes | Enter SaaS URL in Cloud Server Settings |
| Hikvision DS-K1T331W, DS-K1T804AMF (HTTP Listening) | ✅ Yes | Enter webhook URL in Network → HTTP Listening |
| Older ZKTeco without ADMS menu | ❌ Needs Phase 3 | Local agent required |
| DES20 / DES30 (if ZKTeco-compatible) | ⚠️ Test first | May work if ADMS-compatible |
| Hikvision DS-K1A802AMF (no HTTP Listening) | ❌ Needs Phase 3 | ISUP Gateway required |

---

### Phase 1: Foundation (Core Ingestion Pipeline)

#### 4.1.1 New Migration: `third_party_devices` table

**Design Decision:** Multi-tenant via many-to-many pivot, not a hard `company_id` FK. Nigerian co-working spaces, holding companies, and shared office plazas frequently share one reception terminal across multiple legal entities. Routing is done at punch time via `(device_serial, device_user_pin) → Employee → tenant_id`.

```php
Schema::create('third_party_devices', function (Blueprint $table) {
    $table->id();
    $table->string('device_type');        // 'zkteco', 'hikvision', 'des'
    $table->string('device_serial')->unique(); // manufacturer serial number (globally unique)
    $table->string('device_model')->nullable(); // e.g., 'K40', 'DS-K1T331W'
    $table->string('device_name')->nullable();  // user-friendly label
    $table->string('protocol');            // 'iclock', 'isapi', 'isup', 'zkteco_tcp'
    $table->string('api_key', 64)->unique();    // device→server auth token
    $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
    $table->string('status')->default('pending'); // pending, active, suspended, decommissioned
    $table->string('firmware_version')->nullable();
    $table->timestamp('last_seen_at')->nullable();
    $table->json('config')->nullable();    // protocol-specific settings
    $table->timestamps();
    $table->softDeletes();

    $table->index('device_type');
    $table->index('status');
});

// Many-to-many: device ↔ companies within the same client database
// (NOT cross-database — each client's database is isolated via subdomain)
Schema::create('device_company_assignments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('third_party_device_id')->constrained()->cascadeOnDelete();
    $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
    $table->string('pin_range_start')->nullable(); // e.g., '1000' — Company A gets PINs 1000-1999
    $table->string('pin_range_end')->nullable();   // e.g., '1999'
    $table->boolean('is_active')->default(true);
    $table->timestamps();

    $table->unique(['third_party_device_id', 'company_id']);
});
```

**PIN Collision Prevention:** When a device is shared across companies within the same workspace, each company gets a non-overlapping PIN range (e.g., Company A: 1000–1999, Company B: 2000–2999). The SaaS auto-assigns ranges and the setup card tells the installer which range to use for each company's employees.

#### 4.1.2 New Models

**`ThirdPartyDevice`** — [`app/Modules/Attendance/Models/ThirdPartyDevice.php`](app/Modules/Attendance/Models/ThirdPartyDevice.php)

- `belongsToMany Company` via `device_company_assignments`
- `hasMany ClockEvent` (via `device_id` = `device_serial`)
- `hasMany ThirdPartyDeviceEmployeeMapping`
- `isActive()` helper
- `getCompanies()` — returns assigned companies within this database

**`DeviceCompanyAssignment`** — [`app/Modules/Attendance/Models/DeviceCompanyAssignment.php`](app/Modules/Attendance/Models/DeviceCompanyAssignment.php)

- Pivot model with `pin_range_start`, `pin_range_end`
- `belongsTo ThirdPartyDevice`
- `belongsTo Company`

#### 4.1.3 New Service: `DeviceIngestionService`

[`app/Modules/Attendance/Services/DeviceIngestionService.php`](app/Modules/Attendance/Services/DeviceIngestionService.php)

```php
class DeviceIngestionService
{
    // Core method — all protocols funnel through here
    public function ingest(array $normalizedPunch): ClockEventResult
    {
        // 1. Resolve device_serial → ThirdPartyDevice → company_id
        // 2. Resolve employee_pin → Employee → employee_id
        // 3. Build composite dedup key: company_id + device_serial + employee_id + timestamp
        // 4. Check idempotency (reuse existing 10-second window logic)
        // 5. Create ClockEvent with method='biometric'
        // 6. Dispatch ProcessAttendanceJob
    }
}
```

#### 4.1.4 Protocol-Specific Normalizers

| Normalizer | File | Input Format | Output |
|------------|------|-------------|--------|
| `ZktecoIclockNormalizer` | `Services/Device/Normalizers/ZktecoIclockNormalizer.php` | ZKTeco ICLOCK POST body (key=value pairs) | `NormalizedPunch` DTO |
| `HikvisionIsapiNormalizer` | `Services/Device/Normalizers/HikvisionIsapiNormalizer.php` | Hikvision ISAPI JSON/XML event | `NormalizedPunch` DTO |
| `DesCloudNormalizer` | `Services/Device/Normalizers/DesCloudNormalizer.php` | DES cloud webhook payload | `NormalizedPunch` DTO |

#### 4.1.5 New Controller: `DeviceIngestionController`

[`app/Modules/Attendance/Http/Controllers/DeviceIngestionController.php`](app/Modules/Attendance/Http/Controllers/DeviceIngestionController.php)

```php
class DeviceIngestionController extends Controller
{
    // ZKTeco ADMS / ICLOCK push endpoint
    // POST /api/devices/zkteco/iclock/cdata
    public function zktecoIclockCdata(Request $request)
    {
        // 1. Authenticate via device serial + api_key in headers/query
        // 2. Normalize ZKTeco key=value format
        // 3. Delegate to DeviceIngestionService::ingest()
        // 4. Return ZKTeco-compatible response (OK\n)
    }

    // Hikvision ISAPI event push endpoint
    // POST /api/devices/hikvision/events
    public function hikvisionEvents(Request $request)
    {
        // 1. Authenticate via device serial + api_key
        // 2. Normalize Hikvision JSON/XML format
        // 3. Delegate to DeviceIngestionService::ingest()
        // 4. Return Hikvision-compatible response
    }

    // Generic batch endpoint (for local sync agent)
    // POST /api/devices/ingest/batch
    public function batchIngest(Request $request)
    {
        // Accepts array of normalized punches from local agent
    }
}
```

#### 4.1.6 New Routes

```php
// Third-party device ingestion (no auth middleware — device authenticates via api_key)
Route::prefix('api/devices')->group(function () {
    // ZKTeco ICLOCK push (ADMS)
    Route::post('/zkteco/iclock/cdata', [DeviceIngestionController::class, 'zktecoIclockCdata']);
    Route::get('/zkteco/iclock/cdata', [DeviceIngestionController::class, 'zktecoIclockCdata']); // Some devices use GET

    // Hikvision ISAPI/ISUP push
    Route::post('/hikvision/events', [DeviceIngestionController::class, 'hikvisionEvents']);

    // DES cloud webhook
    Route::post('/des/events', [DeviceIngestionController::class, 'desEvents']);

    // Generic batch (for local sync agent)
    Route::post('/ingest/batch', [DeviceIngestionController::class, 'batchIngest']);
});
```

### Phase 2: Device Management UI

#### 4.2.1 New Data Config: `third_party_device`

[`app/Modules/Attendance/Data/third_party_device.php`](app/Modules/Attendance/Data/third_party_device.php)

- Fields: `device_type`, `device_serial`, `device_name`, `device_model`, `protocol`, `location_id`, `status`, `firmware_version`, `last_seen_at`
- Tenant assignments managed via `device_tenant_assignments` pivot (many-to-many with PIN ranges)
- Uses existing UILibrary data table pattern
- Add to `devices` context in navigation

#### 4.2.2 New Blade View

[`app/Modules/Attendance/Resources/views/third-party-devices.blade.php`](app/Modules/Attendance/Resources/views/third-party-devices.blade.php)

- Standard data table with drawers for create/edit
- "Regenerate API Key" action
- "View Recent Punches" drill-down

#### 4.2.3 Navigation Update

Add `third_party_device` to the `devices` context in [`navigation.php`](app/Modules/Attendance/Config/navigation.php):

```php
'devices' => [
    // ... existing items ...
    [
        'key' => 'third_party_device',
        'label' => 'Third-Party Devices',
        'icon' => 'fas fa-fingerprint',
        'route' => '/attendance/third-party-devices',
        'permission' => 'view_third_party_device',
        'order' => 4,
        'page_title' => NULL,
    ],
],
```

### Phase 3: Local Sync Agent (Fallback)

#### 4.3.1 Agent Design

A lightweight background service that:
1. Polls ZKTeco devices over TCP/IP port 4370 using `node-zklib` or `pyzk`
2. Retrieves attendance logs since last sync
3. POSTs normalized punches to `POST /api/devices/ingest/batch`
4. Stores `last_sync_cursor` to avoid re-sending old data
5. Runs as a systemd service (Linux) or Windows Service

#### 4.3.2 Technology Choice

| Option | Pros | Cons |
|--------|------|------|
| **Node.js + node-zklib** | NPM ecosystem, async I/O, easy to package | Requires Node runtime on client PC |
| **Python + pyzk** | Mature library, simple scripts | Requires Python runtime |
| **Go single binary** | Zero dependencies, cross-compile | Smaller library ecosystem for ZKTeco |

**Recommendation:** Node.js — `node-zklib` is the most actively maintained open-source ZKTeco library, and Node's event loop is ideal for long-running polling.

#### 4.3.3 Agent Repository Structure

```
widelyhr-device-agent/
├── package.json
├── src/
│   ├── index.js          # Entry point
│   ├── config.js         # Device config (IP, port, api_key, server URL)
│   ├── poller.js         # TCP/IP polling loop
│   ├── normalizer.js     # Convert raw ZKTeco records to SaaS format
│   └── uploader.js       # HTTP POST to SaaS batch endpoint
├── install.sh            # Linux/macOS install script
└── install.bat           # Windows install script
```

### Phase 4: Advanced Features (Future)

#### 4.4.1 Two-Way Sync (SaaS → Device)
- Push employee enrollments from SaaS to device
- Remote deactivation of employees on device
- Firmware update notifications

#### 4.4.2 Device Health Monitoring
- Dashboard widget showing device online/offline status
- Alert when device hasn't checked in for X hours
- Battery/power status for UPS-equipped devices

#### 4.4.3 Multi-Branch Dashboard
- Map view of all device locations
- Per-branch attendance summary
- Device utilization reports

---

## 5. Employee-to-Device Mapping Strategy

### 5.1 How Third-Party Devices Identify Employees

ZKTeco and Hikvision devices identify employees by:
- **User ID (PIN):** A numeric code (1–999999999) stored on the device
- **Card Number:** For RFID/card-based clock-ins
- **Fingerprint/Face Template:** Biometric matching happens on-device

### 5.2 Mapping Approach

```
┌─────────────────────────────────────────────────────────┐
│  Device Side                    │  SaaS Side            │
│                                │                       │
│  User ID: 10042                │  Employee             │
│  Fingerprint Template #3       │  id: 587              │
│  Card: 00A1B2C3                │  employee_number:     │
│                                │  "EMP-0042"           │
│                                │  kiosk_pin: (hashed)  │
│                                │                       │
│  Device sends:                 │  Resolution:          │
│  user_id=10042                 │  ThirdPartyDevice     │
│  timestamp=2026-12-09 08:03    │  .employeeMappings()  │
│                                │  ->where('device_     │
│                                │    user_id', 10042)   │
│                                │  ->first()            │
│                                │  ->employee_id → 587  │
└─────────────────────────────────────────────────────────┘
```

### 5.3 New Pivot Table: `third_party_device_employee_mappings`

```php
Schema::create('third_party_device_employee_mappings', function (Blueprint $table) {
    $table->id();
    $table->foreignId('third_party_device_id')->constrained()->cascadeOnDelete();
    $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
    $table->string('device_user_id');  // The PIN/ID stored on the device
    $table->string('device_card_number')->nullable(); // RFID card if used
    $table->boolean('is_active')->default(true);
    $table->timestamp('last_synced_at')->nullable();
    $table->timestamps();

    $table->unique(['third_party_device_id', 'device_user_id']);
    $table->index('employee_id');
});
```

### 5.4 Mapping Workflow

1. **Initial Setup:** HR admin exports employee list from SaaS (employee_number + name)
2. **Device Enrollment:** IT staff enrolls employees on the device using the SaaS employee ID as the device User ID
3. **Mapping Creation:** Admin creates mappings in SaaS UI (or via CSV import)
4. **Ongoing:** When device pushes `user_id=10042`, the ingestion service looks up `employee_id=587`

---

## 6. Idempotency & Deduplication Strategy

### 6.1 Existing Protection

The `clock_events` table already has:
```sql
UNIQUE KEY `clock_events_employee_event_time_unique`
    (`employee_id`, `event_type`, `timestamp`)
```

This prevents exact duplicates at the database level.

### 6.2 Additional Protection for Device Batches

Devices may re-send the same batch after network interruptions. The ingestion service should:

```php
// In DeviceIngestionService::ingest()
$dedupKey = implode(':', [
    $device->company_id,
    $device->device_serial,
    $normalizedPunch->employeeId,
    $normalizedPunch->timestamp->format('Y-m-d H:i:s'),
    $normalizedPunch->eventType,
]);

// Check cache for recently processed punches (60-second TTL)
if (Cache::has("device_punch:{$dedupKey}")) {
    return new ClockEventResult(status: 'duplicate');
}

// Process...
Cache::put("device_punch:{$dedupKey}", true, 60);
```

### 6.3 ZKTeco-Specific: `attlog` vs `cdata`

ZKTeco devices have two push modes:
- **`/iclock/cdata`** — Real-time push (each punch as it happens)
- **`/iclock/attlog`** — Batch log retrieval

The `cdata` endpoint receives individual punches. The `attlog` endpoint receives the full log. The dedup cache handles both — if a punch was already received via `cdata`, the `attlog` duplicate is silently ignored.

---

## 7. Security Considerations

### 7.1 Device Authentication

| Method | How |
|--------|-----|
| API Key in header | `Authorization: Bearer dp_sk_live_abc123...` |
| API Key in query | `?api_key=dp_sk_live_abc123...` (for devices that can't set headers) |
| IP whitelist (optional) | Restrict ingestion to known office static IPs |

### 7.2 Rate Limiting

```php
// In DeviceIngestionController
// 60 punches per minute per device (a busy device during shift change)
RateLimiter::for('device-ingestion', function (Request $request) {
    return Limit::perMinute(60)->by($request->input('device_serial') ?? $request->ip());
});
```

### 7.3 Data Validation

- Validate `device_serial` exists and is `active`
- Validate `employee_id` belongs to a company assigned to this device (via `device_company_assignments`)
- Validate `timestamp` is within reasonable bounds (not future, not too far past)
- Sanitize all input — devices may send malformed data

---

## 8. ZKTeco ICLOCK Protocol Details

### 8.1 Request Format

ZKTeco devices POST to the configured ADMS URL with `Content-Type: application/x-www-form-urlencoded`:

```
POST /api/devices/zkteco/iclock/cdata
Content-Type: application/x-www-form-urlencoded

SN=ABC123456789&table=ATTLOG&Stamp=2026-12-09 08:03:15&OpStamp=2026-12-09 08:03:15
```

Or as query parameters (some firmware versions use GET):

```
GET /api/devices/zkteco/iclock/cdata?SN=ABC123456789&table=ATTLOG&Stamp=2026-12-09%2008:03:15
```

### 8.2 Response Format

ZKTeco expects a specific response format:

```
OK\n
```

The `\n` (newline) is critical — without it, some devices will retry indefinitely.

### 8.3 Table Types

| Table | Meaning |
|-------|---------|
| `ATTLOG` | Attendance log — the actual punch records |
| `OPERLOG` | Operation log — device admin actions |
| `ATTPHOTO` | Attendance photo — face capture images |
| `USER` | User table — employee enrollment data |

For Phase 1, we only process `ATTLOG`.

### 8.4 Normalization

```php
// ZktecoIclockNormalizer
// Input: SN=ABC123&table=ATTLOG&Stamp=2026-12-09 08:03:15
// Output: NormalizedPunch { deviceSerial: 'ABC123', timestamp: Carbon, ... }

// The actual punch data (user_id, verification mode) comes from
// a follow-up data retrieval, not the initial cdata POST.
// ZKTeco's cdata is a notification — the SaaS must then call back
// to the device to get the actual records. This is handled by
// the device's built-in data push or the local sync agent.
```

**Important:** ZKTeco's `cdata` endpoint is a *notification* that new data exists, not the data itself. The actual attendance records must be retrieved via:
1. The device's built-in data push (if configured)
2. The local sync agent polling `attlog`
3. A callback to the device's HTTP API (if enabled)

For Phase 1, the **local sync agent** handles the actual data retrieval. The `cdata` endpoint serves as a real-time trigger to wake up the agent.

---

## 9. Hikvision Integration Strategy

### 9.1 Two-Tier Approach

Nigerian installers standardly use **ISUP 5.0 (EHome)** over TCP port 7660 for multi-branch Hikvision deployments. However, ISAPI HTTP webhooks are much simpler to integrate into a standard Laravel backend.

| Tier | Protocol | Models | Integration Effort |
|------|----------|--------|-------------------|
| **Tier 1 (Phase 1)** | ISAPI HTTP Listening | DS-K1T331W, DS-K1T804AMF (models with HTTP Listening menu) | Low — standard REST endpoint |
| **Tier 2 (Phase 2)** | ISUP 5.0 Gateway | DS-K1A802AMF (entry-level, ISUP-only) | High — requires ISUP TCP listener microservice |

### 9.2 Tier 1: ISAPI HTTP Webhooks (Phase 1)

Hikvision devices with HTTP Listening can be configured to POST JSON events to a webhook URL:

```json
POST /api/devices/hikvision/events
Content-Type: application/json

{
  "eventType": "AccessControllerEvent",
  "accessControllerEvent": {
    "deviceSerial": "DS-K1T331W20200101ABC",
    "employeeNo": "10042",
    "cardNo": "",
    "eventTime": "2026-12-09T08:03:15+01:00",
    "eventType": "fingerPrintComparePass",
    "doorNo": 1,
    "inOut": "in"
  }
}
```

### 9.2 Event Types

| Hikvision Event | Maps To |
|-----------------|---------|
| `fingerPrintComparePass` | `clock_in` / `clock_out` (biometric) |
| `faceComparePass` | `clock_in` / `clock_out` (face) |
| `cardAndFingerPrintPass` | `clock_in` / `clock_out` (multi-factor) |
| `cardPass` | `clock_in` / `clock_out` (card) |

### 9.3 Normalization

```php
// HikvisionIsapiNormalizer
// Maps Hikvision event → NormalizedPunch
// employeeNo → device_user_id → employee_id (via mapping table)
// eventTime → timestamp
// eventType → clock_in / clock_out (based on inOut field or alternating logic)
```

---

## 10. DES Integration Strategy

DES20 and DES30 are **white-label OEM terminals** sold in Nigeria. They bundle "free SDK and free software" on CD/download rather than offering public cloud developer documentation. There is no official public REST API to integrate against.

### 10.1 Approach: Treat as ZKTeco-Compatible

Most white-label terminals in this tier run on **ZKTeco-compatible firmware** (supporting TCP port 4370 or ADMS `/iclock/cdata` push) or use a proprietary C#/.NET/C++ DLL SDK.

**Phase 1 Strategy:**
1. Default DES units to the **local sync agent** (same as ZKTeco fallback)
2. Test whether the device responds to `pyzk` / `node-zklib` on TCP port 4370
3. Test whether the device supports ZKTeco ADMS push (`/iclock/cdata`)
4. If ZKTeco-compatible: treat identically to ZKTeco devices — reuse `ZktecoIclockNormalizer`
5. If proprietary SDK only: document as "requires local agent with vendor DLL"

**No separate DES normalizer needed** — if the device speaks ZKTeco protocol, the existing normalizer handles it. If it doesn't, the local agent abstracts the difference.

---

## 11. Files to Create/Modify

### New Files

| File | Purpose |
|------|---------|
| `Database/Migrations/2026_12_09_000001_create_third_party_devices_table.php` | Third-party device registry |
| `Database/Migrations/2026_12_09_000002_create_device_company_assignments_table.php` | Device-to-company many-to-many pivot (within one database) |
| `Database/Migrations/2026_12_09_000003_create_third_party_device_employee_mappings_table.php` | Employee-to-device mapping |
| `Database/Migrations/2026_12_09_000004_create_unassigned_punches_table.php` | Quarantine for unmapped PINs |
| `Models/ThirdPartyDevice.php` | Eloquent model |
| `Models/DeviceCompanyAssignment.php` | Pivot model (device ↔ company with PIN ranges) |
| `Models/ThirdPartyDeviceEmployeeMapping.php` | Pivot model (device ↔ employee) |
| `Models/UnassignedPunch.php` | Quarantined punch model |
| `Services/DeviceIngestionService.php` | Core ingestion logic |
| `Services/Device/Normalizers/NormalizedPunch.php` | DTO for normalized punch data |
| `Services/Device/Normalizers/ZktecoIclockNormalizer.php` | ZKTeco protocol parser |
| `Services/Device/Normalizers/HikvisionIsapiNormalizer.php` | Hikvision protocol parser |
| `Services/Device/Normalizers/DesCloudNormalizer.php` | DES protocol parser |
| `Http/Controllers/DeviceIngestionController.php` | Ingestion endpoints |
| `Data/third_party_device.php` | Data table config |
| `Resources/views/third-party-devices.blade.php` | Management UI |
| `Config/permissions.php` (update) | Add `view_third_party_device` etc. |

### Modified Files

| File | Change |
|------|--------|
| [`Config/navigation.php`](app/Modules/Attendance/Config/navigation.php) | Add `third_party_device` to `devices` context |
| [`Routes/web.php`](app/Modules/Attendance/Routes/web.php) | Add device ingestion routes |
| [`Database/Seeders/HrRoleSeeder.php`](app/Modules/Hr/Database/Seeders/HrRoleSeeder.php) | Add new permissions to `hr_manager`, `hr_officer` |

### New Repository (Separate)

| Repo | Purpose |
|------|---------|
| `widelyhr-device-agent` | Local sync agent (Node.js) for offline/legacy devices |

---

## 12. Recommended Execution Order

### Phase 1: Direct Push (MVP) — Zero Middleware

| Step | Description | Dependencies |
|------|-------------|-------------|
| 1 | Create `third_party_devices` migration + model | None |
| 2 | Create `device_company_assignments` migration + model | Step 1 |
| 3 | Create `third_party_device_employee_mappings` migration + model | Steps 1-2 |
| 4 | Create `unassigned_punches` migration + model | Step 1 |
| 5 | Create `DeviceIngestionService` + `NormalizedPunch` DTO | Steps 1-4 |
| 6 | Create protocol normalizers (ZKTeco ADMS, Hikvision ISAPI) | Step 5 |
| 7 | Create `DeviceIngestionController` + routes | Steps 5-6 |
| 8 | Purchase test devices (ZKTeco K40 + Hikvision DS-K1T331W) | Budget approval |
| 9 | Integration testing — configure real devices to push to SaaS | Steps 7-8 |
| 10 | Setup card template + client onboarding guide | Step 9 |

### Phase 2: Management UI

| Step | Description | Dependencies |
|------|-------------|-------------|
| 11 | Create data config + blade view for device management | Phase 1 |
| 12 | Unassigned punches queue UI (badge, assign, resolve) | Phase 1 |
| 13 | Update navigation + permissions | Steps 11-12 |

### Phase 3: Bridges (On-Demand)

| Step | Description | Dependencies |
|------|-------------|-------------|
| 14 | Build local sync agent — Windows `.exe` + Docker (separate repo) | Phase 1 API |
| 15 | Deploy Hikvision Device Gateway middleware on VM | Phase 1 API |

### Phase 4: Advanced (Future)

| Step | Description | Dependencies |
|------|-------------|-------------|
| 16 | Two-way sync (SaaS → device enroll/deactivate) | Phases 1-3 |
| 17 | Device health monitoring dashboard | Phase 2 |
| 18 | Multi-branch map + utilization reports | Phase 2 |

---

## 13. Key Design Decisions

| Decision | Rationale |
|----------|-----------|
| **Separate `third_party_devices` table** (not extend `kiosk_devices`) | KioskDevice is tightly coupled to the Android kiosk app (activation codes, face match thresholds, kiosk mode). Third-party devices have fundamentally different attributes (protocol, firmware, device_serial). |
| **Push-first, not poll-first** | Nigerian offices have dynamic IPs and NAT. Push avoids firewall configuration at every client site. |
| **Local agent as fallback, not primary** | The agent adds deployment complexity (install software on client PC). Only needed for older devices without ADMS/ISAPI. |
| **Reuse `ClockEvent` with `method='biometric'`** | The existing model, table, unique constraint, and `ProcessAttendanceJob` pipeline are battle-tested. No need to create a parallel events table. |
| **Employee mapping via pivot table** | Device User IDs are device-specific (employee 10042 on Device A ≠ employee 10042 on Device B). A pivot table handles this cleanly. |
| **Multi-company via many-to-many** | Nigerian co-working spaces and holding companies share devices across legal entities within the same client workspace. `device_company_assignments` with PIN range partitioning prevents cross-company PIN collisions. Database-level isolation (subdomain → separate DB) ensures Client A's devices never affect Client B. |
| **Node.js for local agent** | `node-zklib` is the most maintained ZKTeco library. Single binary packaging via `pkg` for easy distribution. |
| **DES treated as ZKTeco-compatible** | White-label OEM devices typically run ZKTeco firmware. Test first; no separate normalizer unless proven incompatible. |

---

## 14. Resolved Design Decisions

| # | Question | Decision |
|---|----------|----------|
| 1 | **DES API?** | No public API exists. Treat DES as ZKTeco-compatible; test with local agent. If proprietary SDK only, document as "agent required." |
| 2 | **Hikvision ISUP vs ISAPI?** | ISAPI HTTP webhooks first (Phase 1). ISUP gateway microservice later (Phase 2) for entry-level DS-K1A models. |
| 3 | **Who configures the device?** | HR admin registers serial in SaaS → SaaS generates printable setup card → installer/IT configures device using card → live heartbeat badge confirms connection. |
| 4 | **Multi-company devices?** | Yes — many-to-many via `device_company_assignments` with PIN range partitioning per company. This is Level 2 (within one database). Level 1 isolation (subdomain → separate DB) is never crossed. |
| 5 | **Face template sync?** | Deferred to Phase 4. Enrollment is always on-device for Phase 1–3. |

## 15. Resolved — All Questions Answered

| # | Question | Final Decision |
|---|----------|---------------|
| 1 | **Hikvision ISUP Gateway?** | Deploy Hikvision's free Device Gateway middleware on a dedicated VM. It converts ISUP binary TCP → HTTP/JSON webhooks. No per-device licensing fee. Replaceable later if scale demands. |
| 2 | **Local Agent Distribution?** | Primary: Single-file Windows `.exe` with silent Windows Service installer (compiled Go/Rust/Python). Simple GUI with two fields: Tenant API Token + Device IP (with auto-scan). Secondary: Docker image for Linux-server enterprises. |
| 3 | **Device Testing?** | Budget ~₦250k–400k for 2 physical units: 1× ZKTeco K40/MB160 + 1× Hikvision DS-K1T331W/DS-K1A802AMF. Skip DES20 — test against a client's unit remotely since most share ZKTeco protocol. |
| 4 | **Employee PIN Assignment?** | Hybrid model: (a) Auto-assign next available PIN on employee creation, (b) Allow manual override + CSV bulk import for legacy devices, (c) "Unassigned Punches" quarantine queue — unknown PINs are stored, not dropped, so admin can retroactively assign and credit all past punches. |

## 16. New Feature: Unassigned Punches Queue

When a device sends a punch for a PIN that doesn't map to any employee in the `third_party_device_employee_mappings` table, the system:

1. **Does NOT drop the punch** — stores it in an `unassigned_punches` table
2. **Shows a badge** in the HR dashboard: "⚠️ 12 unassigned punches"
3. **Admin clicks "Assign"** → selects the employee → all past and future punches for that PIN are credited
4. **Auto-resolves** if the mapping is later created (background job reconciles)

### New Migration: `unassigned_punches`

```php
Schema::create('unassigned_punches', function (Blueprint $table) {
    $table->id();
    $table->foreignId('third_party_device_id')->constrained()->cascadeOnDelete();
    $table->string('device_user_pin');       // The unmapped PIN from the device
    $table->string('employee_number')->nullable(); // If device sends employee_number
    $table->string('event_type');            // clock_in / clock_out
    $table->datetime('timestamp');
    $table->string('method')->default('biometric');
    $table->decimal('latitude', 10, 8)->nullable();
    $table->decimal('longitude', 11, 8)->nullable();
    $table->string('raw_payload')->nullable(); // Original device payload for debugging
    $table->string('status')->default('pending'); // pending, assigned, ignored
    $table->foreignId('assigned_employee_id')->nullable()->constrained('employees');
    $table->timestamp('assigned_at')->nullable();
    $table->timestamps();

    $table->index(['third_party_device_id', 'device_user_pin']);
    $table->index('status');
});
```

When a mapping is created/updated, a background job reconciles: all `unassigned_punches` with matching `(device_id, device_user_pin)` are converted to `ClockEvent` records and the `ProcessAttendanceJob` is dispatched.

---

## Appendix A: ZKTeco ADMS Wire Protocol (Phase 1 Reference)

### A.1 Device Handshake (GET)

Before sending logs, the device checks in:

```
GET /iclock/cdata?SN=BWXP221960123&options=all&pushver=2.4.1 HTTP/1.1
Host: client-a.my-domain.com
```

**Required Server Response** (200 OK, `Content-Type: text/plain`):

```
GET OPTION FROM: BWXP221960123
ATTLOGStamp=None
OPERLOGStamp=9999
ErrorDelay=30
Delay=10
TransTimes=00:00;14:05
TransInterval=1
TransFlag=1111000000
TimeZone=1
Realtime=1
Encrypt=None
```

`TimeZone=1` = UTC+1 (West Africa Time / Nigeria).

### A.2 Attendance Punch Push (POST)

```
POST /iclock/cdata?SN=BWXP221960123&table=ATTLOG&Stamp=9999 HTTP/1.1
Host: client-a.my-domain.com
Content-Type: text/plain

1004	2026-12-09 08:14:22	0	1	0	0	0
1005	2026-12-09 08:15:03	0	15	0	0	0
```

**Field Breakdown** (tab-separated `\t`, one punch per line `\n`):

| Col | Field | Example | Meaning |
|-----|-------|---------|---------|
| 1 | PIN | `1004` | Employee's device User ID |
| 2 | Timestamp | `2026-12-09 08:14:22` | Local device datetime (`YYYY-MM-DD HH:mm:ss`) |
| 3 | Status | `0` | `0`=Check-In, `1`=Check-Out, `2`=Break-Out, `3`=Break-In, `4`=OT-In, `5`=OT-Out |
| 4 | Verify | `1` / `15` | `1`=Fingerprint, `3`=Password, `4`=RFID Card, `15`=Face |
| 5 | WorkCode | `0` | Job code (0 if unused) |
| 6–7 | Reserved | `0` | Hardware flags |

**Required Server Response** (200 OK, `Content-Type: text/plain`):

```
OK
```

⚠️ **Critical:** Return plain text `OK` — NOT JSON, NOT empty body. If you return JSON or an empty response, the ZKTeco device assumes the upload failed and will retry the same punches indefinitely.

### A.3 ZKTeco Status → Internal Event Mapping

```php
// In ZktecoIclockNormalizer
$statusMap = [
    0 => 'clock_in',
    1 => 'clock_out',
    2 => 'break_start',
    3 => 'break_end',
    4 => 'overtime_in',
    5 => 'overtime_out',
];

$verifyMap = [
    1  => 'fingerprint',
    3  => 'pin',
    4  => 'card',
    15 => 'face',
];
```

---

## Appendix B: Hikvision ISAPI HTTP Listening Wire Protocol (Phase 1 Reference)

### B.1 Event Push (POST multipart/form-data)

```
POST /api/devices/hikvision/events HTTP/1.1
Host: client-a.my-domain.com
Content-Type: multipart/form-data; boundary=----WebKitFormBoundary7MA4YWxkTrZu0gW

------WebKitFormBoundary7MA4YWxkTrZu0gW
Content-Disposition: form-data; name="AccessControllerEvent"
Content-Type: application/json

{
  "ipAddress": "192.168.1.64",
  "portNo": 443,
  "protocol": "HTTPS",
  "macAddress": "bc:ad:28:11:44:90",
  "channelID": 1,
  "dateTime": "2026-12-09T08:14:22+01:00",
  "activePostCount": 1,
  "eventType": "AccessControllerEvent",
  "eventState": "active",
  "eventDescription": "Access Controller Event",
  "deviceID": "DS-K1T331W20250411AAWRJ12345678",
  "AccessControllerEvent": {
    "deviceName": "Head Office Reception",
    "majorEventType": 5,
    "subEventType": 75,
    "employeeNoString": "1004",
    "name": "Chinedu Okafor",
    "cardReaderNo": 1,
    "doorNo": 1,
    "currentVerifyMode": "faceOrFpOrCardOrPw",
    "serialNo": 4821,
    "userType": "normal",
    "attendanceStatus": "checkIn",
    "mask": "unknown"
  }
}
------WebKitFormBoundary7MA4YWxkTrZu0gW--
```

### B.2 Event Filtering (Critical)

Hikvision sends **all** events to the same URL — heartbeat, door sensor, tamper alarm, failed scans. Only record attendance when:

```php
// In HikvisionIsapiNormalizer
$majorEventType = $payload['AccessControllerEvent']['majorEventType'] ?? null;
$subEventType   = $payload['AccessControllerEvent']['subEventType'] ?? null;

// Must be Access Control Event (5)
if ($majorEventType !== 5) {
    return null; // Ignore — heartbeat, tamper, door sensor, etc.
}

// Must be a valid authentication success
$validSubTypes = [75 => 'face', 38 => 'fingerprint', 1 => 'card', 25 => 'pin'];
if (!isset($validSubTypes[$subEventType])) {
    return null; // Ignore — failed scan, unknown event
}

// Must have an employee number
$employeeNo = $payload['AccessControllerEvent']['employeeNoString'] ?? null;
if (empty($employeeNo)) {
    return null; // Ignore — no employee identified
}
```

### B.3 Device Serial Resolution

Some Hikvision firmware puts the serial in the JSON root (`deviceID`), others require it in the URL query string. **Safest approach:** instruct clients to append `?sn=DEVICE_SERIAL` to the HTTP Listening URL:

```
https://client-a.my-domain.com/api/devices/hikvision/events?sn=DS-K1T331W20250411AAWRJ12345678
```

The normalizer checks both:

```php
$deviceSerial = $request->query('sn')
    ?? $payload['deviceID']
    ?? $payload['AccessControllerEvent']['deviceID']
    ?? null;
```

### B.4 Hikvision attendanceStatus → Internal Event Mapping

```php
$attendanceMap = [
    'checkIn'     => 'clock_in',
    'checkOut'    => 'clock_out',
    'breakOut'    => 'break_start',
    'breakIn'     => 'break_end',
    'overtimeIn'  => 'overtime_in',
    'overtimeOut' => 'overtime_out',
    'undefined'   => null, // User didn't press a function key — ignore
];
```

### B.5 Required Server Response

Return standard HTTP 200 with JSON:

```json
{"status": "ok"}
```

---

## Appendix C: Normalizer Implementation Checklist

### ZKTeco (`ZktecoIclockNormalizer`)

- [ ] Accept GET (handshake) and POST (punch data) on same route
- [ ] Parse `SN` from query string for device identification
- [ ] GET: Return `GET OPTION FROM: {SN}\n...` with `TimeZone=1`
- [ ] POST: Parse `text/plain` body — split by `\n`, then by `\t`
- [ ] Map status codes (0–5) to internal event types
- [ ] Map verify codes (1,3,4,15) to method strings
- [ ] Resolve `(SN, PIN)` → `ThirdPartyDevice` + `Employee`
- [ ] Return `text/plain` response: `OK` (or `OK: {count}`)
- [ ] Idempotency: dedup by `(employee_id, event_type, timestamp)`

### Hikvision (`HikvisionIsapiNormalizer`)

- [ ] Accept `multipart/form-data` (primary) and `application/json` (fallback)
- [ ] Extract `AccessControllerEvent` part from multipart body
- [ ] Resolve device serial from `?sn=` query param OR `deviceID` in JSON
- [ ] Filter: `majorEventType === 5` AND `subEventType` in `{75, 38, 1, 25}`
- [ ] Skip events with empty `employeeNoString`
- [ ] Map `attendanceStatus` to internal event type
- [ ] Map `currentVerifyMode` / `subEventType` to method string
- [ ] Resolve `(device_serial, employeeNoString)` → `ThirdPartyDevice` + `Employee`
- [ ] Return `{"status": "ok"}`
- [ ] Idempotency: dedup by `(employee_id, event_type, timestamp)`
