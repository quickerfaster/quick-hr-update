# WidelyHR Kiosk — Android App Technical Specification

> **Target Device**: Wall-mounted tablet, Android 8.1+ (API 26)
> **Language**: Kotlin
> **UI Framework**: Jetpack Compose
> **Architecture**: MVVM + Repository + Room + Retrofit
> **Primary API**: `POST /api/clock-events` + `POST /api/clock-events/batch`

---

## 1. Project Setup

### build.gradle (app-level)

```groovy
plugins {
    id 'com.android.application'
    id 'org.jetbrains.kotlin.android'
    id 'com.google.devtools.ksp'              // Room annotation processing
    id 'com.google.dagger.hilt.android'        // DI
}

android {
    namespace 'com.widelyhr.kiosk'
    compileSdk 35
    defaultConfig {
        applicationId "com.widelyhr.kiosk"
        minSdk 26                      // Android 8.1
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

    // Room
    implementation "androidx.room:room-runtime:2.6.1"
    ksp "androidx.room:room-compiler:2.6.1"
    implementation "androidx.room:room-ktx:2.6.1"

    // Retrofit
    implementation "com.squareup.retrofit2:retrofit:2.9.0"
    implementation "com.squareup.retrofit2:converter-gson:2.9.0"
    implementation "com.squareup.okhttp3:logging-interceptor:4.12.0"

    // CameraX
    implementation "androidx.camera:camera-core:1.3.1"
    implementation "androidx.camera:camera-camera2:1.3.1"
    implementation "androidx.camera:camera-lifecycle:1.3.1"
    implementation "androidx.camera:camera-view:1.3.1"

    // ML Kit Face Detection
    implementation "com.google.mlkit:face-detection:16.1.6"

    // TFLite (quantized model, 3MB)
    implementation "org.tensorflow:tensorflow-lite:2.14.0"
    implementation "org.tensorflow:tensorflow-lite-support:0.4.4"

    // WorkManager (offline sync)
    implementation "androidx.work:work-runtime-ktx:2.9.0"

    // Hilt DI
    implementation "com.google.dagger:hilt-android:2.50"
    ksp "com.google.dagger:hilt-compiler:2.50"
    implementation "androidx.hilt:hilt-work:1.1.0"

    // Coroutines
    implementation "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.7.3"

    // Preferences
    implementation "androidx.datastore:datastore-preferences:1.0.0"

    // Glide (employee photos)
    implementation "com.github.bumptech.glide:glide:4.16.0"
}
```

### AndroidManifest.xml

```xml
<manifest>
    <uses-permission android:name="android.permission.CAMERA" />
    <uses-permission android:name="android.permission.INTERNET" />
    <uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />
    <uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
    <uses-permission android:name="android.permission.FOREGROUND_SERVICE" />
    <uses-permission android:name="android.permission.FOREGROUND_SERVICE_DATA_SYNC" />
    <uses-permission android:name="android.permission.RECEIVE_BOOT_COMPLETED" />

    <uses-feature android:name="android.hardware.camera.any" android:required="true" />

    <application android:name=".KioskApplication"
        android:allowBackup="false"
        android:theme="@style/Theme.WidelyHR"
        android:networkSecurityConfig="@xml/network_security_config">

        <activity android:name=".MainActivity"
            android:exported="true"
            android:screenOrientation="portrait"
            android:launchMode="singleTask"
            android:showWhenLocked="true"
            android:turnScreenOn="true">
            <intent-filter>
                <action android:name="android.intent.action.MAIN" />
                <category android:name="android.intent.category.LAUNCHER" />
                <category android:name="android.intent.category.HOME" />
                <category android:name="android.intent.category.DEFAULT" />
            </intent-filter>
        </activity>

        <!-- Auto-start on boot -->
        <receiver android:name=".receivers.BootReceiver"
            android:exported="true">
            <intent-filter>
                <action android:name="android.intent.action.BOOT_COMPLETED" />
            </intent-filter>
        </receiver>

        <service android:name=".sync.SyncWorker"
            android:exported="false"
            android:foregroundServiceType="dataSync" />
    </application>
</manifest>
```

### network_security_config.xml

```xml
<?xml version="1.0" encoding="utf-8"?>
<network-security-config>
    <!-- Allow cleartext for local dev -->
    <domain-config cleartextTrafficPermitted="true">
        <domain includeSubdomains="true">10.0.2.2</domain>   <!-- Android emulator -->
        <domain includeSubdomains="true">localhost</domain>
    </domain-config>
    <!-- Production: pin to your domain -->
    <domain-config>
        <domain includeSubdomains="true">widelyhr.com</domain>
        <trust-anchors>
            <certificates src="system" />
        </trust-anchors>
    </domain-config>
</network-security-config>
```

---

## 1a. Authentication Architecture

### Principle: No Credentials on Device

The kiosk is a shared device. **No password hashes, no BCrypt, no default credentials** are stored locally. Authentication uses a server-issued Bearer token.

### Initial Setup Flow (Activation Code)

```
1. WidelyHR admin generates activation code in System Module → Devices
2. Code is shared with client admin (email, SMS, or dashboard)
3. Client admin opens the kiosk app for the first time
4. App shows "Setup" screen with fields:
   - Server URL (e.g., https://agriwatts.widelyhr.com)
   - Activation Code (XXXX-XXXX-XXXX)
5. App calls POST /api/kiosk/activate with code + device info
6. Server validates:
   - Code is valid and unused
   - Code belongs to the matching server URL's company
7. Server returns: Bearer token, company_id, company_name, kiosk_config
8. Token stored in EncryptedSharedPreferences
9. Admin sets a 4-6 digit device PIN (for future admin access)
10. App downloads employees (GET /api/kiosk/employees)
11. App enters kiosk mode (face recognition clock-in screen)
```

> **Note**: This replaces the earlier email/password approach. No admin credentials are ever entered on the device. The activation code is generated server-side and is one-time use.

### Daily Kiosk Operation (No Login)

```
1. Device boots → app auto-starts (launcher activity or device policy)
2. App checks: Bearer token exists? → Yes → enter kiosk mode immediately
3. No login screen. Camera preview + face recognition is the default state.
4. Employees walk up → face recognized → clocked in/out → 3-second confirmation
5. Admin access: long-press settings gear → enter device PIN → Settings screen
```

### Admin Access Flow

```
1. Long-press settings gear icon (or tap 5 times)
2. Enter the 4-6 digit device PIN
3. On success → Settings screen (server URL, sync, enrollment, logout)
4. All admin API calls use the stored Bearer token
5. "Logout" clears the token + PIN → returns to setup screen
```

### Token Refresh

```kotlin
// OkHttp Authenticator for automatic token refresh
class TokenAuthenticator(
    private val settingsRepository: SettingsRepository,
    private val authApi: AuthApiService
) : Authenticator {
    override fun authenticate(route: Route?, response: Response): Request? {
        if (responseCount(response) >= 2) return null  // Already retried

        val newToken = runBlocking {
            val email = settingsRepository.adminEmail
            val password = settingsRepository.adminPassword  // Only stored for refresh
            val result = authApi.login(email, password)
            if (result.isSuccessful) {
                val token = result.body()?.token
                settingsRepository.saveToken(token!!)
                token
            } else null
        } ?: return null

        return response.request.newBuilder()
            .header("Authorization", "Bearer $newToken")
            .build()
    }
}
```

