# AI Handoff Document — WidelyHR Kiosk App

> Paste this entire document into a new AI session to continue development.

---

## Project Overview

**Android Kiosk App** for clock-in/out using face recognition + PIN fallback.  
**Backend:** Laravel 11 with `QuickerFaster/UILibrary` package.  
**Android:** Kotlin + Jetpack Compose + CameraX + ML Kit + TFLite + Room + Hilt + Retrofit.

### Locations
| Component | Path |
|-----------|------|
| Laravel backend | `/Users/mac/Projects/LaravelProjects/hr-consuming-app` |
| Android app | `/Users/mac/Projects/LaravelProjects/hr-consuming-app/android-kiosk` |
| UI Library (package) | `/Users/mac/Projects/Libraries/ui-library` |

### Dev Environment
- **macOS Monterey**, PHP 8.4, Java via Android Studio JBR
- **Android SDK:** `~/Library/Android/sdk`
- **Device:** Physical Android via USB (adb)
- **Server:** `php artisan serve --port=8000` + `adb reverse tcp:8000 tcp:8000`
- **Build:** `./build-and-install.sh` (wrapper script in hr-consuming-app root)
- **Web login:** `http://hr-consuming-app.test/login` | `employee@test.com` / `password`

---

## What's Been Achieved ✅

### Core Infrastructure
- Mipmap launcher icons copied from StaffAttendance project
- Kotlin smart-cast fixes (ActivationScreen, AdminLoginScreen)
- Hilt DI fixes (`@ApplicationContext` for FaceEmbeddingExtractor)
- Database migrations (v1→v3) with `fallbackToDestructiveMigration()`
- Gradle wrapper generated for CLI builds (no Android Studio needed)
- VS Code build/install script at `build-and-install.sh`

### Activation Flow
- QR code scanner (CameraX + ML Kit Barcode Scanning)
- Server URL configurable (defaults to `http://localhost:8000` for dev)
- Multi-company support via `is_multi_company` flag
- User-friendly error messages (400→"Code already used", 422→"14 chars required", etc.)
- Fresh Retrofit instance per activation (bypasses Hilt singleton URL issue)

### Face Recognition
- TFLite model: `mobilefacenet.tflite` (was `mobilefacenet_quantized.tflite` — fixed)
- FloatArray→ByteArray conversion for SQLite storage
- Face enrollment with 3 captures + embedding averaging
- Enrollment indicator (green ✓) on employee list
- Match threshold slider in Settings (0.3–0.9)

### PIN System
- **PIN fallback on kiosk:** "Use PIN Instead" button when face fails
- **PIN setup during enrollment:** keypad overlay after face capture
- **Server endpoint:** `POST /api/kiosk/set-pin` (hashes with bcrypt)
- **Server endpoint:** `POST /api/kiosk/pin-verify` (validates against hash)
- **Web admin:** `kiosk_pin` field in Employee edit form (System Access section, password type)
- **Auto-hash mutator:** `setKioskPinAttribute()` on Employee model
- **Default PINs:** Last 4 digits of employee number (set for 2,609/5,109 employees)
- **Migration:** `2026_12_05_000001_add_kiosk_pin_to_employees.php`

### Employee Management
- 5,109 employees synced from server
- Search bar on enrollment list (filters by name, ID, department)
- Company name display in employee rows and clock-in confirmation
- Employee list refresh on navigate (LaunchedEffect)

### Clock Events
- Auto-toggle check-in/check-out (alternates based on last event)
- 3-second cooldown between recognitions
- Local storage + background sync via WorkManager
- Attendance Records page with search, filter (in/out), CSV export
- Recent Activity timeline on kiosk screen (shows employee name + time)

### Settings Page
- Server URL, Kiosk Mode, Auto Clock-Out, Face Match Threshold
- Sync Employees / Sync Clock Events buttons (fresh API service)
- Enroll Employee Faces button → Enrollment screen
- Attendance Records button → Records page
- Logout (returns to activation)

---

## What's Been Achieved (Session 2026-12-05/06) ✅

