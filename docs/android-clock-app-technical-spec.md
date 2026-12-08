# WidelyHR Clock — Personal Phone App Technical Specification

> **Target Device**: Employee personal phone, Android 10+ (API 29)
> **Language**: Kotlin
> **UI Framework**: Jetpack Compose
> **Architecture**: MVVM + Retrofit + DataStore
> **Primary API**: `POST /api/clock-events` + `GET /api/clock-app/config`

---

## 1. Project Setup

### build.gradle (app-level)

```groovy
plugins {
    id 'com.android.application'
    id 'org.jetbrains.kotlin.android'
    id 'com.google.dagger.hilt.android'
    id 'com.google.devtools.ksp'
}

android {
    namespace 'com.widelyhr.clock'
    compileSdk 35
    defaultConfig {
        applicationId "com.widelyhr.clock"
        minSdk 29                      // Android 10+ (BiometricPrompt requires API 28+)
        targetSdk 35
        versionCode 1
        versionName "1.0.0"
    }
    buildFeatures { compose true }
    composeOptions { kotlinCompilerExtensionVersion = "1.5.15" }
}

dependencies {
    // Compose
    implementation "androidx.compose.ui:ui:1.6.8"
    implementation "androidx.compose.material3:material3:1.2.1"
    implementation "androidx.compose.ui:ui-tooling-preview:1.6.8"
    implementation "androidx.lifecycle:lifecycle-viewmodel-compose:2.7.0"
    implementation "androidx.navigation:navigation-compose:2.7.7"

    // Retrofit
    implementation "com.squareup.retrofit2:retrofit:2.9.0"
    implementation "com.squareup.retrofit2:converter-gson:2.9.0"
    implementation "com.squareup.okhttp3:logging-interceptor:4.12.0"

    // Biometric
    implementation "androidx.biometric:biometric:1.2.0"

    // DataStore
    implementation "androidx.datastore:datastore-preferences:1.0.0"

    // Security (EncryptedSharedPreferences)
    implementation "androidx.security:security-crypto:1.1.0"

    // Hilt DI
    implementation "com.google.dagger:hilt-android:2.50"
    ksp "com.google.dagger:hilt-compiler:2.50"

    // Coroutines
    implementation "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.7.3"

    // Play Services Location
    implementation "com.google.android.gms:play-services-location:21.0.1"
}
```

### AndroidManifest.xml

```xml
<manifest>
    <uses-permission android:name="android.permission.INTERNET" />
    <uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
    <uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
    <uses-permission android:name="android.permission.USE_BIOMETRIC" />
    <uses-permission android:name="android.permission.POST_NOTIFICATIONS" />

    <application android:name=".ClockApplication"
        android:allowBackup="false"
        android:theme="@style/Theme.WidelyHR"
        android:networkSecurityConfig="@xml/network_security_config">

        <activity android:name=".MainActivity"
            android:exported="true"
            android:screenOrientation="portrait">
            <intent-filter>
                <action android:name="android.intent.action.MAIN" />
                <category android:name="android.intent.category.LAUNCHER" />
            </intent-filter>
        </activity>
    </application>
</manifest>
```

---

## 2. Authentication

### Login Flow

```
1. App opens → Login screen
2. Employee can set up in two ways:

   Option A: Scan QR Code (recommended)
   - Admin provides QR code (from System Module or email)
   - Employee taps "Scan QR Code" → camera opens
   - QR contains: widelyhr://setup?url=agriwatts.widelyhr.com
   - Server URL auto-filled → skip to step 3

   Option B: Manual Entry
   - Employee enters Server URL (e.g., agriwatts.widelyhr.com)
   - App remembers URL for future launches (DataStore)

3. Employee enters Employee Number + Password (QuickHR web password)
4. App calls POST /api/auth/login → server returns Bearer token + employee info
5. Token stored in EncryptedSharedPreferences
6. Employee sets up biometric unlock (fingerprint/face)
7. App enters main clock screen
```

