package com.widelyhr.kiosk.ui.kiosk

import android.content.Context
import android.graphics.Bitmap
import android.util.Log
import android.graphics.Rect
import android.location.LocationManager
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.widelyhr.kiosk.data.local.entity.ClockEvent
import com.widelyhr.kiosk.data.local.entity.Employee
import com.widelyhr.kiosk.data.network.KioskApiService
import com.widelyhr.kiosk.data.network.dto.PinVerifyRequest
import com.widelyhr.kiosk.data.repository.ClockEventRepository
import com.widelyhr.kiosk.data.repository.EmployeeRepository
import com.widelyhr.kiosk.data.repository.SettingsRepository
import com.widelyhr.kiosk.domain.FaceRecognitionEngine
import com.widelyhr.kiosk.domain.FaceRecognitionResult
import com.widelyhr.kiosk.util.SoundManager
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import okhttp3.OkHttpClient
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.concurrent.TimeUnit
import javax.inject.Inject

data class KioskUiState(
    val currentTime: String = "",
    val currentDate: String = "",
    val faceGuideState: com.widelyhr.kiosk.ui.components.FaceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.IDLE,
    val showConfirmation: Boolean = false,
    val showNotRecognized: Boolean = false,
    val confirmedEmployeeName: String = "",
    val confirmedFirstName: String = "",
    val confirmedLastName: String = "",
    val confirmedProfilePictureUrl: String? = null,
    val confirmedCompanyName: String? = null,
    val confirmedEventType: String = "",
    val confirmedTime: String = "",
    val recentEvents: List<ClockEvent> = emptyList(),
    val isProcessing: Boolean = false,
    val errorMessage: String? = null,
    val deviceStatus: String = "active",
    val employeeCount: Int = 0,
    val pendingSyncCount: Int = 0,
    val showPinEntry: Boolean = false,
    val pinCode: String = "",
    val pinError: String? = null,
    val pinVerifying: Boolean = false,
    val isIdle: Boolean = false,
    val allowedClockMethods: List<String> = listOf("face", "pin")
) {
    val faceEnabled: Boolean get() = allowedClockMethods.any { it.equals("face", ignoreCase = true) || it.equals("face_recognition", ignoreCase = true) }
    val pinEnabled: Boolean get() = allowedClockMethods.any { it.equals("pin", ignoreCase = true) || it.equals("pin_entry", ignoreCase = true) }
}

