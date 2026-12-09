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

## What's Been Achieved (Session 2)

### Activation Fixes
- ✅ **Idempotent activation** — same `device_id` retrying with used code returns existing token instead of "already used"
- ✅ **Retry with exponential backoff** — 3 attempts (1s, 2s, 4s) on network errors
- ✅ **URL scheme normalization** — auto-prepends `https://` if missing (prevents OkHttp crash)
- ✅ **Network security config** — added staging/production domains for cleartext/SSL
- ✅ **60s timeouts** — increased from 30s for activation requests

### Server Config Fixes
- ✅ **Dynamic config values** — `activate()` and `checkActivation()` now use device's actual DB values instead of hardcoded defaults
- ✅ **Heartbeat `allowed_clock_methods`** — fixed JSON string vs array mismatch
- ✅ **Default `allowed_clock_methods`** — changed from `['face']` to `['face', 'pin']` when null/empty
- ✅ **Kiosk permissions** — added `view/create/edit/delete_kiosk_device` and `device_registration` to `hr_manager` and `hr_officer` roles

### Kiosk App (Android)
- ✅ **`allowedClockMethods` enforcement** — camera hidden when face disabled, PIN auto-shown
- ✅ **`NotRecognizedOverlay`** — "Use PIN" button hidden when PIN not allowed
- ✅ **Hint text** — adapts to available clock methods
- ✅ **Client-side defaults** — `allowedClockMethods` defaults to `["face", "pin"]`
- ✅ **Activation UX** — server URL field hidden until "Enter Manually" tapped
- ✅ **QR scan feedback** — spinner with status text during processing
- ✅ **Buttons hidden during processing** — prevents accidental double-taps

### Clock App (Android)
- ✅ **Device ID fix** — `getDeviceId()` now returns UUID instead of server URL
- ✅ **QR parser** — extracts base URL from any HTTPS link (strips path/query)
- ✅ **URL normalization** — auto-prepends `https://` on save and read
- ✅ **Network security config** — staging + production domains added
- ✅ **cPanel ready** — all localhost references are no-ops for production

### Server
- ✅ **Kiosk QR page** — now encodes full URL (`https://server/activate?code=...`) instead of just code
- ✅ **QR uses request host** — `request()->getSchemeAndHttpHost()` instead of `config('app.url')`
- ✅ **`allowed_clock_methods` hidden** — removed from kiosk device form until heartbeat delivery works

### Deployment
- ✅ **Staging server** — `https://agriwatts-demo.quickerfaster.com` with cPanel auto-deploy
- ✅ **`.cpanel.yml`** — set to `staging` environment
- ✅ **`worker.sh`** — staging path active
- ✅ **`.gitignore`** — Android build artifacts excluded (730MB saved)
- ✅ **Git push** — clean commits without APK files

### Known Limitations
- ⚠️ **`allowedClockMethods` heartbeat delivery** — server config changes for allowed clock methods don't reliably reach the kiosk via heartbeat (other fields like `face_match_threshold` and `require_geofence` work correctly)
- ⚠️ **Field hidden from UI** — `allowed_clock_methods` hidden from kiosk device form until heartbeat delivery is fixed
- ⚠️ **Clock app default URL** — starts empty (user must enter or scan QR)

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
- [ ] Device connected (`adb devices`)
- [ ] Read relevant existing code before editing
- [ ] For server config changes: trigger cPanel deploy + clear model config cache
- [ ] Staging server: `https://agriwatts-demo.quickerfaster.com`

## Post-Code Checklist
- [ ] Kiosk Build: `cd android-kiosk && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- [ ] Clock Build: `cd android-clock-app && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- [ ] Install: `~/Library/Android/sdk/platform-tools/adb install -r app/build/outputs/apk/debug/app-debug.apk`
- [ ] Test on device against staging server
- [ ] Commit and push: `git add -A && git commit -m "..." && git push`
- [ ] Trigger cPanel deploy if server files changed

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

# Clear app data (if stored URL is corrupted)
~/Library/Android/sdk/platform-tools/adb shell pm clear com.widelyhr.kiosk
~/Library/Android/sdk/platform-tools/adb shell pm clear com.widelyhr.clock

# Force stop app
~/Library/Android/sdk/platform-tools/adb shell am force-stop com.widelyhr.kiosk

# Check device logs
~/Library/Android/sdk/platform-tools/adb logcat -d | grep -E "KioskVM|ActivationVM" | tail -20

# Test staging API
curl -s https://agriwatts-demo.quickerfaster.com/api/kiosk/heartbeat -X POST -H "Content-Type: application/json" -d '{}'

# Git commit + push
cd /Users/mac/Projects/LaravelProjects/hr-consuming-app
git add -A && git commit -m "message" && git push
```

---

## Common Pitfalls & Fixes

| Issue | Fix |
|-------|-----|
| "Unable to resolve host" | `adb reverse tcp:8000 tcp:8000` (lost on USB reconnect) |
| "Failed to connect to localhost" | Server not running or adb reverse lost |
| Activation "network error" then "already used" | Server is now idempotent — same device retry returns existing token |
| Config changes not appearing | Clear model config cache (see above) |
| Field not on form | Must be in a `fieldGroup` in the Data config |
| Old API URL used | Build fresh Retrofit, don't rely on Hilt singleton |
| `array_flip()` error on checkbox field | Add field to `hiddenFields.onTable` |
| Heartbeat not firing | KioskViewModel only active on kiosk screen; fires immediately then every 60s |
| Settings not updating from heartbeat | SettingsViewModel must use `.collect {}` not `.first()` |
| `adb` command not found in VS Code terminal | Use full path: `~/Library/Android/sdk/platform-tools/adb` |
| URL without `http://` crashes OkHttp | Auto-prepend `https://` in `saveBaseUrl()` and `RetrofitClient` |
| Android blocks cleartext to LAN IP | Add IP to `network_security_config.xml` cleartext domains |
| `allowed_clock_methods` not updating via heartbeat | Server sends as JSON string instead of array — use `is_string() ? json_decode() :` pattern |
| Git push blocked by large APK files | Added `android-*/app/build/` and `*.apk` to `.gitignore` |

---

## Test Accounts (Staging Server)

| Email | Password | Role |
|-------|----------|------|
| `admin@example.com` | `password` | Super Admin |
| `admin@test.com` | `password` | Admin |
| `company.admin@example.com` | `password` | Company Admin |
| `superadmin@quickerfaster.com` | `ChangeMe@12345` | Super Admin |
| `gmadmin@agriwatts.ng` | `Test@12345` | Company Admin |

> Note: `employee@test.com` / `employee1@test.com` were local-only accounts. The staging server has 5,000 seeded employees but they don't have user accounts. Create employees with user accounts via the admin panel.

---

## Access URLs
- **Staging:** `https://agriwatts-demo.quickerfaster.com/login`
- **Production:** `https://agriwatts.quickerfaster.com/login` (when ready)
- **Final:** `https://widelyhr.com` (when domain is ready)
- Kiosk Devices: `/attendance/kiosk-devices`
- Device Registrations: `/attendance/device-registrations`
- Kiosk Reports: `/attendance/dashboard-kiosk-reports`
- Clock Events: `/attendance/clock-events`
