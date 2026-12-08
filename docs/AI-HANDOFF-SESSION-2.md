# AI Handoff — Session 2 (Kiosk Activation + Remote Config Troubleshooting)

> Paste this entire document into a new AI session to continue development.

---

## Project Overview

**WidelyHR** — HR management system with:
- **Laravel 11** backend with `QuickerFaster/UILibrary` package
- **Android Kiosk App** — face recognition clock-in/out (Kotlin + Compose + CameraX + ML Kit + Room + Hilt)
- **Android Clock App** — personal phone clock-in/out (Kotlin + Compose + Retrofit + DataStore + Hilt)

### Locations
| Component | Path |
|-----------|------|
| Laravel backend | `/Users/mac/Projects/LaravelProjects/hr-consuming-app` |
| Android Kiosk | `/Users/mac/Projects/LaravelProjects/hr-consuming-app/android-kiosk` |
| Android Clock App | `/Users/mac/Projects/LaravelProjects/hr-consuming-app/android-clock-app` |
| UI Library (package) | `/Users/mac/Projects/Libraries/ui-library` |

### Dev Environment
- **macOS Monterey**, PHP 8.4, Java via Android Studio JBR
- **Android SDK:** `~/Library/Android/sdk`
- **Device:** Physical Android via USB (adb)
- **Server:** `php artisan serve --port=8000` + `adb reverse tcp:8000 tcp:8000`
- **Kiosk Build:** `cd android-kiosk && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- **Clock Build:** `cd android-clock-app && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- **Web login:** `http://hr-consuming-app.test/login` | `employee@test.com` / `password`

---

## What's Been Achieved (Session 1)

### Clock App (Android)
- ✅ Full login flow (email/password + QR code scanner)
- ✅ Biometric unlock (fingerprint/face) via `BiometricPrompt`
- ✅ PIN setup + verification for clock actions
- ✅ Clock in/out with GPS via `FusedLocationProviderClient`
- ✅ Break tracking (start/end)
- ✅ Today's timeline from server API
- ✅ Settings screen (server URL, biometric toggle, PIN change, logout)
- ✅ WebView ESS tab with bottom navigation (Clock | ESS)
- ✅ Device binding (hard — one employee per device, 15-min cooldown removed)
- ✅ Profile picture with Glide + initials fallback
- ✅ Safe area insets (status bar + navigation bar)
- ✅ Error message parsing (JSON → human-readable)
- ✅ Logout preserves PIN/biometric settings

### Server (Laravel)
- ✅ Sanctum installed + `POST /api/auth/login` endpoint
- ✅ `GET /api/clock-app/timeline` endpoint
- ✅ `GET /api/clock-app/config` endpoint
- ✅ Device binding in `ClockAppController::login()` — checks `device_registrations` table
- ✅ `device_registrations` migration + model + admin UI
- ✅ Kiosk device management UI (`/attendance/kiosk-devices`) with drawers
- ✅ Kiosk QR code page with download/print/copy
- ✅ Kiosk device permissions created + assigned to `hr_manager` role
- ✅ Remote config push — heartbeat returns `config` object
- ✅ DB columns added: `face_match_threshold`, `sync_interval_minutes`, `kiosk_mode`
- ✅ Kiosk reports dashboard (`/attendance/dashboard-kiosk-reports`)
- ✅ `ClockEventController` accepts Sanctum tokens (phone app) + kiosk tokens

### Kiosk App (Android)
- ✅ Periodic heartbeat loop in `KioskViewModel` (fires immediately, then every 60s)
- ✅ Heartbeat applies `config` from server via `saveKioskConfig()`
- ✅ `SettingsViewModel` uses reactive `settingsRepository.settings.collect {}` (not `.first()`)
- ✅ Device status check before clock-in — blocks if not "active"
- ✅ Status-specific error messages (suspended/pending/decommissioned)
- ✅ `checkDeviceStatus()` is reactive (collects from StateFlow)

---

## ⚠️ CURRENT ISSUE TO TROUBLESHOOT

### Problem: Kiosk Activation Fails with Network Error

**Symptoms:**
1. First activation attempt → "Network error" on kiosk
2. Second attempt → "Activation code already used" (server processed first attempt successfully)
3. Server logs show `POST /api/kiosk/activate` succeeded (200/201)
4. But kiosk never received the response

**Root Cause Analysis:**
- The activation request reaches the server and succeeds
- The server marks `activation_code_used = true` and returns token + config
- The response doesn't reach the kiosk (network timeout via `adb reverse`)
- The kiosk retries with the same code → "already used"
- This is a **race condition** caused by unstable `adb reverse` over USB

**What's Been Tried:**
- Reset `adb reverse tcp:8000 tcp:8000` multiple times
- Reset activation code (`activation_code_used = false, status = 'pending'`)
- Rebuilt and reinstalled kiosk APK
- Issue persists intermittently