@HiltViewModel
class KioskViewModel @Inject constructor(
    private val faceRecognitionEngine: FaceRecognitionEngine,
    private val clockEventRepository: ClockEventRepository,
    private val employeeRepository: EmployeeRepository,
    private val settingsRepository: SettingsRepository,
    private val kioskApiService: KioskApiService,
    @ApplicationContext private val context: Context
) : ViewModel() {

    private val _uiState = MutableStateFlow(KioskUiState())
    val uiState: StateFlow<KioskUiState> = _uiState.asStateFlow()

    private val soundManager = SoundManager(context)

    @Volatile
    private var faceDetectionPaused = false

    private var lastProcessedTime = 0L
    private val processingCooldownMs = 3000L // 3 second cooldown between recognitions
    private var detectionGeneration = 0 // increment on each detection; discard stale results
    private var notRecognizedTimer: Job? = null // auto-dismiss timer for not-recognized overlay
    private var idleTimer: Job? = null // idle screen timer
    private val idleTimeoutMs = 60_000L // show idle screen after 60 seconds of inactivity
    private var lastAutoClockOutDate: String? = null // prevent duplicate auto clock-outs

    init {
        startClock()
        startHeartbeatLoop()
        observeRecentEvents()
        checkDeviceStatus()
        loadEmployeeCount()
        observeAllowedClockMethods()
        loadPendingSyncCount()
        resetIdleTimer()
    }

    /**
     * Periodic heartbeat — calls the server every 60 seconds to report device status
     * and receive live config updates (geofence, clock methods, thresholds, etc.)
     */
    private fun startHeartbeatLoop() {
        Log.e("KioskVM", "🔥 Heartbeat loop STARTED")
        viewModelScope.launch {
            while (true) {
                try {
                    Log.e("KioskVM", "💓 Heartbeat tick")
                    val settings = settingsRepository.settings.first()
                    val request = com.widelyhr.kiosk.data.network.dto.HeartbeatRequest(
                        deviceId = settings.deviceId,
                        batteryPct = null,
                        storageFreeMb = null,
                        appVersion = settings.appVersion
                    )
                    val response = kioskApiService.heartbeat(request)
                    if (response.isSuccessful) {
                        val body = response.body()
                        // Apply config from server
                        body?.config?.let { config ->
                            settingsRepository.saveKioskConfig(config)
                            Log.e("KioskVM", "Heartbeat: config updated, threshold=${config.faceMatchThreshold}, methods=${config.allowedClockMethods}")
                        } ?: Log.e("KioskVM", "Heartbeat: response had no config object (body=${body != null})")
                        // Update device status if changed
                        body?.status?.let { status ->
                            if (status != settings.deviceStatus) {
                                settingsRepository.updateDeviceStatus(status)
                            }
                        }
                    } else {
                        Log.w("KioskVM", "Heartbeat failed: code=${response.code()}, body=${response.errorBody()?.string()}")
                    }
                } catch (e: Exception) {
                    Log.e("KioskVM", "Heartbeat error: ${e.javaClass.simpleName}: ${e.message}")
                }
                delay(60_000L) // 60 seconds between heartbeats
            }
        }
    }

    private fun resetIdleTimer() {
        idleTimer?.cancel()
        _uiState.value = _uiState.value.copy(isIdle = false)
        idleTimer = viewModelScope.launch {
            delay(idleTimeoutMs)
            _uiState.value = _uiState.value.copy(isIdle = true)
        }
    }

    fun refreshPendingCount() {
        loadPendingSyncCount()
    }

    private fun loadPendingSyncCount() {
        viewModelScope.launch {
            val count = clockEventRepository.getPendingCount()
            _uiState.value = _uiState.value.copy(pendingSyncCount = count)
        }
    }

    private fun startClock() {
        viewModelScope.launch {
            while (true) {
                val now = Date()
                val timeFormat = SimpleDateFormat("h:mm a", Locale.getDefault())
                val dateFormat = SimpleDateFormat("EEE, MMM d, yyyy", Locale.getDefault())
                val hourFormat = SimpleDateFormat("HH", Locale.getDefault())
                val dateOnlyFormat = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault())

                _uiState.value = _uiState.value.copy(
                    currentTime = timeFormat.format(now),
                    currentDate = dateFormat.format(now)
                )

                // Auto clock-out check (runs every 60 seconds)
                try {
                    val settings = settingsRepository.settings.first()
                    if (settings.autoClockOutEnabled) {
                        val currentHour = hourFormat.format(now).toInt()
                        val today = dateOnlyFormat.format(now)

                        // Run at 8 PM (20:00) once per day
                        if (currentHour >= 20 && lastAutoClockOutDate != today) {
                            lastAutoClockOutDate = today
                            performAutoClockOut()
                        }
                    }
                } catch (_: Exception) { }

                delay(1000)
            }
        }
    }

    private suspend fun performAutoClockOut() {
        try {
            val employees = employeeRepository.getAllActiveList()
            var clockedOut = 0

            for (employee in employees) {
                val lastEvent = clockEventRepository.getLastEventForEmployee(employee.id)
                if (lastEvent?.eventType == "check-in") {
                    clockEventRepository.recordEvent(employee)
                    clockedOut++
                }
            }

            android.util.Log.d("KioskViewModel", "Auto clock-out: $clockedOut employees")
        } catch (e: Exception) {
            android.util.Log.e("KioskViewModel", "Auto clock-out failed: ${e.message}")
        }
    }

    private fun observeRecentEvents() {
        viewModelScope.launch {
            clockEventRepository.getRecentEvents(20).collect { events ->
                _uiState.value = _uiState.value.copy(recentEvents = events)
            }
        }
    }

    private fun checkDeviceStatus() {
        viewModelScope.launch {
            settingsRepository.settings.collect { settings ->
                _uiState.value = _uiState.value.copy(deviceStatus = settings.deviceStatus)
            }
        }
    }

    private fun loadEmployeeCount() {
        viewModelScope.launch {
            val count = employeeRepository.getActiveCount()
            _uiState.value = _uiState.value.copy(employeeCount = count)
        }
    }

    /**
     * Observe allowed clock methods from settings and update UI state.
     * When face recognition is disabled, the camera is hidden and PIN entry is shown.
     */
    private fun observeAllowedClockMethods() {
        Log.e("KioskVM", "🔍 observeAllowedClockMethods STARTED")
        viewModelScope.launch {
            settingsRepository.settings.collect { settings ->
                val methods = settings.allowedClockMethods
                Log.e("KioskVM", "🔍 allowedClockMethods changed: $methods")
                _uiState.value = _uiState.value.copy(allowedClockMethods = methods)
                // If face is not allowed, auto-show PIN entry
                val faceAllowed = methods.any { it.equals("face", ignoreCase = true) || it.equals("face_recognition", ignoreCase = true) }
                Log.e("KioskVM", "🔍 faceAllowed=$faceAllowed, pinEnabled=${_uiState.value.pinEnabled}")
                if (!faceAllowed && !_uiState.value.showPinEntry) {
                    Log.e("KioskVM", "🔍 Auto-showing PIN entry")
                    _uiState.value = _uiState.value.copy(showPinEntry = true)
                }
            }
        }
    }

    fun onFaceDetected(bitmap: Bitmap, boundingBox: Rect) {
        // Any face detection resets the idle timer
        resetIdleTimer()

        // Immediate volatile check — visible to camera thread right away
        if (faceDetectionPaused) return

        val now = System.currentTimeMillis()
        if (now - lastProcessedTime < processingCooldownMs) return

        // Re-check after cooldown check (state may have changed)
        if (faceDetectionPaused) return

        lastProcessedTime = now
        detectionGeneration++
        val myGeneration = detectionGeneration

        viewModelScope.launch {
            when (val result = faceRecognitionEngine.findMatch(bitmap, boundingBox)) {
                is FaceRecognitionResult.Matched -> {
                    if (faceDetectionPaused) return@launch
                    notRecognizedTimer?.cancel()
                    faceDetectionPaused = true // lock until confirmation done
                    onEmployeeRecognized(result.employee)
                }
                is FaceRecognitionResult.NoMatch -> {
                    if (detectionGeneration != myGeneration) return@launch
                    if (faceDetectionPaused) return@launch
                    faceDetectionPaused = true // pause detection while overlay is visible
                    _uiState.value = _uiState.value.copy(
                        faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.NOT_RECOGNIZED,
                        showNotRecognized = true
                    )
                    soundManager.play(SoundManager.Sound.VERIFICATION_FAILED)
                    // Auto-dismiss after 8 seconds if user doesn't interact
                    notRecognizedTimer?.cancel()
                    notRecognizedTimer = launch {
                        delay(8000L)
                        dismissNotRecognized()
                    }
                }
                is FaceRecognitionResult.Error -> {
                    if (detectionGeneration != myGeneration) return@launch
                    _uiState.value = _uiState.value.copy(
                        errorMessage = result.message,
                        faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.IDLE
                    )
                }
            }
        }
    }

    private fun haversineDistance(lat1: Double, lon1: Double, lat2: Double, lon2: Double): Double {
        val r = 6_371_000.0 // Earth radius in meters
        val dLat = Math.toRadians(lat2 - lat1)
        val dLon = Math.toRadians(lon2 - lon1)
        val a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(Math.toRadians(lat1)) * Math.cos(Math.toRadians(lat2)) *
                Math.sin(dLon / 2) * Math.sin(dLon / 2)
        val c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
        return r * c
    }

    private fun getCurrentLocation(): Pair<Double?, Double?> {
        return try {
            val locationManager = context.getSystemService(Context.LOCATION_SERVICE) as? LocationManager
            val gpsLocation = locationManager?.getLastKnownLocation(LocationManager.GPS_PROVIDER)
            val networkLocation = locationManager?.getLastKnownLocation(LocationManager.NETWORK_PROVIDER)
            val location = gpsLocation ?: networkLocation
            if (location != null) {
                android.util.Log.d("KioskViewModel", "Location: ${location.latitude}, ${location.longitude} (${if (gpsLocation != null) "GPS" else "NETWORK"})")
                Pair(location.latitude, location.longitude)
            } else {
                android.util.Log.d("KioskViewModel", "Location: null (no GPS or network fix)")
                Pair(null, null)
            }
        } catch (e: SecurityException) {
            android.util.Log.d("KioskViewModel", "Location: permission denied")
            Pair(null, null)
        }
    }

    private suspend fun onEmployeeRecognized(employee: Employee) {
        val timeFormat = SimpleDateFormat("h:mm a", Locale.getDefault())
        val now = timeFormat.format(Date())

        // Get device location for geofencing (only if enabled in settings)
        val settings = settingsRepository.settings.first()

        // Check device status — block clock-in if not active
        if (settings.deviceStatus != "active") {
            val statusMessage = when (settings.deviceStatus) {
                "suspended" -> "Device suspended. Contact HR to reactivate."
                "pending" -> "Device pending activation. Contact HR."
                "decommissioned" -> "Device decommissioned. Contact HR for replacement."
                else -> "Device is ${settings.deviceStatus}. Contact HR."
            }
            _uiState.value = _uiState.value.copy(
                errorMessage = statusMessage,
                faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.IDLE
            )
            soundManager.play(SoundManager.Sound.VERIFICATION_FAILED)
            faceDetectionPaused = false
            viewModelScope.launch {
                delay(5000)
                _uiState.value = _uiState.value.copy(errorMessage = null)
            }
            return
        }

        val (latitude, longitude) = if (settings.requireGeofence) {
            getCurrentLocation()
        } else {
            Pair(null, null)
        }

        // Local geofence check (immediate feedback, works offline)
        if (settings.requireGeofence && latitude != null && longitude != null &&
            employee.locationLat != null && employee.locationLng != null) {
            val distance = haversineDistance(
                employee.locationLat, employee.locationLng,
                latitude, longitude
            )
            val radius = employee.locationRadius ?: 100.0
            if (distance > radius) {
                _uiState.value = _uiState.value.copy(
                    errorMessage = "Outside geofence (${String.format("%.0f", distance)}m > ${String.format("%.0f", radius)}m)",
                    faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.IDLE
                )
                soundManager.play(SoundManager.Sound.VERIFICATION_FAILED)
                faceDetectionPaused = false // re-enable face detection
                viewModelScope.launch {
                    delay(5000)
                    _uiState.value = _uiState.value.copy(errorMessage = null)
                }
                return
            }
        }

        // Record the clock event with location
        val result = clockEventRepository.recordEvent(
            employee = employee,
            latitude = latitude,
            longitude = longitude
        )

        result.onSuccess { event ->
            _uiState.value = _uiState.value.copy(
                faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.MATCHED,
                showConfirmation = true,
                showNotRecognized = false,
                confirmedEmployeeName = employee.displayName ?: employee.fullName,
                confirmedFirstName = employee.firstName,
                confirmedLastName = employee.lastName,
                confirmedProfilePictureUrl = employee.profilePictureUrl,
                confirmedCompanyName = employee.companyName,
                confirmedEventType = event.eventType,
                confirmedTime = now
            )

            // Refresh pending sync count after recording an event
            loadPendingSyncCount()

            // Play sound effect based on event type
            if (event.eventType == "check-in") {
                soundManager.play(SoundManager.Sound.WELCOME)
            } else {
                soundManager.play(SoundManager.Sound.GOODBYE)
            }

            // Auto-dismiss after 3 seconds
            delay(3000)
            _uiState.value = _uiState.value.copy(
                showConfirmation = false,
                faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.IDLE
            )
            // Reset cooldown and re-enable face detection
            lastProcessedTime = System.currentTimeMillis()
            faceDetectionPaused = false
        }.onFailure { e ->
            _uiState.value = _uiState.value.copy(
                errorMessage = e.message ?: "Failed to record event",
                showNotRecognized = false,
                faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.IDLE
            )
            faceDetectionPaused = false
            // Auto-dismiss error after 5 seconds
            viewModelScope.launch {
                delay(5000)
                _uiState.value = _uiState.value.copy(errorMessage = null)
            }
        }
    }

    fun showPinEntry() {
        resetIdleTimer()
        notRecognizedTimer?.cancel()
        faceDetectionPaused = true // pause face detection while PIN entry is open
        _uiState.value = _uiState.value.copy(
            showNotRecognized = false,
            showPinEntry = true,
            pinCode = "",
            pinError = null
        )
    }

    fun updatePinCode(digit: String) {
        val current = _uiState.value.pinCode
        if (current.length < 6) {
            _uiState.value = _uiState.value.copy(pinCode = current + digit, pinError = null)
        }
    }

    fun deletePinDigit() {
        val current = _uiState.value.pinCode
        if (current.isNotEmpty()) {
            _uiState.value = _uiState.value.copy(pinCode = current.dropLast(1))
        }
    }

    fun dismissPinEntry() {
        faceDetectionPaused = false // re-enable face detection
        _uiState.value = _uiState.value.copy(showPinEntry = false, pinCode = "", pinError = null)
    }

    fun verifyPin() {
        val pin = _uiState.value.pinCode
        if (pin.length < 4) {
            _uiState.value = _uiState.value.copy(pinError = "Enter at least 4 digits")
            return
        }

        _uiState.value = _uiState.value.copy(pinVerifying = true, pinError = null)

        viewModelScope.launch {
            try {
                val baseUrl = settingsRepository.settings.first().baseUrl
                val normalizedUrl = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
                val token = settingsRepository.getAuthToken()
                val client = OkHttpClient.Builder()
                    .addInterceptor { chain ->
                        val request = chain.request().newBuilder()
                            .header("Authorization", "Bearer $token")
                            .header("Accept", "application/json")
                            .build()
                        chain.proceed(request)
                    }
                    .connectTimeout(15, TimeUnit.SECONDS)
                    .build()
                val retrofit = Retrofit.Builder()
                    .baseUrl(normalizedUrl)
                    .client(client)
                    .addConverterFactory(GsonConverterFactory.create())
                    .build()
                val service = retrofit.create(KioskApiService::class.java)

                // Only check enrolled employees (those likely to use the kiosk)
                val employees = employeeRepository.getAllActiveWithEmbeddings()
                for (employee in employees) {
                    val response = service.pinVerify(
                        PinVerifyRequest(employeeNumber = employee.employeeNumber, pin = pin)
                    )
                    if (response.isSuccessful && response.body()?.success == true) {
                        // PIN matched — dismiss PIN overlay first, then show confirmation
                        _uiState.value = _uiState.value.copy(
                            showPinEntry = false,
                            pinCode = "",
                            pinVerifying = false
                        )
                        // Brief delay so user sees the overlay close before hearing the sound
                        delay(300)
                        onEmployeeRecognized(employee)
                        return@launch
                    }
                }

                _uiState.value = _uiState.value.copy(
                    pinVerifying = false,
                    pinError = "Invalid PIN. Please try again."
                )
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(
                    pinVerifying = false,
                    pinError = "Error: ${e.message}"
                )
            }
        }
    }

    fun dismissError() {
        _uiState.value = _uiState.value.copy(errorMessage = null)
    }

    fun refreshDeviceStatus() {
        checkDeviceStatus()
    }

    private fun dismissNotRecognized() {
        notRecognizedTimer?.cancel()
        faceDetectionPaused = false
        _uiState.value = _uiState.value.copy(
            showNotRecognized = false,
            faceGuideState = com.widelyhr.kiosk.ui.components.FaceGuideState.IDLE
        )
        lastProcessedTime = System.currentTimeMillis()
    }

    override fun onCleared() {
        super.onCleared()
        notRecognizedTimer?.cancel()
        idleTimer?.cancel()
        soundManager.release()
    }
}