### What's NOT Stored on Device

| Data | Stored? | Reason |
|------|:---:|--------|
| Bearer token | ✅ Yes | EncryptedSharedPreferences |
| Device PIN | ✅ Yes | EncryptedSharedPreferences (hashed) |
| Admin email | ✅ Yes | For token refresh only |
| Admin password | ⚠️ Encrypted only | For token refresh (auto-refresh) or ❌ not stored (re-login) |
| Employee passwords | ❌ No | Never synced — server authenticates, device doesn't |
| BCrypt hashes | ❌ No | No local password verification |
| Default credentials | ❌ No | No `admin`/`admin123` backdoor |

### Recommendation: Don't Store Admin Password

Even encrypted, storing the admin password for token refresh is risky on a shared device. Better approach:

- Token expires → Admin must re-enter password (PIN-protected settings screen)
- This means the admin visits the device periodically (e.g., monthly) to refresh
- Acceptable trade-off for a kiosk that runs 24/7

---

## 2. Data Models — Room Entities

### Employee

```kotlin
@Entity(
    tableName = "employees",
    indices = [
        Index(value = ["employee_number"], unique = true),
        Index(value = ["server_id"], unique = true)
    ]
)
data class Employee(
    @PrimaryKey(autoGenerate = true) val id: Long = 0,

    @ColumnInfo(name = "server_id") val serverId: String,          // UUID from server
    @ColumnInfo(name = "employee_number") val employeeNumber: String,
    @ColumnInfo(name = "first_name") val firstName: String,
    @ColumnInfo(name = "last_name") val lastName: String,
    @ColumnInfo(name = "display_name") val displayName: String?,
    @ColumnInfo(name = "department") val department: String?,
    @ColumnInfo(name = "profile_picture_url") val profilePictureUrl: String?,

    // Face embedding (float array stored as blob via TypeConverter)
    @ColumnInfo(name = "face_embedding", typeAffinity = ColumnInfo.BLOB)
    val faceEmbedding: FloatArray? = null,

    @ColumnInfo(name = "face_enrolled_at") val faceEnrolledAt: Long? = null,
    @ColumnInfo(name = "is_active") val isActive: Boolean = true,
    @ColumnInfo(name = "synced_at") val syncedAt: Long = System.currentTimeMillis()
)
```

### ClockEvent

```kotlin
@Entity(
    tableName = "clock_events",
    indices = [
        Index(value = ["employee_id"]),
        Index(value = ["sync_status"]),
        Index(value = ["timestamp"])
    ]
)
data class ClockEvent(
    @PrimaryKey(autoGenerate = true) val id: Long = 0,

    @ColumnInfo(name = "employee_id") val employeeId: Long,         // FK to Employee.id
    @ColumnInfo(name = "employee_number") val employeeNumber: String,
    @ColumnInfo(name = "event_type") val eventType: String,         // "check-in" | "check-out"
    @ColumnInfo(name = "timestamp") val timestamp: Long,            // epoch millis

    // Device info
    @ColumnInfo(name = "device_id") val deviceId: String,
    @ColumnInfo(name = "device_name") val deviceName: String,

    // GPS (decimal degrees — sent directly to API, no conversion needed)
    @ColumnInfo(name = "latitude") val latitude: Double?,
    @ColumnInfo(name = "longitude") val longitude: Double?,
    @ColumnInfo(name = "location_name") val locationName: String?,

    // Timezone
    @ColumnInfo(name = "timezone") val timezone: String = TimeZone.getDefault().id,

    // Sync (device-side only — not sent to server)
    @ColumnInfo(name = "sync_status") val syncStatus: String = "pending",  // pending | syncing | synced | failed
    @ColumnInfo(name = "sync_attempts") val syncAttempts: Int = 0,
    @ColumnInfo(name = "notes") val notes: String? = null,

    @ColumnInfo(name = "created_at") val createdAt: Long = System.currentTimeMillis()
) {
    /** Derived: attendance date from timestamp (not stored in Room). */
    val attendanceDate: String
        get() {
            val fmt = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault())
            return fmt.format(Date(timestamp))
        }
}
```

> **Note**: `attendanceDate` is a computed property (derived from `timestamp`), not a stored column. `sync_status` and `sync_attempts` are device-side only — they are NOT sent to the server API. The server has its own `sync_status` column (always `'synced'` for API-submitted events). GPS coordinates are sent as decimal degrees (e.g., `6.5244`) — the server stores them directly without conversion (the old microdegree round-trip has been removed).

### AppSettings (DataStore, not Room)

```kotlin
data class AppSettings(
    // Auth
    val baseUrl: String = "https://kiosk.widelyhr.com",
    val authToken: String = "",              // Bearer token (EncryptedSharedPreferences)
    val authTokenExpiry: Long = 0,           // Token expiry timestamp
    val companyId: String = "",              // Company scope for API calls
    val devicePinHash: String = "",          // Hashed PIN for admin access
    val adminEmail: String = "",             // For token refresh

    // Kiosk
    val kioskMode: Boolean = true,           // Screen pinning enabled
    val isSetupComplete: Boolean = false,    // Initial setup done?

    // Sync
    val syncIntervalMinutes: Int = 15,
    val lastEmployeeSync: Long = 0,

    // Face
    val faceMatchThreshold: Float = 0.65f,
    val autoClockOutEnabled: Boolean = false,
    val faceEnrollmentGracePeriodMinutes: Int = 30
)
```

> **Note**: `authToken` and `devicePinHash` use `EncryptedSharedPreferences` from `androidx.security.crypto`. Other settings use regular DataStore. The admin password is **never stored** — token refresh requires re-entering the password.

### Auth Endpoints

#### Login (Initial Setup)

```
POST /api/auth/login
Content-Type: application/json
Body: { "email": "admin@company.com", "password": "..." }
Response: {
  "token": "bearer-token-here",
  "expires_at": "2026-12-10T00:00:00Z",
  "company_id": "uuid-456",
  "company_name": "Acme Corp"
}
```

#### Download Employees (for this company)

```
GET /api/kiosk/employees
Authorization: Bearer {token}
Response: { "employees": [ ... ] }
```

---

## 3. API Contracts

### Base URL

Configurable via Settings screen. Default: `https://kiosk.widelyhr.com`

### Authentication

All requests use Bearer token from QuickHR login:

```
Authorization: Bearer {token}
```

The token is obtained once during initial setup (admin enters credentials on the device).

### Endpoints

#### Download Employees

```
GET /api/kiosk/employees
Response: {
  "employees": [
    {
      "id": "uuid-123",
      "employee_number": "EMP-001",
      "first_name": "John",
      "last_name": "Doe",
      "display_name": "John D.",
      "department": "Engineering",
      "profile_picture_url": "https://...",
      "is_active": true
    }
  ]
}
```