> **Note**: The Server URL is stored after first successful login. The employee never types it again unless they go to Settings → Change Server. The QR code approach eliminates typing entirely.

### Subsequent Launches

```
1. App opens → Biometric prompt (fingerprint/face)
2. On success → main clock screen (no re-login)
3. On failure → fallback to PIN (4-digit, set during first login)
4. Token expired → redirect to login screen
```

### Token Refresh

```kotlin
// OkHttp Authenticator
class TokenAuthenticator(
    private val settingsRepository: SettingsRepository,
    private val authApi: AuthApiService
) : Authenticator {
    override fun authenticate(route: Route?, response: Response): Request? {
        // Token expired → redirect to login (no password stored)
        // Employee must re-authenticate
        return null // Forces 401 → login screen
    }
}
```

> **Note**: Unlike the kiosk, the phone app does NOT auto-refresh tokens. The employee must re-login when the token expires. This is acceptable because the employee has their phone with them.

---

## 3. Data Models

### AppSettings (DataStore)

```kotlin
data class AppSettings(
    val baseUrl: String = "",
    val authToken: String = "",              // EncryptedSharedPreferences
    val employeeId: String = "",
    val employeeNumber: String = "",
    val employeeName: String = "",
    val pinCode: String = "",                // Hashed 4-digit PIN
    val biometricEnabled: Boolean = false,
    val lastClockStatus: String = "clocked_out", // "clocked_in" | "clocked_out"
    val lastClockTime: Long = 0
)
```

### Company Policies (from API, cached)

```kotlin
data class ClockPolicies(
    val gpsRequired: Boolean = true,
    val geofenceEnabled: Boolean = false,
    val geofenceRadiusMeters: Int = 100,
    val allowedClockMethods: List<String> = listOf("pin"),
    val clockWindowMinutes: Int = 30,
    val minAppVersion: String = "1.0.0",
    val breakTrackingEnabled: Boolean = false,
    val photoCaptureEnabled: Boolean = false,
    val sessionTimeoutHours: Int = 12
)
```

---

## 4. API Contracts

### Login

```
POST /api/auth/login
Content-Type: application/json
Body: { "email": "emp-001@company.com", "password": "..." }
Response: {
  "token": "bearer-token",
  "employee": {
    "id": 42,
    "employee_number": "EMP-001",
    "first_name": "John",
    "last_name": "Doe",
    "display_name": "John D."
  }
}
```

### Clock Event (same as kiosk)

```
POST /api/clock-events
Authorization: Bearer {token}
Body: {
  "employee_id": "uuid-or-int",
  "employee_number": "EMP-001",
  "event_type": "check-in",
  "timestamp": 1701648000000,
  "device_id": "android-uuid",
  "device_name": "Samsung Galaxy S24",
  "location_name": null,
  "timezone": "Africa/Lagos",
  "latitude": 6.5244,
  "longitude": 3.3792
}
```

### Company Policies

```
GET /api/clock-app/config
Authorization: Bearer {token}
Response: { "gps_required": true, "geofence_enabled": false, ... }
```

### Today's Timeline

```
GET /api/clock-app/timeline?date=2026-12-03
Authorization: Bearer {token}
Response: {
  "date": "2026-12-03",
  "events": [
    { "event_type": "clock_in", "timestamp": "2026-12-03T08:00:00Z", "method": "pin" },
    { "event_type": "break_start", "timestamp": "2026-12-03T12:00:00Z" },
    { "event_type": "break_end", "timestamp": "2026-12-03T12:30:00Z" },
    { "event_type": "clock_out", "timestamp": "2026-12-03T17:00:00Z", "method": "pin" }
  ],
  "total_hours": "8.5",
  "status": "present"
}
```

---

## 5. Screen Designs

### 5.1 Login Screen

