# Session Plan — WidelyHR Clock App + Remaining Kiosk Tasks

## Instructions

You have two documents loaded:
1. **`docs/AI-HANDOFF.md`** — Full project context, achieved items, remaining tasks, pitfalls, commands
2. **`docs/android-clock-app-technical-spec.md`** — Technical spec for the employee phone clock app

### Phase 1: Build the Android Clock App (Employee Phone App)

Read `docs/android-clock-app-technical-spec.md` and build the **WidelyHR Clock** Android app following the spec. This is a **new app** (separate from the existing kiosk app). Create it at:

```
/Users/mac/Projects/LaravelProjects/hr-consuming-app/android-clock-app
```

**Key differences from the kiosk app:**
- **Personal phone app** (not a locked kiosk) — portrait mode, standard Android app
- **Login with email/password + QR code** (not activation code)
- **Biometric unlock** (fingerprint/face) via `BiometricPrompt`
- **No face recognition** — clock in/out via button tap with PIN/biometric confirmation
- **GPS via Play Services** `FusedLocationProviderClient` (not `LocationManager`)
- **Online-first** — no offline queue (phone has connectivity)
- **Break tracking** (start/end break buttons)
- **Today's timeline** from server API
- **DataStore** for preferences (not Room — simpler data model)
- **No camera required** (uses PIN + biometric instead of face)

**Build order (from spec):**
1. Project setup (Gradle, manifest, dependencies)
2. Retrofit API layer + auth (login, token storage)
3. Login screen + QR code scanner + biometric setup
4. Main clock screen (toggle button, GPS, break tracking)
5. Today's timeline
6. Settings screen
7. Company policy enforcement
8. **Phase 2**: Add WebView ESS tab (Section 11 of spec)

**Reuse from kiosk app where applicable:**
- `RetrofitClient` pattern (AuthInterceptor, HostHeaderInterceptor)
- `KioskApiService` — the clock event endpoints are the same
- Settings repository pattern (but use DataStore instead of SharedPreferences)
- UI theme/colors

### Phase 2: Complete Remaining Kiosk Tasks

After the clock app is built (or in parallel), complete these remaining items from AI-HANDOFF.md:

1. **Kiosk device management UI** in the web admin panel — CRUD for KioskDevice model
2. **Remote config push** — allow updating kiosk settings from the server (heartbeat response)
3. **Attendance reports** from kiosk data — dashboard widgets or report templates

### Pre-Code Checklist (from AI-HANDOFF.md)
- [ ] `php artisan serve --port=8000` is running
- [ ] `adb reverse tcp:8000 tcp:8000` is active
- [ ] Device connected (`adb devices`)
- [ ] Read relevant existing code before editing

### Post-Code Checklist
- [ ] Build: `cd android-clock-app && ANDROID_HOME=~/Library/Android/sdk JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home" ./gradlew assembleDebug`
- [ ] Install: `~/Library/Android/sdk/platform-tools/adb install -r app/build/outputs/apk/debug/app-debug.apk`
- [ ] Test on device
- [ ] Check `php artisan serve` terminal for API requests/errors