#### Upload Single Clock Event

```
POST /api/clock-events
Content-Type: application/json
Body: {
  "employee_id": "uuid-123",           // optional — server resolves from employee_number
  "employee_number": "EMP-001",       // required — primary identifier
  "event_type": "check-in",           // required — "check-in" | "check-out"
  "timestamp": 1701648000000,         // required — epoch milliseconds
  "device_id": "KIOSK-001",           // optional — device identifier
  "device_name": "Main Entrance Tablet", // optional
  "location_name": "Head Office",     // optional
  "timezone": "Africa/Lagos",         // optional — device timezone
  "notes": "Working late",            // optional — stored server-side
  "latitude": 6.5244,                 // optional — decimal degrees (not microdegrees)
  "longitude": 3.3792                 // optional — decimal degrees
}
Response: {
  "success": true,
  "message": "Clock event recorded",
  "data": { "event_id": 42, "status": "created" }
}
```

#### Upload Batch Clock Events

```
POST /api/clock-events/batch
Content-Type: application/json
Body: { "events": [ { ... }, { ... } ] }
Response: {
  "success": true,
  "results": [
    { "status": "created", "event_id": 42, "employee_number": "EMP-001" },
    { "status": "duplicate", "message": "Duplicate", ... }
  ]
}
```

---

## 4. Screen Designs

### 4.1 Kiosk Home Screen (Clock-In)

```
┌─────────────────────────────────┐
│                                 │
│      📅 Mon, Dec 3, 2026       │
│      🕐 8:45 AM                │
│                                 │
│    ┌─────────────────────┐     │
│    │                     │     │
│    │   😊 Camera Preview │     │
│    │                     │     │
│    │  [Face guide oval]  │     │
│    │                     │     │
│    └─────────────────────┘     │
│                                 │
│   "Walk up and look at the     │
│    camera to clock in/out"     │
│                                 │
│   ┌─────────────────────────┐  │
│   │  RECENT ACTIVITY        │  │
│   │  🟢 John D.  8:00 AM   │  │
│   │  🔴 Sarah K. 5:00 PM   │  │
│   │  🟢 Mike O.  7:55 AM   │  │
│   └─────────────────────────┘  │
│                                 │
│   [ ⚙️ Admin Settings ]        │
└─────────────────────────────────┘
```

**States**:
- **Idle**: Camera preview visible, face guide overlay, clock ticking
- **Face Detected**: Face guide turns green, processing spinner
- **Identified**: Employee name + photo overlay slides up, "Clocked In at 8:45 AM" confirmation, auto-dismiss after 3 seconds
- **Not Identified**: "Face not recognized" — redirect to enrollment if grace period active
- **Poor Lighting**: Flash icon, "Move to better lighting"

### 4.2 Enrollment Screen (Admin Only)

```
┌─────────────────────────────────┐
│  ← Back        Enroll Staff     │
│                                 │
│   👤 EMP-001 — John Doe        │
│      Engineering               │
│                                 │
│   ┌─────────────────────┐     │
│   │   😊 Capturing...   │     │
│   │                     │     │
│   │  [Face guide oval]  │     │
│   └─────────────────────┘     │
│                                 │
│   "Look straight at the camera │
│    and stay still..."           │
│                                 │
│   ┌─────────────────────────┐  │
│   │ ✅ Face 1 captured      │  │
│   │ ⬜ Face 2 pending       │  │
│   │ ⬜ Face 3 pending       │  │
│   └─────────────────────────┘  │
│                                 │
│   [ Retake ]    [ Save & Next ] │
└─────────────────────────────────┘
```

**Flow**: 3 face captures → average embeddings → store in Room → next employee

### 4.3 Admin Settings Screen

```
┌─────────────────────────────────┐
│  ⚙️ Settings                    │
│                                 │
│  Server URL                     │
│  ┌─────────────────────────┐   │
│  │ https://kiosk.widelyhr..│   │
│  └─────────────────────────┘   │
│                                 │
│  ─── Clocking ───               │
│  ☑️ Kiosk Mode (Lock Screen)    │
│  ☐ Auto Clock-Out (8pm)        │
│                                 │
│  ─── Face Recognition ───      │
│  Match Threshold  [======o==] 0.65│
│  Grace Period      [30 min ▼]  │
│                                 │
│  ─── Sync ───                   │
│  Interval          [15 min ▼]  │
│  Last Sync: Dec 3, 8:00 AM     │
│                                 │
│  [ Download Employees Now ]    │
│  [ Sync All Clock Events ]     │
│  [ Clear Local Data ]          │
│                                 │
│  ─── About ───                  │
│  Version 1.0.0                 │
│  Device ID: KIOSK-001          │
└─────────────────────────────────┘
```

### 4.4 Admin Login Screen

```
┌─────────────────────────────────┐
│                                 │
│        🏢 WidelyHR Kiosk       │
│                                 │
│   ┌─────────────────────────┐  │
│   │ Admin Password          │  │
│   │ [••••••••]              │  │
│   └─────────────────────────┘  │
│                                 │
│   [ Unlock Admin ]             │
│                                 │
│   (Only available in setup     │
│    mode or via long-press on   │
│    the settings gear icon)     │
└─────────────────────────────────┘
```

---

## 5. Face Recognition Pipeline

### Overview

```
Camera Preview → MLKit Face Detection → Face Crop → TFLite Embedding → Cosine Similarity against Room DB → Match/No Match
```

### Step-by-Step

#### 5.1 Camera Setup

```kotlin
val cameraProviderFuture = ProcessCameraProvider.getInstance(context)
cameraProviderFuture.addListener({
    val cameraProvider = cameraProviderFuture.get()
    val preview = Preview.Builder().build()
    val imageAnalysis = ImageAnalysis.Builder()
        .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
        .setTargetResolution(Size(640, 480))
        .build()

    imageAnalysis.setAnalyzer(Executors.newSingleThreadExecutor()) { imageProxy ->
        processFrame(imageProxy)
    }

    val cameraSelector = CameraSelector.DEFAULT_FRONT_CAMERA
    cameraProvider.bindToLifecycle(lifecycleOwner, cameraSelector, preview, imageAnalysis)
}, ContextCompat.getMainExecutor(context))
```

#### 5.2 Face Detection (ML Kit)

```kotlin
val detector = FaceDetection.getClient(
    FaceDetectorOptions.Builder()
        .setPerformanceMode(FaceDetectorOptions.PERFORMANCE_MODE_FAST)
        .setContourMode(FaceDetectorOptions.CONTOUR_MODE_NONE)
        .setLandmarkMode(FaceDetectorOptions.LANDMARK_MODE_NONE)
        .setClassificationMode(FaceDetectorOptions.CLASSIFICATION_MODE_NONE)
        .setMinFaceSize(0.3f)  // Face must fill 30% of frame (reduces false positives)
        .build()
)

fun processFrame(imageProxy: ImageProxy) {
    val mediaImage = imageProxy.image ?: return
    val image = InputImage.fromMediaImage(mediaImage, imageProxy.imageInfo.rotationDegrees)

    detector.process(image)
        .addOnSuccessListener { faces ->
            if (faces.isNotEmpty()) {
                val face = faces[0]  // Take the largest/closest face
                val bitmap = imageProxy.toBitmap()
                val croppedFace = cropFace(bitmap, face.boundingBox)
                val embedding = runTFLiteInference(croppedFace)
                findMatch(embedding)?.let { employee ->
                    onMatchFound(employee)
                } ?: onNoMatch()
            }
        }
        .addOnCompleteListener { imageProxy.close() }
}
```