**Possible Causes to Investigate:**
1. `adb reverse` connection drops during activation (USB cable issue)
2. Kiosk HTTP client timeout too short for activation response
3. `php artisan serve` single-threaded — can't handle concurrent requests well
4. Employee sync (`GET /api/kiosk/employees`) takes 19-26 seconds — may timeout on kiosk
5. The `HostHeaderInterceptor` in `RetrofitClient` may interfere with activation response

**Files to Check:**
- `android-kiosk/app/src/main/java/com/widelyhr/kiosk/ui/admin/ActivationViewModel.kt` — activation logic
- `android-kiosk/app/src/main/java/com/widelyhr/kiosk/data/network/RetrofitClient.kt` — HTTP client config
- `app/Modules/Attendance/Http/Controllers/KioskController.php` — `activate()` method
- `app/Modules/Attendance/Models/KioskDevice.php` — model

---

## Key Files Reference

### Server (Laravel)
| File | Purpose |
|------|---------|
| `app/Modules/Attendance/Http/Controllers/KioskController.php` | Kiosk API (activate, heartbeat, employees, PIN) |
| `app/Modules/Attendance/Http/Controllers/ClockAppController.php` | Clock app API (login, config, timeline) |
| `app/Modules/Attendance/Http/Controllers/ClockEventController.php` | Clock event API (single + batch) |
| `app/Modules/Attendance/Models/KioskDevice.php` | Kiosk device model |
| `app/Modules/Attendance/Models/DeviceRegistration.php` | Device binding model |
| `app/Modules/Attendance/Routes/web.php` | All API + web routes |
| `app/Modules/Attendance/Data/kiosk_device.php` | Kiosk device DataTable config |
| `app/Modules/Attendance/Data/device_registration.php` | Device registration DataTable config |
| `app/Modules/Attendance/Config/navigation.php` | Sidebar navigation |
| `app/Models/User.php` | User model (HasApiTokens) |
| `database/migrations/2026_12_06_192700_create_device_registrations_table.php` | Device registrations |
| `database/migrations/2026_12_07_082900_add_config_columns_to_kiosk_devices.php` | Kiosk config columns |

### Android Kiosk
| File | Purpose |
|------|---------|
| `ui/admin/ActivationViewModel.kt` | Activation logic, QR scan, fresh Retrofit |
| `ui/admin/ActivationScreen.kt` | Activation UI + QR scanner |
| `ui/kiosk/KioskViewModel.kt` | Face recognition, PIN verify, clock events, **heartbeat loop** |
| `ui/kiosk/KioskScreen.kt` | Main kiosk UI (camera, overlays, PIN entry) |
| `ui/admin/SettingsViewModel.kt` | Settings + sync (**reactive collection**) |
| `ui/admin/SettingsScreen.kt` | Settings UI |
| `data/network/RetrofitClient.kt` | Retrofit singleton (AuthInterceptor, HostHeaderInterceptor) |
| `data/network/KioskApiService.kt` | API interface |
| `data/repository/SettingsRepository.kt` | SharedPreferences wrapper |
| `data/network/dto/HeartbeatRequest.kt` | Heartbeat DTOs (request + response + KioskConfig) |
| `data/network/dto/ActivateResponse.kt` | Activation response DTOs |

### Android Clock App
| File | Purpose |
|------|---------|
| `ui/clock/ClockViewModel.kt` | Clock in/out, GPS, PIN, break tracking |
| `ui/clock/ClockScreen.kt` | Main clock UI + PIN overlay |
| `ui/login/LoginViewModel.kt` | Login + biometric setup + PIN setup |
| `ui/login/LoginScreen.kt` | Login UI + biometric unlock screen |
| `ui/settings/SettingsScreen.kt` | Settings (reactive DataStore) |
| `ui/ess/EssScreen.kt` | WebView ESS tab |
| `ui/components/EmployeeAvatar.kt` | Profile picture (Glide + initials) |
| `data/repository/SettingsRepository.kt` | DataStore wrapper |
| `data/repository/AuthRepository.kt` | Login + device ID |
| `data/repository/ClockRepository.kt` | Clock events + policies + timeline |
| `data/network/RetrofitClient.kt` | Retrofit singleton (AuthInterceptor, HostHeaderInterceptor) |
| `util/BiometricHelper.kt` | BiometricPrompt wrapper |

---

## UI Library Philosophy (QuickerFaster/UILibrary)

### DataTable Config Pattern
Config files in `app/Modules/{Module}/Data/{resource}.php` define:
- `fieldDefinitions` — field metadata (type, validation, label)
- `fieldGroups` — which fields appear in which form sections
- `hiddenFields` — fields hidden from table/new/edit forms
- `moreActions` — custom action buttons (numeric keys: '0', '1', etc.)
- `simpleActions` — built-in actions: `['show', 'edit', 'delete']`
- `crudType` — `'drawers'` (modal) or `'pages'` (separate routes)