### High Priority — ALL COMPLETED
1. ✅ **Employee profile images** — Glide wired via `EmployeeAvatar` composable; server accessor added to Employee model; photos show in employee list, detail dialog, attendance records, and clock-in confirmation
2. ✅ **Sound effects** — 5 audio files from StaffAttendance project; `SoundManager` with `SoundPool`; toggle in Settings
3. ✅ **Date range filter** — native `DatePickerDialog` on Attendance Records; start/end date with clear button
4. ✅ **Refresh buttons** — replaced pull-to-refresh with explicit Refresh icon buttons in TopAppBar; loading spinners with 400ms minimum visibility
5. ✅ **Pagination** — DB-level (50/page) for attendance records; UI-level (50/page) for employee list; scroll-to-bottom detection with `snapshotFlow`

### Medium Priority — ALL COMPLETED
6. ✅ **Offline queue indicator** — orange "● N pending sync" badge above settings gear on kiosk screen
7. ✅ **Geofencing** — Android GPS capture via `LocationManager`; runtime permission request; local Haversine validation; server-side `GeofenceValidator` integration; on/off toggle in Settings; centered error overlay with sound
8. ✅ **Auto clock-out** — 8 PM daily check in clock loop; `performAutoClockOut()` iterates clocked-in employees; test button in Settings
9. ✅ **Idle screen / screen saver** — 60-second inactivity timer; `IdleScreenOverlay` with clock and branding; fades in/out
10. ✅ **Employee detail view** — ℹ️ info icon on each employee row; `EmployeeDetailDialog` with full info and "Enroll Face" action

### Additional Achievements
- ✅ **Sound toggle** in Settings (mute/unmute all sounds)
- ✅ **Clock event sync fixed** — 5 server-side bugs resolved (route method name, auth middleware, request format, response field name, validation)
- ✅ **ESS redirect fix** — `hr_manager` and other management roles no longer redirected to employee self-service views; config in `config/ess.php`
- ✅ **Timezone fix** — `SetUserTimezone` middleware + `ClockEvent` model accessor + UI Library field type timezone conversion; company timezone set to `Africa/Lagos`
- ✅ **Location data in employee sync** — `location_lat`, `location_lng`, `location_radius` added to server API and Android entity (DB v5)
- ✅ **User documentation** — `docs/user/kiosk/README.md`

### What Remains 🔜
11. Kiosk device management UI in admin panel
12. Remote config push (update settings from server)
13. Attendance reports from kiosk data
14. Face liveness detection (deferred — over-engineering for current stage)

---

## Key Files Reference

### Server (Laravel)
| File | Purpose |
|------|---------|
| `app/Modules/Attendance/Http/Controllers/KioskController.php` | Kiosk API (activation, employees, PIN, heartbeat) |
| `app/Modules/Attendance/Http/Controllers/ClockEventController.php` | Clock event API (single + batch sync, geofence validation) |
| `app/Modules/Attendance/Models/KioskDevice.php` | Device model (is_multi_company flag) |
| `app/Modules/Attendance/Routes/web.php` | API routes (clock events moved outside auth middleware) |
| `app/Modules/Hr/Models/Employee.php` | Employee model (kiosk_pin, profile_picture_url accessor) |
| `app/Modules/Hr/Http/Middleware/RedirectEssUsersFromAdminViews.php` | ESS redirect (hr_manager excluded) |
| `app/Modules/Attendance/Http/Middleware/SetUserTimezone.php` | Timezone middleware (3-tier cascade) |
| `app/Modules/Attendance/Services/GeofenceValidator.php` | Haversine distance + geofence check |
| `app/Modules/Attendance/Services/UserTimezone.php` | Timezone resolver (user→company→system) |
| `app/Modules/Attendance/Models/ClockEvent.php` | ClockEvent model (timezone-aware timestamp accessor) |
| `config/ess.php` | ESS management roles config |
| `bootstrap/app.php` | Middleware registration (SetUserTimezone) |