#### 5.3 Face Crop

```kotlin
fun cropFace(bitmap: Bitmap, boundingBox: Rect): Bitmap {
    // Expand bounding box by 30% for context
    val expandX = (boundingBox.width() * 0.3).toInt()
    val expandY = (boundingBox.height() * 0.3).toInt()
    val expanded = Rect(
        max(0, boundingBox.left - expandX),
        max(0, boundingBox.top - expandY),
        min(bitmap.width, boundingBox.right + expandX),
        min(bitmap.height, boundingBox.bottom + expandY)
    )
    val cropped = Bitmap.createBitmap(bitmap, expanded.left, expanded.top, expanded.width(), expanded.height())
    return Bitmap.createScaledBitmap(cropped, 112, 112, true)  // MobileFaceNet input size
}
```

#### 5.4 TFLite Inference

```kotlin
// Model: quantized MobileFaceNet, 112x112 input, 192-dim embedding output
class FaceEmbeddingExtractor(context: Context) {
    private val interpreter: Interpreter

    init {
        val model = FileUtil.loadMappedFile(context, "mobilefacenet_quantized.tflite")
        val options = Interpreter.Options().apply {
            setNumThreads(2)  // Android 8.1 may not support more
        }
        interpreter = Interpreter(model, options)
    }

    fun extract(faceBitmap: Bitmap): FloatArray {
        // Preprocess: normalize pixel values to [-1, 1]
        val input = Array(1) { Array(112) { Array(112) { FloatArray(3) } } }
        for (y in 0 until 112) {
            for (x in 0 until 112) {
                val pixel = faceBitmap.getPixel(x, y)
                input[0][y][x][0] = (Color.red(pixel) - 127.5f) / 127.5f
                input[0][y][x][1] = (Color.green(pixel) - 127.5f) / 127.5f
                input[0][y][x][2] = (Color.blue(pixel) - 127.5f) / 127.5f
            }
        }

        val output = Array(1) { FloatArray(192) }
        interpreter.run(input, output)
        return output[0]
    }
}
```

#### 5.5 Cosine Similarity Match

```kotlin
fun findMatch(embedding: FloatArray, threshold: Float = 0.65f): Employee? {
    val allEmployees = employeeDao.getAllActiveWithEmbeddings()

    var bestMatch: Employee? = null
    var bestScore = 0f

    for (employee in allEmployees) {
        val storedEmbedding = employee.faceEmbedding ?: continue
        val similarity = cosineSimilarity(embedding, storedEmbedding)
        if (similarity > bestScore && similarity >= threshold) {
            bestScore = similarity
            bestMatch = employee
        }
    }
    return bestMatch
}

fun cosineSimilarity(a: FloatArray, b: FloatArray): Float {
    var dot = 0f
    var normA = 0f
    var normB = 0f
    for (i in a.indices) {
        dot += a[i] * b[i]
        normA += a[i] * a[i]
        normB += b[i] * b[i]
    }
    return dot / (sqrt(normA) * sqrt(normB))
}
```

#### 5.6 Enrollment (Capture 3 Faces, Average Embeddings)

```kotlin
fun enrollEmployee(employee: Employee, faceBitmaps: List<Bitmap>): Employee {
    val embeddings = faceBitmaps.map { extractor.extract(it) }
    val averagedEmbedding = FloatArray(192) { i ->
        embeddings.sumOf { it[i].toDouble() }.toFloat() / embeddings.size
    }
    return employee.copy(
        faceEmbedding = averagedEmbedding,
        faceEnrolledAt = System.currentTimeMillis()
    )
}
```

---

## 6. Offline Queue + Sync Logic

### 6.1 Recording a Clock Event

```kotlin
class ClockEventRepository(
    private val dao: ClockEventDao,
    private val api: AttendanceApiService
) {
    suspend fun recordEvent(employee: Employee): Result<ClockEvent> {
        val now = System.currentTimeMillis()
        val dateFormat = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault())

        // Determine event type: alternate check-in/check-out
        val lastEvent = dao.getLastEventForEmployee(employee.id)
        val eventType = if (lastEvent?.eventType == "check-in") "check-out" else "check-in"

        val event = ClockEvent(
            employeeId = employee.id,
            employeeNumber = employee.employeeNumber,
            eventType = eventType,
            timestamp = now,
            attendanceDate = dateFormat.format(Date(now)),
            deviceId = deviceId,
            deviceName = deviceName,
            timezone = TimeZone.getDefault().id
        )

        dao.insert(event)

        // Try immediate sync, queue for later if fails
        try {
            api.uploadEvent(event.toRequest())
            dao.markAsSynced(event.id)
        } catch (e: Exception) {
            // Leave as 'pending' — WorkManager will retry
        }

        return Result.success(event)
    }
}
```

### 6.2 WorkManager Sync

```kotlin
class SyncWorker(
    context: Context,
    params: WorkerParameters
) : CoroutineWorker(context, params) {

    override suspend fun doWork(): Result {
        val dao = AppDatabase.getDatabase(applicationContext).clockEventDao()
        val api = RetrofitClient.getAttendanceApiService(applicationContext)

        // Get all pending events, limited to 50 per batch
        val pending = dao.getPendingEvents(limit = 50)

        if (pending.isEmpty()) return Result.success()

        return try {
            val batch = pending.map { it.toRequest() }
            val response = api.uploadBatch(BatchRequest(events = batch))

            // Mark each as synced or failed based on response
            response.results.forEachIndexed { index, result ->
                if (result.status in listOf("created", "duplicate")) {
                    dao.markAsSynced(pending[index].id)
                } else {
                    dao.incrementSyncAttempts(pending[index].id)
                }
            }
            Result.success()
        } catch (e: Exception) {
            if (runAttemptCount < 3) Result.retry() else Result.failure()
        }
    }
}

// Schedule periodic sync
val constraints = Constraints.Builder()
    .setRequiredNetworkType(NetworkType.CONNECTED)
    .build()

val syncRequest = PeriodicWorkRequestBuilder<SyncWorker>(15, TimeUnit.MINUTES)
    .setConstraints(constraints)
    .setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 1, TimeUnit.MINUTES)
    .build()

WorkManager.getInstance(context).enqueueUniquePeriodicWork(
    "clock-event-sync",
    ExistingPeriodicWorkPolicy.KEEP,
    syncRequest
)
```

---

## 7. Architecture: MVVM File Structure