```
┌─────────────────────────────────┐
│                                 │
│        🏢 WidelyHR Clock       │
│                                 │
│   ┌─────────────────────────┐  │
│   │ Server URL              │  │
│   │ https://agriwatts.wid...│  │
│   └─────────────────────────┘  │
│   ┌─────────────────────────┐  │
│   │ Employee Number         │  │
│   │ EMP-001                 │  │
│   └─────────────────────────┘  │
│   ┌─────────────────────────┐  │
│   │ Password                │  │
│   │ [••••••••]              │  │
│   └─────────────────────────┘  │
│                                 │
│   [ Login ]                    │
│                                 │
│   Forgot password? Contact HR  │
└─────────────────────────────────┘
```

### 5.2 Biometric Setup (after first login)

```
┌─────────────────────────────────┐
│                                 │
│        🔐 Quick Unlock         │
│                                 │
│   Use your fingerprint or      │
│   face to unlock the app       │
│   without typing your password │
│                                 │
│   [ Enable Biometric ]         │
│   [ Skip ]                     │
└─────────────────────────────────┘
```

### 5.3 Main Clock Screen

```
┌─────────────────────────────────┐
│  👤 John D.          ⚙️        │
│  EMP-001                        │
│                                 │
│      ┌───────────────────┐     │
│      │                   │     │
│      │   🟢 CLOCKED IN   │     │
│      │   Since 8:00 AM   │     │
│      │   (6h 30m today)  │     │
│      │                   │     │
│      └───────────────────┘     │
│                                 │
│   ┌─────────────────────────┐  │
│   │  ☕ Start Break         │  │
│   └─────────────────────────┘  │
│   ┌─────────────────────────┐  │
│   │  🔴 Clock Out           │  │
│   └─────────────────────────┘  │
│                                 │
│   ─── Today's Timeline ───     │
│   🟢 8:00 AM  Clocked In      │
│   ☕ 12:00 PM Break Start     │
│   ☕ 12:30 PM Break End       │
│   ⏳ Currently working...     │
│                                 │
│   📍 GPS: Within office area   │
└─────────────────────────────────┘
```

**States**:
- **Clocked Out**: Green "Clock In" button, "Not clocked in" status
- **Clocked In**: Red "Clock Out" button, elapsed time counter, break button
- **On Break**: Yellow "End Break" button, break duration counter
- **Loading**: Spinner while recording event
- **Error**: Red banner with error message
- **GPS Disabled**: Warning "Enable GPS for clock-in"

### 5.4 Settings Screen

```
┌─────────────────────────────────┐
│  ⚙️ Settings                    │
│                                 │
│  Server URL                     │
│  ┌─────────────────────────┐   │
│  │ https://agriwatts.widely│   │
│  └─────────────────────────┘   │
│                                 │
│  ─── Security ───               │
│  ☑️ Biometric Unlock            │
│  Change PIN                     │
│                                 │
│  ─── About ───                  │
│  Version 1.0.0                 │
│  Logged in as: John D.         │
│                                 │
│  [ Logout ]                    │
└─────────────────────────────────┘
```

---

## 6. Clock-In/Out Flow

### Clock In

```kotlin
fun clockIn() {
    // 1. Check GPS if required by policy
    if (policies.gpsRequired && !hasGpsLocation()) {
        showError("Please enable GPS to clock in")
        return
    }

    // 2. Get current location
    val location = getCurrentLocation()

    // 3. Call API
    val result = api.uploadEvent(ClockEventRequest(
        employeeNumber = settings.employeeNumber,
        eventType = "check-in",
        timestamp = System.currentTimeMillis(),
        latitude = location?.latitude,
        longitude = location?.longitude,
        deviceId = deviceId,
        deviceName = deviceName,
        timezone = TimeZone.getDefault().id
    ))

    // 4. Update UI
    if (result.isSuccess) {
        settings.lastClockStatus = "clocked_in"
        settings.lastClockTime = System.currentTimeMillis()
        showConfirmation("Clocked in at ${formatTime(now)}")
        refreshTimeline()
    }
}
```