**Field types:** `string`, `password`, `select`, `datepicker`, `textarea`, `boolcheckbox`, `file`, `currency`, `livewire-searchable-select`, `checkbox`, `number`, `integer`, `datetimepicker`

**Important:** Fields MUST be in a `fieldGroup` to appear on forms. The `ModelConfigRepository` caches configs for 24 hours — call `->forget('key')` after changes.

### API Service Pattern (Android)
The `RetrofitClient` is a singleton. The Hilt-injected `KioskApiService` uses the URL from when the singleton was created. **Always build a fresh Retrofit instance** when the server URL changes (see `ActivationViewModel.activate()` for the pattern).

### HostHeaderInterceptor
When connecting via `localhost` (adb reverse), the interceptor rewrites the `Host` header to `hr-consuming-app.test` so Valet/Herd routes correctly. This applies to Retrofit requests only — NOT to Glide/Coil image loading.

---

## Pre-Code Checklist
- [ ] `php artisan serve --port=8000` is running
- [ ] `adb reverse tcp:8000 tcp:8000` is active (`adb reverse --list | grep 8000`)
- [ ] Device connected (`adb devices`)
- [ ] Read relevant existing code before editing
- [ ] For server config changes: clear model config cache after
  ```bash
  php artisan tinker --execute="app(\QuickerFaster\UILibrary\Services\Config\ModelConfigRepository::class)->forget('attendance.kiosk_device');"
  ```

## Post-Code Checklist
- [ ] Kiosk Build: `cd android-kiosk && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- [ ] Clock Build: `cd android-clock-app && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- [ ] Install: `~/Library/Android/sdk/platform-tools/adb install -r app/build/outputs/apk/debug/app-debug.apk`
- [ ] Test on device
- [ ] Check `php artisan serve` terminal for API requests/errors

---

## Quick Commands

```bash
# Build + Install Kiosk
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app/android-kiosk
ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug
~/Library/Android/sdk/platform-tools/adb install -r app/build/outputs/apk/debug/app-debug.apk

# Build + Install Clock App
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app/android-clock-app
ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug
~/Library/Android/sdk/platform-tools/adb install -r app/build/outputs/apk/debug/app-debug.apk

# Start dev server
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
php artisan serve --port=8000

# Port forward (run after USB reconnect)
~/Library/Android/sdk/platform-tools/adb reverse tcp:8000 tcp:8000

# Clear all caches
php artisan optimize:clear

# Clear model config cache
php artisan tinker --execute="app(\QuickerFaster\UILibrary\Services\Config\ModelConfigRepository::class)->forget('attendance.kiosk_device');"

# Reset activation code
php artisan tinker --execute="\App\Modules\Attendance\Models\KioskDevice::where('activation_code','MULTI-COMP-001')->update(['activation_code_used'=>false,'status'=>'pending','api_token'=>null,'device_id'=>null]);"

# Check device logs
~/Library/Android/sdk/platform-tools/adb logcat -d -s KioskViewModel:D | tail -20

# Test login API
curl -s -X POST http://localhost:8000/api/auth/login -H "Content-Type: application/json" -d '{"email":"employee1@test.com","password":"password"}'

# Test heartbeat API
curl -s -X POST http://localhost:8000/api/kiosk/heartbeat -H "Authorization: Bearer TOKEN" -H "Content-Type: application/json" -d '{"device_id":"test"}'
```

---

## Common Pitfalls & Fixes

| Issue | Fix |
|-------|-----|
| "Unable to resolve host" | `adb reverse tcp:8000 tcp:8000` (lost on USB reconnect) |
| "Failed to connect to localhost" | Server not running or adb reverse lost |
| Activation "network error" then "already used" | Reset code (see above), ensure stable USB |
| Config changes not appearing | Clear model config cache (see above) |
| Field not on form | Must be in a `fieldGroup` in the Data config |
| Old API URL used | Build fresh Retrofit, don't rely on Hilt singleton |
| `array_flip()` error on checkbox field | Add field to `hiddenFields.onTable` |
| Heartbeat not firing | KioskViewModel only active on kiosk screen; fires immediately then every 60s |
| Settings not updating from heartbeat | SettingsViewModel must use `.collect {}` not `.first()` |
| `adb` command not found in VS Code terminal | Use full path: `~/Library/Android/sdk/platform-tools/adb` |

---

## Test Accounts

| Email | Password | Employee | Profile Pic |
|-------|----------|----------|-------------|
| `employee@test.com` | `password` | EMPLOYEE-2026-00009 "Employee Number One" | ❌ |
| `employee1@test.com` | `password` | EMPLOYEE-2026-00008 "Aminu Mohammed" | ✅ |

---

## Access URLs
- Web Admin: `http://hr-consuming-app.test/login`
- Kiosk Devices: `/attendance/kiosk-devices`
- Device Registrations: `/attendance/device-registrations`
- Kiosk Reports: `/attendance/dashboard-kiosk-reports`
- Clock Events: `/attendance/clock-events`