```
com.widelyhr.kiosk/
├── KioskApplication.kt              // Hilt application class
├── MainActivity.kt                  // Single activity, Compose host
│
├── data/
│   ├── local/
│   │   ├── AppDatabase.kt           // Room database
│   │   ├── dao/
│   │   │   ├── EmployeeDao.kt
│   │   │   └── ClockEventDao.kt
│   │   └── entity/
│   │       ├── Employee.kt
│   │       └── ClockEvent.kt
│   ├── network/
│   │   ├── AttendanceApiService.kt  // Retrofit interface
│   │   ├── RetrofitClient.kt
│   │   └── dto/
│   │       ├── ClockEventRequest.kt
│   │       ├── BatchRequest.kt
│   │       ├── EmployeeResponse.kt
│   │       └── ApiResponse.kt
│   ├── repository/
│   │   ├── ClockEventRepository.kt
│   │   ├── EmployeeRepository.kt
│   │   └── SettingsRepository.kt    // DataStore
│   └── model/
│       └── AppSettings.kt           // Preferences model
│
├── domain/
│   ├── FaceRecognitionEngine.kt     // TFLite + MLKit pipeline
│   ├── FaceEmbeddingExtractor.kt    // TFLite inference
│   └── CosineSimilarity.kt         // Math utility
│
├── ui/
│   ├── theme/
│   │   └── Theme.kt                // Material3 theme
│   ├── kiosk/
│   │   ├── KioskScreen.kt          // Main clock-in screen
│   │   └── KioskViewModel.kt
│   ├── enrollment/
│   │   ├── EnrollmentScreen.kt
│   │   ├── EmployeeListScreen.kt   // Employee picker for enrollment
│   │   └── EnrollmentViewModel.kt
│   ├── admin/
│   │   ├── AdminLoginScreen.kt
│   │   ├── SettingsScreen.kt
│   │   └── SettingsViewModel.kt
│   └── components/
│       ├── FaceGuideOverlay.kt      // Composables for face guide
│       ├── ClockEventTimeline.kt    // Recent activity list
│       └── ConfirmationOverlay.kt   // Slide-up confirmation
│
├── sync/
│   ├── SyncWorker.kt               // WorkManager periodic sync
│   └── EmployeeSyncManager.kt      // Download employees from server
│
└── di/
    ├── AppModule.kt                // Hilt: Room, Retrofit, DataStore
    └── RepositoryModule.kt         // Hilt: Repositories
```

---

## 8. Error Handling Rules

| Scenario | Behavior |
|----------|----------|
| Network error on clock event | Save locally, mark `sync_status = "pending"` |
| Face not recognized | Show "Not recognized" for 2 seconds, return to idle |
| Camera not available | Show error state, suggest restart |
| TFLite model load failure | Show "System error — contact support" |
| API returns 401 | Redirect to Admin Login for new token |
| Duplicate clock event (API response) | Mark as synced locally (idempotent) |
| Employee download fails | Keep existing employee list, show last sync time |
| Low storage (< 50MB) | Warning toast, suggest clearing old data |
| Device orientation change | Portrait only — `android:screenOrientation="portrait"` |

---

## 9. Kiosk Mode Implementation

```kotlin
// In MainActivity
override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)
    if (settings.kioskMode) {
        startLockTask()  // Screen pinning — user cannot exit the app
    }
}

// Exit kiosk mode only via admin password
fun exitKioskMode() {
    stopLockTask()
}
```

---

## 9a. Kiosk Auto-Start on Boot

### Boot Receiver

```kotlin
// src/main/java/com/widelyhr/kiosk/receivers/BootReceiver.kt
class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED) {
            val launchIntent = Intent(context, MainActivity::class.java).apply {
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            }
            context.startActivity(launchIntent)
        }
    }
}
```

### Immersive Mode (Full Screen)

```kotlin
// In MainActivity.onCreate()
override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)

    // Hide status bar and navigation bar for true full screen
    window.decorView.systemUiVisibility = (
        View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY
        or View.SYSTEM_UI_FLAG_LAYOUT_STABLE
        or View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION
        or View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN
        or View.SYSTEM_UI_FLAG_HIDE_NAVIGATION
        or View.SYSTEM_UI_FLAG_FULLSCREEN
    )

    if (settings.kioskMode) {
        startLockTask()  // Screen pinning
    }
}
```

### Device Policy (Optional — for dedicated kiosk devices)

For production kiosks, consider using Android's **Device Policy Manager** or a third-party kiosk app (like `Fully Kiosk Browser`) to:
- Set the app as the default launcher (replaces Android home screen)
- Prevent access to settings, notifications, and other apps
- Auto-restart the app if it crashes
- Schedule device reboots

The `CATEGORY_HOME` intent filter in the manifest allows the app to be set as the default launcher.

---

## 10. QuickHR API — Backend Changes Needed

These endpoints need to be added to the QuickHR backend:

| Endpoint | Purpose |
|----------|---------|
| `GET /api/kiosk/employees` | Download all active employees for a company |
| `POST /api/clock-events` | Already exists ✅ |
| `POST /api/clock-events/batch` | Already exists ✅ |