### GPS Handling

- GPS is captured at the moment of clock-in only (not tracked continuously)
- If GPS is disabled and policy requires it, show a dialog: "GPS is required by your company. Enable GPS?"
- If GPS is unavailable (indoor, poor signal), allow clock-in with a warning logged
- Location accuracy is sent to the server (for audit)

---

## 7. File Structure

```
com.widelyhr.clock/
├── ClockApplication.kt
├── MainActivity.kt
│
├── data/
│   ├── network/
│   │   ├── ClockApiService.kt       // Retrofit interface
│   │   ├── AuthApiService.kt
│   │   ├── RetrofitClient.kt
│   │   └── dto/
│   │       ├── LoginRequest.kt
│   │       ├── LoginResponse.kt
│   │       ├── ClockEventRequest.kt
│   │       ├── TimelineResponse.kt
│   │       └── PoliciesResponse.kt
│   ├── repository/
│   │   ├── AuthRepository.kt
│   │   ├── ClockRepository.kt
│   │   └── SettingsRepository.kt
│   └── model/
│       ├── AppSettings.kt
│       └── ClockPolicies.kt
│
├── ui/
│   ├── theme/
│   │   └── Theme.kt
│   ├── login/
│   │   ├── LoginScreen.kt
│   │   └── LoginViewModel.kt
│   ├── clock/
│   │   ├── ClockScreen.kt
│   │   └── ClockViewModel.kt
│   ├── settings/
│   │   ├── SettingsScreen.kt
│   │   └── SettingsViewModel.kt
│   └── components/
│       ├── ClockButton.kt           // Large toggle button
│       ├── TimelineItem.kt          // Single timeline row
│       └── GpsStatusBadge.kt        // GPS status indicator
│
└── di/
    └── AppModule.kt                 // Hilt: Retrofit, DataStore
```

---

## 8. Error Handling

| Scenario | Behavior |
|----------|----------|
| No internet | Show "No connection" banner. Clock-in button disabled. |
| Token expired (401) | Redirect to login screen. |
| GPS required but disabled | Dialog: "Enable GPS?" → opens location settings. |
| Server error (500) | "Something went wrong. Please try again." + retry button. |
| Duplicate clock event | "You already clocked in at [time]." |
| App version too old | "Please update the app to continue." → opens Play Store. |
| Biometric not available | Fall back to PIN entry. |

---

## 9. Competitor Comparison

| Feature | Deputy | Homebase | Our App |
|---------|:---:|:---:|:---:|
| One-tap clock in/out | ✅ | ✅ | ✅ |
| GPS capture | ✅ | ✅ | ✅ |
| Biometric unlock | ❌ | ❌ | ✅ (exceeds) |
| Today's timeline | ✅ | ✅ | ✅ |
| Break tracking | ✅ | ✅ | ✅ |
| Schedule view | ✅ | ✅ | ❌ (Phase 2) |
| Offline support | ❌ | ❌ | ❌ (online-first) |
| Multi-language | ✅ | ❌ | ✅ (exceeds) |
| Company policy enforcement | ❌ | ❌ | ✅ (exceeds) |

---

## 10. What's NOT in This App (by Design)

| Feature | Reason |
|---------|--------|
| Face recognition | Kiosk app handles this. Phone uses PIN + biometric unlock. |
| Offline queue | Online-first. Phone has connectivity 99% of the time. |
| Employee enrollment | Done via web dashboard or kiosk. |
| Schedule management | Phase 2. MVP focuses on clock-in/out only. |
| Team view (manager) | Phase 2. |

---

## AI Agent Build Instructions

When prompting an AI agent to build this app, provide this spec and say:

> "Build the WidelyHR Clock Android app following this spec exactly. Use Kotlin, Jetpack Compose, Retrofit, Hilt, DataStore, and BiometricPrompt. Target API 29+. Implement in this order: (1) Retrofit API layer + auth, (2) Login screen + biometric setup, (3) Main clock screen with toggle button + GPS, (4) Today's timeline, (5) Settings screen, (6) Break tracking, (7) Company policy enforcement. Each step should compile and run before moving to the next."

---

## 11. Architecture Recommendation: Native Clock + WebView ESS

### Assessment

This spec defines a **dedicated clock-in/out app** — it excels at quick clock actions with biometric unlock and GPS. However, employees also need full self-service access to leave requests, payslips, attendance history, profile management, and documents.

### Recommendation: Hybrid App (Native + WebView)

```
┌──────────────────────────────────────────┐
│         WidelyHR Employee App            │
│                                          │
│  ┌────────────┐  ┌────────────────────┐  │
│  │ Clock Tab  │  │   ESS Tab (WebView)│  │
│  │ (Native)   │  │                    │  │
│  │            │  │  ┌────────────────┐ │  │
│  │ 🟢 Clock   │  │  │ hr-consuming-  │ │  │
│  │    In/Out  │  │  │ app.test/hr/   │ │  │
│  │            │  │  │ my-portal      │ │  │
│  │ ☕ Break   │  │  │                │ │  │
│  │            │  │  │ Full web ESS   │ │  │
│  │ 📍 GPS     │  │  │ (leave, pays,  │ │  │
│  │            │  │  │  attendance,   │ │  │
│  │ 🔐 Bio     │  │  │  profile...)   │ │  │
│  └────────────┘  │  └────────────────┘ │  │
│                  └────────────────────┘  │
└──────────────────────────────────────────┘
```

### Why This Approach

| Feature | Native Clock | WebView ESS |
|---------|-------------|-------------|
| Clock in/out speed | Instant | Page load |
| Offline support | Yes (with queue) | No |
| Biometric unlock | Yes | No |
| GPS accuracy | High precision | Browser only |
| Leave requests | No | Full |
| Payslips | No | Full |
| Attendance history | No | Full |
| Profile management | No | Full |
| Dev effort | Medium | Low (wrap existing) |

### Implementation Phases

**Phase 1: Native Clock App (this spec)**
- Login with QR code / manual entry
- Biometric unlock (fingerprint/face)
- Clock in/out with GPS + geofence
- Break tracking (start/end)
- Today's timeline
- Settings (server URL, biometric, PIN, logout)
- Delivers: Fast, reliable clock-in/out with offline queue

**Phase 2: Add WebView ESS Tab**
- Add bottom navigation with 2 tabs: Clock | ESS
- ESS tab loads {baseUrl}/hr/my-portal in a WebView
- Share auth token via JavaScript interface for auto-authentication
- Handle back navigation within WebView
- Delivers: Full self-service (leave, payslips, attendance, profile)

**Phase 3: Native-ify Key ESS Features (Optional)**
- Gradually replace WebView pages with native screens:
  - Leave requests (apply, view status)
  - Payslips (view, download)
  - Attendance calendar
- Delivers: Better UX for high-frequency actions

### Industry Precedent

This hybrid approach is used by SeamlessHR (native clock + WebView ESS), ZenHR (native dashboard + WebView modules), and BambooHR (native clock + WebView admin).

### Token Sharing (WebView Auth)

```kotlin
// Pass auth token to WebView so user doesn't re-login
webView.settings.javaScriptEnabled = true
webView.addJavascriptInterface(object {
    @JavascriptInterface
    fun getAuthToken(): String = settingsRepository.getAuthToken()
}, "WidelyHR")

// Inject token into localStorage before page loads
webView.webViewClient = object : WebViewClient() {
    override fun onPageFinished(view: WebView, url: String) {
        view.evaluateJavascript("""
            localStorage.setItem('auth_token', '${token}');
        """.trimIndent(), null)
    }
}
```