### Android
| File | Purpose |
|------|---------|
| `ui/admin/ActivationViewModel.kt` | Activation logic, QR scan, fresh Retrofit |
| `ui/admin/ActivationScreen.kt` | Activation UI + QR scanner |
| `ui/kiosk/KioskViewModel.kt` | Face recognition, PIN verify, clock events |
| `ui/kiosk/KioskScreen.kt` | Main kiosk UI (camera, overlays, PIN entry) |
| `ui/enrollment/EnrollmentViewModel.kt` | Face enrollment + PIN setup |
| `ui/enrollment/EnrollmentScreen.kt` | Enrollment UI (list, capture, PIN overlay) |
| `ui/admin/SettingsViewModel.kt` | Settings + sync (fresh API service) |
| `ui/admin/SettingsScreen.kt` | Settings UI |
| `ui/admin/AttendanceRecordsScreen.kt` | Attendance records page |
| `ui/admin/AttendanceRecordsViewModel.kt` | Records logic + CSV export |
| `data/network/RetrofitClient.kt` | Retrofit singleton (HostHeaderInterceptor) |
| `data/network/KioskApiService.kt` | API interface |
| `data/repository/EmployeeRepository.kt` | Employee sync + face embedding storage |
| `data/repository/ClockEventRepository.kt` | Clock event recording + sync |
| `data/repository/SettingsRepository.kt` | SharedPreferences wrapper |
| `data/local/AppDatabase.kt` | Room database (version 5) |
| `data/local/entity/Employee.kt` | Employee entity (companyId, companyName, faceEmbedding, locationLat/Lng/Radius) |
| `data/local/entity/ClockEvent.kt` | ClockEvent entity (employeeName, profilePictureUrl added) |
| `data/local/dao/EmployeeDao.kt` | Employee queries |
| `data/local/dao/ClockEventDao.kt` | Clock event queries (search, paginate, date range) |
| `data/local/Converters.kt` | FloatArray↔ByteArray TypeConverter |
| `domain/FaceRecognitionEngine.kt` | Face matching + enrollment |
| `domain/FaceEmbeddingExtractor.kt` | TFLite model inference |
| `ui/components/ConfirmationOverlay.kt` | Clock in/out confirmation + NotRecognized + PinEntryOverlay |
| `ui/components/ClockEventTimeline.kt` | Recent activity timeline |
| `ui/components/EmployeeAvatar.kt` | Circular avatar with Glide + initials fallback |
| `ui/components/IdleScreenOverlay.kt` | Idle screen / screen saver overlay |
| `util/SoundManager.kt` | SoundPool-based audio playback with mute toggle |
| `MainActivity.kt` | Navigation (Screen enum) |
| `di/AppModule.kt` | Hilt DI module |

---

## UI Library Philosophy (QuickerFaster/UILibrary)

### DataTable Config Pattern
Config files in `app/Modules/{Module}/Data/{resource}.php` define:
- `fieldDefinitions` — field metadata (type, validation, label)
- `fieldGroups` — which fields appear in which form sections
- `hiddenFields` — fields hidden from table/new/edit forms
- `moreActions` — custom action buttons

**Field types:** `string`, `password`, `select`, `datepicker`, `textarea`, `boolcheckbox`, `file`, `currency`, `livewire-searchable-select`, etc.

**Important:** Fields MUST be added to a `fieldGroup` to appear on forms. The `ModelConfigRepository` caches configs for 24 hours — call `->forget('key')` after changes.

### API Service Pattern (Android)
The `RetrofitClient` is a singleton. The Hilt-injected `KioskApiService` uses the URL from when the singleton was created. **Always build a fresh Retrofit instance** when the server URL changes (see `ActivationViewModel.activate()` for the pattern).

---

## Pre-Code Checklist
- [ ] `php artisan serve --port=8000` is running
- [ ] `adb reverse tcp:8000 tcp:8000` is active
- [ ] Device connected (`adb devices`)
- [ ] Read relevant existing code before editing
- [ ] For server config changes: clear model config cache after
  ```bash
  php artisan tinker --execute="app(\QuickerFaster\UILibrary\Services\Config\ModelConfigRepository::class)->forget('hr.employee');"
  ```