The `GET /api/kiosk/employees` endpoint should return:
- Employee ID, employee_number, first_name, last_name, display_name, department
- Profile picture URL (for display, not face recognition)
- is_active flag
- Filtered by company (from Bearer token's associated company)

---

## 11. TFLite Model Instructions

### Model: MobileFaceNet (Quantized)

- **Source**: Train or download from [InsightFace MobileFaceNet](https://github.com/deepinsight/insightface)
- **Input**: 112×112×3 (RGB, normalized to [-1, 1])
- **Output**: 192-dimensional face embedding
- **Quantization**: Post-training int8 quantization
- **Size**: ~3MB (down from ~9MB float32)
- **Placement**: `app/src/main/assets/mobilefacenet_quantized.tflite`
- **No compression**: Add `aaptOptions { noCompress "tflite" }` to build.gradle

### Conversion to Quantized TFLite

```python
import tensorflow as tf

# Load the float32 model
converter = tf.lite.TFLiteConverter.from_saved_model('mobilefacenet_saved_model')

# Quantize to int8
converter.optimizations = [tf.lite.Optimize.DEFAULT]
converter.representative_dataset = representative_dataset_gen
converter.target_spec.supported_ops = [tf.lite.OpsSet.TFLITE_BUILTINS_INT8]
converter.inference_input_type = tf.int8
converter.inference_output_type = tf.int8

tflite_quant_model = converter.convert()
with open('mobilefacenet_quantized.tflite', 'wb') as f:
    f.write(tflite_quant_model)
```

---

## 12. Device Activation Flow

### Overview

Two activation methods depending on device type:

| Method | Device Type | How |
|--------|------------|-----|
| **Short Code** (primary) | Wall-mounted kiosk (front camera only) | Kiosk shows 6-char code → admin enters on web dashboard |
| **QR Code** (secondary) | Tablet kiosk (rear camera) or phone app | Admin generates QR → device scans it |

### Method A: Short Code Activation (Wall Kiosk)

This is the same pattern used by YouTube TV, Netflix, and Spotify Connect.

```
1. Kiosk first launch → "Activate this device" screen shows:
   ┌─────────────────────────────────┐
   │  Activate this device           │
   │                                 │
   │  Go to: widelyhr.com/activate  │
   │  Enter code:  A3F-K9M          │
   │                                 │
   │  [ Refresh Code ]              │
   └─────────────────────────────────┘

2. Admin (on any device):
   a. Opens widelyhr.com/activate (or System Module → Devices → Activate)
   b. Enters the 6-character code shown on the kiosk
   c. Selects the company from a dropdown
   d. Clicks "Activate"

3. Kiosk polls GET /api/kiosk/check-activation?code=A3F-K9M every 5 seconds
4. Server returns: { activated: true, token: "...", company: "Acme Corp" }
5. Kiosk auto-advances → downloads employees → enters kiosk mode
```

**Short code rules**:
- 6 characters, alphanumeric (A-Z, 0-9), displayed as `A3F-K9M`
- Valid for 10 minutes, then auto-refreshes
- One-time use — consumed on activation
- Case-insensitive

### Method B: QR Code Activation (Tablet Kiosk / Phone App)

```
1. WidelyHR admin: System Module → Devices → "Generate QR Code"
   QR contains: widelyhr://setup?url=agriwatts.widelyhr.com&code=ABCD-1234-EFGH

2. Device first launch → "Scan QR Code" button
   → Camera opens → scans QR → URL + code auto-filled → Done
```

**QR code format**: `widelyhr://setup?url={server_url}&code={activation_code}`

### Activation Screen Design

```
┌─────────────────────────────────┐
│  Welcome to WidelyHR Kiosk     │
│                                 │
│  Choose setup method:          │
│                                 │
│  ┌───────────────────────────┐ │
│  │ 📱 Scan QR Code           │ │
│  │ (Hold QR code to camera)  │ │
│  └───────────────────────────┘ │
│                                 │
│  ┌───────────────────────────┐ │
│  │ 🔢 Enter Code Manually    │ │
│  │ (Type activation code)    │ │
│  └───────────────────────────┘ │
│                                 │
│  ─── OR ───                    │
│                                 │
│  This device's code:           │
│  ┌───────────────────────────┐ │
│  │     A 3 F - K 9 M         │ │
│  │  Go to widelyhr.com/...   │ │
│  └───────────────────────────┘ │
└─────────────────────────────────┘
```

### API Endpoint

```
POST /api/kiosk/activate
Content-Type: application/json
Body: {
  "activation_code": "ABCD-1234-EFGH",
  "device_id": "android-device-uuid",
  "device_name": "Main Entrance Tablet",
  "device_model": "Samsung Tab A",
  "app_version": "1.0.0"
}
Response: {
  "success": true,
  "token": "bearer-token-here",
  "expires_at": "2026-12-10T00:00:00Z",
  "company_id": "uuid-456",
  "company_name": "Acme Corp",
  "config": {
    "sync_interval_minutes": 15,
    "face_match_threshold": 0.65,
    "require_geofence": false,
    "allowed_clock_methods": ["face"],
    "kiosk_mode_enabled": true
  }
}
```

### Activation Code Generation (Server)

```php
// In the platform System Module
$code = strtoupper(substr(md5(uniqid()), 0, 12));
$code = substr($code, 0, 4) . '-' . substr($code, 4, 4) . '-' . substr($code, 8, 4);
// Result: "ABCD-1234-EFGH"
```

---

## 13. Server-Side Device Management

### `kiosk_devices` Table (Platform DB)

| Column | Type | Purpose |
|--------|------|---------|
| `id` | bigint | PK |
| `activation_code` | string(20) unique | One-time use code |
| `activation_code_used` | boolean | Prevents reuse |
| `company_id` | bigint FK | Which client |
| `location_id` | bigint FK nullable | Specific location within client (for multi-location clients) |
| `device_id` | string nullable | Android device UUID (set on activation) |
| `device_name` | string | Human-readable name |
| `device_model` | string | Hardware model |
| `status` | enum | pending / active / suspended / decommissioned |
| `require_geofence` | boolean | Enforce GPS check |
| `geofence_latitude` | decimal nullable | |
| `geofence_longitude` | decimal nullable | |
| `geofence_radius_meters` | int default 100 | |
| `allowed_clock_methods` | json | ["face","pin"] |
| `config_version` | int default 1 | Incremented on config change |
| `last_seen_at` | timestamp nullable | Heartbeat |
| `app_version` | string nullable | Last reported version |
| `battery_pct` | int nullable | Last reported battery |
| `storage_free_mb` | int nullable | Last reported storage |
| `created_at`, `updated_at` | timestamp | |

### Heartbeat Endpoint

```
POST /api/kiosk/heartbeat
Authorization: Bearer {token}
Body: {
  "device_id": "android-uuid",
  "battery_pct": 85,
  "storage_free_mb": 2048,
  "app_version": "1.0.0",
  "last_event_at": "2026-12-03T08:45:00Z"
}
Response: {
  "status": "active",                    // or "suspended" → device locks
  "config_version": 3,                   // client checks against local
  "require_geofence": false,
  "allowed_clock_methods": ["face", "pin"],
  "force_sync": true                      // trigger immediate employee re-download
}
```

### Remote Actions

| Action | How it works |
|--------|-------------|
| **Suspend device** | Set `status = 'suspended'` in DB. Next heartbeat returns `status: suspended` → device shows "This kiosk has been suspended" and locks. |
| **Reactivate device** | Set `status = 'active'`. Next heartbeat re-enables. |
| **Toggle geofence** | Set `require_geofence` + coordinates. Device enforces on next clock-in. |
| **Change clock methods** | Update `allowed_clock_methods`. Device switches UI on next heartbeat. |
| **Force employee sync** | Set `force_sync = true`. Device re-downloads employees immediately. |
| **Decommission** | Set `status = 'decommissioned'`. Activation code is invalidated. Device returns to activation screen. |

### System Module UI

A "Devices" page in the WidelyHR System Module showing:
- Table: client, device name, status badge, last seen, battery
- Actions per device: Suspend, Reactivate, Decommission, Edit Config
- "Generate Activation Code" button → modal with code + copy button

---

## 14. Personal Phone App — Policies

### Philosophy

The personal phone app does NOT have device-level controls (the device belongs to the employee). Instead, it enforces **company policies** delivered via API.

### `GET /api/clock-app/config` Endpoint

```
GET /api/clock-app/config
Authorization: Bearer {employee_token}
Response: {
  "gps_required": true,
  "geofence_enabled": true,
  "geofence_radius_meters": 100,
  "allowed_clock_methods": ["face", "pin"],
  "clock_window_minutes": 30,
  "min_app_version": "1.2.0",
  "break_tracking_enabled": false,
  "photo_capture_enabled": false,
  "session_timeout_hours": 12
}
```

### Policy Controls (Per Company)

| Policy | Type | Default | Description |
|--------|------|---------|-------------|
| `gps_required` | boolean | true | Must GPS be on for clock-in? |
| `geofence_enabled` | boolean | false | Enforce location radius? |
| `geofence_radius_meters` | int | 100 | How strict |
| `allowed_clock_methods` | json | ["face","pin"] | Which methods can employees use? |
| `clock_window_minutes` | int | 30 | Only allow clock-in ± N minutes of scheduled shift |
| `min_app_version` | string | "1.0.0" | Force update if below this |
| `break_tracking_enabled` | boolean | false | Show break start/end buttons? |
| `photo_capture_enabled` | boolean | false | Take selfie on clock-in (anti-buddy-punching)? |
| `session_timeout_hours` | int | 12 | Auto-logout after N hours |

### What's NOT Controlled

- ❌ Remote wipe (personal device)
- ❌ GPS tracking when not clocking in
- ❌ App usage monitoring
- ❌ Device lock/unlock

---

## 15. Compliance & Security

### Data Protection

| Principle | Implementation |
|-----------|---------------|
| **No PII on device** | Employee names, numbers, and face embeddings only. No addresses, phone numbers, emails, or government IDs. |
| **Encryption at rest** | Room DB encrypted via `SQLCipher` or Android `EncryptedFile`. Face embeddings stored as blobs. |
| **Encryption in transit** | All API calls use HTTPS with certificate pinning (see `network_security_config.xml`). |
| **Token security** | Bearer token in `EncryptedSharedPreferences`. Auto-expiry with refresh flow. |
| **Data retention** | Clock events older than 30 days auto-purged from device. Server retains per company policy. |
| **Remote wipe** | Decommissioning a device via System Module triggers a `wipe` command on next heartbeat — clears all local data. |

### Audit Logging

| Event | Logged |
|-------|:---:|
| Device activation | ✅ Timestamp, activation code, device ID |
| Admin PIN entry (success/failure) | ✅ Timestamp, result |
| Employee enrollment (face capture) | ✅ Timestamp, employee ID, admin ID |
| Settings change | ✅ Old value, new value, admin ID |
| Clock event sync (batch) | ✅ Count, timestamps |
| Failed sync attempts | ✅ Error message, retry count |

### Privacy

- **No continuous GPS tracking** — location captured only at clock-in/out moment
- **No camera recording** — camera used for face detection only, no video stored
- **Employee consent** — enrollment requires employee to look at camera (implied consent)
- **Data export** — employees can request their clock data via the web dashboard

### Device Hardening

- **Screen pinning** (`startLockTask`) — prevents access to other apps
- **USB debugging disabled** in production builds
- **APK signed** with production keystore
- **`allowBackup="false"`** — prevents ADB backup extraction
- **No WebView** — no browser-based attack surface

---

## 16. Admin Module Access for Company Admins

### Problem

The System Module (`/system/*`) is restricted to `super_admin` (WidelyHR employees). Company admins need to manage their own kiosk devices without accessing the platform control plane.

### Solution

Add a **"Devices" page** to the Admin Module (`/admin/devices`) accessible to `company_admin` and `admin` roles:

| Feature | Who |
|---------|-----|
| View company's kiosk devices (status, last seen, battery) | Company admin |
| Generate activation codes | Company admin |
| Suspend/reactivate a device | Company admin |
| Configure device policies (geofence, clock methods) | Company admin |
| View device audit log | Company admin |
| Manage ALL clients' devices | super_admin only (System Module) |

### Implementation

The `kiosk_devices` table lives in the **platform DB**. Company admins access it via a scoped API:

```
GET /api/admin/kiosk/devices          → returns only this company's devices
POST /api/admin/kiosk/devices/{id}/suspend
POST /api/admin/kiosk/devices/{id}/reactivate
POST /api/admin/kiosk/generate-code    → generates activation code for this company
```

The System Module (`/system/devices`) has full CRUD across all clients.

### Admin Module Implementation (Build Later)

When building the Admin Module device management, create:

**Data Config**: `app/Modules/Attendance/Data/kiosk_device_admin.php`
- Same as `kiosk_device.php` but with `company_id` hidden (auto-scoped to admin's company)
- Add `suspend` and `reactivate` as custom row actions

**View**: `app/Modules/Admin/Resources/views/admin/devices.blade.php`
```blade
<x-qf::navigation-layout configKey="attendance.kiosk_device_admin" context="Communication" moduleName="admin" :overrides=[]>
    <livewire:qf.data-table configKey="attendance.kiosk_device_admin" />
</x-qf::navigation-layout>
```

**Route**: In `src/Core/Admin/Routes/web.php`
```php
Route::get('/admin/devices', fn () => view('qf-core::admin.devices'))->name('admin.devices');
```

**Navigation**: In `src/Core/Admin/Config/navigation.php`, add to "Communication" context:
```php
['key' => 'kiosk_device', 'label' => 'Kiosk Devices', 'icon' => 'fas fa-tablet-alt',
 'route' => '/admin/devices', 'permission' => 'view_kiosk_device', 'order' => 4]
```

**API Endpoints** (in `KioskController`):
```php
GET  /api/admin/kiosk/devices              → scoped to auth user's company
POST /api/admin/kiosk/devices/{id}/suspend
POST /api/admin/kiosk/devices/{id}/reactivate
POST /api/admin/kiosk/generate-code         → generates code for auth user's company
```

### Multi-Company/Location Support

A client with multiple companies can:

| Scenario | How |
|----------|-----|
| **One kiosk per company** | Device linked to `company_id`. Downloads only that company's employees. |
| **One kiosk for all companies** | Device linked to client (tenant DB). Downloads all employees. `company_id` sent with each clock event. |
| **Location-specific kiosk** | Device has `location_id`. Geofence per location. Clock events tagged with location. |
| **Employee works at 2 companies** | Employee appears in both companies' downloads. Clock event includes `company_id`. |

The `kiosk_devices` table includes `location_id` (nullable) for location-scoped devices.

---

## 17. Competitive Features (Exceeding Competitors)

### 17.1 PIN Fallback

If face recognition fails (poor lighting, camera issue, face not enrolled), the employee can enter their employee number + a 4-digit PIN.

```
Face scan fails → "Face not recognized" (2 seconds)
→ Screen shows: "Enter Employee Number" + PIN pad
→ Employee enters: EMP-001 + 1234
→ Server validates PIN (POST /api/kiosk/pin-verify)
→ Clock event recorded with method = "pin"
```

**PIN Management**:
- PIN is set during enrollment (admin sets initial PIN, employee can change via web dashboard)
- PIN is hashed server-side (never stored on device)
- PIN verification is server-side (requires connectivity — PIN is online-only fallback)

### 17.2 Voice Feedback

Audio confirmation for accessibility and user confidence.

| Event | Voice Clip |
|-------|-----------|
| Face recognized | "Welcome, [Name]" |
| Clocked in | "Clocked in at [time]" |
| Clocked out | "Clocked out at [time]. Have a great day." |
| Already clocked in | "You're already clocked in" |
| Face not recognized | "Face not recognized. Please try again or use your PIN." |
| Geofence violation | "You are outside the office area" |

**Implementation**:
- Use Android `TextToSpeech` (no audio files needed — generates speech from text)
- Supports any language the device TTS engine supports
- Volume adjustable in Settings
- Can be disabled (mute toggle in Settings)

### 17.3 Multi-Language Support

All UI text must be translatable. Minimum supported languages for Nigerian market:

| Language | Android Locale | Priority |
|----------|---------------|:---:|
| English | `en` | 🔴 Default |
| Hausa | `ha` | 🔴 |
| Yoruba | `yo` | 🟡 |
| Igbo | `ig` | 🟡 |
| French | `fr` | 🟢 (for Francophone Africa) |

**Implementation**:
- All strings in `res/values/strings.xml` (English default)
- Translations in `res/values-ha/strings.xml`, `res/values-yo/strings.xml`, etc.
- Language auto-detected from device locale, with manual override in Settings
- Voice feedback uses device TTS in the selected language

### 17.4 Break Tracking

When an employee is clocked in, the kiosk shows break options:

```
┌─────────────────────────────────┐
│  🟢 Clocked In — John Doe      │
│  Since 8:00 AM (2h 15m)       │
│                                 │
│  [ ☕ Start Break ]            │
│  [ 🔴 Clock Out ]              │
└─────────────────────────────────┘
```

**Break Types** (configurable per company):
- Lunch Break (default: 30 min unpaid)
- Tea Break (default: 15 min paid)
- Custom break types

**Break Flow**:
1. Employee taps "Start Break" → selects break type → break starts
2. Kiosk shows "On Break — John Doe — 12 min"
3. Employee taps "End Break" → break ends
4. Break events stored as `clock_events` with `event_type = "break_start"` / `"break_end"`

### 17.5 Schedule Awareness

If the server provides schedule data, the kiosk shows schedule context:

```
┌─────────────────────────────────┐
│  🕐 Mon, Dec 3 — 8:45 AM      │
│                                 │
│  Your shift: 8:00 AM – 5:00 PM │
│  ⚠️ You are 45 minutes late    │
│                                 │
│  [ 🟢 Clock In ]               │
└─────────────────────────────────┘
```

**Schedule Data** (from `GET /api/kiosk/employees`):
```json
{
  "employee": {
    "today_schedule": {
      "start_time": "08:00",
      "end_time": "17:00",
      "is_working_day": true
    }
  }
}
```

**Lateness Indicators**:
- On-time (within grace period): 🟢 "On time"
- Late (within 30 min): 🟡 "15 minutes late"
- Very late (30+ min): 🔴 "45 minutes late"
- Not scheduled today: ⚪ "Not scheduled today — clock in anyway?"

### 17.6 Anti-Buddy-Punching (Photo Capture)

Optional photo capture on clock-in to prevent employees clocking in for each other.

```
Face recognized → "Welcome, John"
→ Camera captures a snapshot (no video, single frame)
→ Photo stored alongside clock event (server-side only, not on device)
→ Confirmation shown as usual
```

**Configuration** (per company, in kiosk device settings):
- `photo_capture_enabled`: true/false
- Photos stored server-side for 30 days, then auto-purged
- Photos viewable in attendance audit log (admin only)
- Privacy notice displayed on kiosk: "Photo captured for attendance verification"

### 17.7 Accessibility

| Feature | Implementation |
|---------|---------------|
| **Large text mode** | Toggle in Settings. Scales all text by 1.5x. |
| **High contrast mode** | Toggle in Settings. Switches to black/yellow theme. |
| **Screen reader** | All UI elements have `contentDescription` for TalkBack. |
| **Voice guidance** | TTS announces each screen (can be enabled in Settings). |
| **Touch target size** | All buttons minimum 48dp × 48dp (Android accessibility guideline). |
| **Reduce motion** | Disable animations for users with motion sensitivity. |

---

## 18. Pre-Development Checklist

### 🔴 Blockers — Must Complete Before AI Can Build

| # | Blocker | Detail |
|---|---------|--------|
| 1 | **API endpoints don't exist** | `POST /api/kiosk/activate`, `POST /api/kiosk/heartbeat`, `GET /api/kiosk/employees`, `POST /api/kiosk/pin-verify`, `GET /api/clock-app/config` — none are built. The app will fail on first API call. |
| 2 | **`kiosk_devices` table doesn't exist** | No migration, no model. Activation codes can't be generated or validated. |
| 3 | **TFLite model not prepared** | The quantized `mobilefacenet_quantized.tflite` (3MB) needs to be created from the existing 9MB model. |
| 4 | **No test server** | The app needs a running WidelyHR instance to test against. |

### 🟡 Should Do Before Starting

| # | Task | Why |
|---|------|-----|
| 5 | **Build backend endpoints first** | The app is a client — it needs a server. Build the 5 new endpoints + `kiosk_devices` migration before touching Android code. |
| 6 | **Prepare TFLite model** | Run the quantization script on the existing `mobilefacenet.tflite`. Test accuracy on 5-10 sample faces. |
| 7 | **Set up Android Studio** | VSCode is fine for editing but Android Studio is needed for emulator, Gradle builds, and debugging. |
| 8 | **Decide: keep old app running?** | The existing StaffAttendance app is on the wall-mounted device. Don't uninstall it until the new app is tested. Develop side-by-side. |

### 🟢 Nice to Have

| # | Task |
|---|------|
| 9 | Create a Postman collection for all kiosk API endpoints |
| 10 | Set up a test device (Android 8.1 tablet or emulator with API 26) |
| 11 | Prepare test employee data with face photos for enrollment testing |

### Recommended Build Order

```
Step 1: Backend (this session or next)
  → kiosk_devices migration + model
  → POST /api/kiosk/activate
  → GET /api/kiosk/employees
  → POST /api/kiosk/heartbeat
  → POST /api/kiosk/pin-verify
  → GET /api/clock-app/config

Step 2: TFLite Model
  → Quantize mobilefacenet → 3MB
  → Test with 5-10 sample faces

Step 3: Android App (AI agent)
  → Follow spec § order: models → API → face pipeline → UI → sync → kiosk mode

Step 4: Integration Testing
  → Test on Android 8.1 tablet
  → Test offline sync
  → Test face recognition accuracy
```

### What the AI Agent CAN Build Now (Without Backend)

The AI can build these parts without a live server:
- Room database + entities
- Retrofit API interfaces (will fail at runtime but compile)
- Face recognition pipeline (CameraX + MLKit + TFLite)
- UI screens (Compose)
- WorkManager sync (will queue, fail, retry)
- Kiosk mode

---

## AI Agent Build Instructions

When prompting an AI agent to build this app, provide this spec and say:

> "Build the WidelyHR Kiosk Android app following this spec exactly. Use Kotlin, Jetpack Compose, Room, Retrofit, Hilt, CameraX, MLKit Face Detection, and TFLite. Target API 26+. Implement in this order: (1) data models + Room DB, (2) Retrofit API layer, (3) Face recognition pipeline, (4) Kiosk home screen with camera preview, (5) Enrollment screen, (6) Admin settings, (7) WorkManager sync, (8) Kiosk mode. Each step should compile and run before moving to the next."