## Post-Code Checklist
- [ ] Build: `cd android-kiosk && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- [ ] Install: `~/Library/Android/sdk/platform-tools/adb install -r app/build/outputs/apk/debug/app-debug.apk`
- [ ] Or use: `./build-and-install.sh`
- [ ] Test the feature on device
- [ ] Check `php artisan serve` terminal for API requests/errors
- [ ] If server code changed, no restart needed (PHP auto-reloads)
- [ ] If Android code changed, rebuild + reinstall required

---

## Common Pitfalls & Fixes

| Issue | Fix |
|-------|-----|
| "Unable to resolve host" | `adb reverse tcp:8000 tcp:8000` (lost on USB reconnect) |
| "Failed to connect to localhost" | Server not running or adb reverse lost |
| Room schema mismatch crash | Bump `@Database(version = N)` in AppDatabase.kt |
| Config changes not appearing | Clear model config cache (see above) |
| Field not on form | Must be in a `fieldGroup` in the Data config |
| `is_active` column error (server) | Column doesn't exist in MySQL — removed from queries |
| `kiosk_pin` not saving | Must be in `$fillable` on Employee model |
| Old API URL used | Build fresh Retrofit, don't rely on Hilt singleton |
| TFLite model not loading | Check filename matches `assets/` directory |
| FloatArray SQLite error | Convert to ByteArray before Room DAO call |
| Clock events not syncing to server | 5 things to check: (1) route method name matches controller, (2) routes not behind `auth` middleware, (3) `detailed_results` mapped in DTO, (4) `employee_id` nullable in validation, (5) request format accepted as `{"events":[...]}` |
| Profile pictures not showing | (1) Server: `Employee` model needs `getProfilePictureUrlAttribute()` accessor reading from `EmployeeProfile.photo`. (2) Android: re-sync employees after server fix. (3) Glide with `AndroidView` for Compose. |
| Sync button spinner blinks | Add `delay(400)` after DB query for minimum spinner visibility |
| Face detection during PIN entry | Use `@Volatile var faceDetectionPaused` flag; check in `onFaceDetected()` before processing |
| Stale coroutine state overwrites | Use `detectionGeneration` counter; discard results where `generation != myGeneration` |
| UI Library field type timezone | `renderTable()` and `renderDetail()` should convert UTC→app timezone with `$value->copy()->setTimezone(config('app.timezone'))` |
| `adb` command not found in VS Code terminal | Use full path: `~/Library/Android/sdk/platform-tools/adb` |

---

## Quick Commands

```bash
# Build + Install
./build-and-install.sh

# Start dev server
php artisan serve --port=8000

# Port forward (run after USB reconnect)
~/Library/Android/sdk/platform-tools/adb reverse tcp:8000 tcp:8000

# Clear all caches
php artisan optimize:clear

# Clear model config cache
php artisan tinker --execute="app(\QuickerFaster\UILibrary\Services\Config\ModelConfigRepository::class)->forget('hr.employee');"

# Reset activation code
php artisan tinker --execute="\App\Modules\Attendance\Models\KioskDevice::where('activation_code','CODE')->update(['activation_code_used'=>false,'status'=>'pending','api_token'=>null,'device_id'=>null]);"

# Check employee PIN
php artisan tinker --execute="\$e=\App\Modules\Hr\Models\Employee::where('employee_number','EMPLOYEE-2026-00008')->first(); echo password_verify('1234',\$e->kiosk_pin)?'MATCH':'NO MATCH';"

# Set employee PIN directly
php artisan tinker --execute="\App\Modules\Hr\Models\Employee::where('employee_number','EMPLOYEE-2026-00008')->update(['kiosk_pin'=>bcrypt('5678')]);"

# Check employee profile picture URL
php artisan tinker --execute="\$e=\App\Modules\Hr\Models\Employee::where('employee_number','EMPLOYEE-2026-00008')->first(); echo \$e->profile_picture_url ?? 'NULL';"

# Set company timezone
php artisan tinker --execute="\App\Modules\Hr\Models\Company::find(2)->update(['timezone'=>'Africa/Lagos']);"

# Test geofence endpoint directly
curl -s -X POST http://localhost:8000/api/clock-events -H "Authorization: Bearer TOKEN" -H "Content-Type: application/json" -d '{"employee_number":"EMP1264","event_type":"check-in","timestamp":1700000000000,"latitude":11.889,"longitude":8.498}'

# Run queue worker (process attendance jobs)
php artisan queue:work --once

# Check device logs
~/Library/Android/sdk/platform-tools/adb logcat -d -s KioskViewModel:D ClockEventRepo:D | tail -20
```

---

## Documentation References

| Document | Path |
|----------|------|
| AI Handoff (this file) | `docs/AI-HANDOFF.md` |
| Kiosk User Guide | `docs/user/kiosk/README.md` |
| Android Clock App Spec | `docs/android-clock-app-technical-spec.md` |
| Android Kiosk Technical Spec | `docs/android-kiosk-technical-spec.md` |
| ESS Config | `config/ess.php` |
| UI Library Field Types | `/Users/mac/Projects/Libraries/ui-library/src/Components/FieldTypes/` |
