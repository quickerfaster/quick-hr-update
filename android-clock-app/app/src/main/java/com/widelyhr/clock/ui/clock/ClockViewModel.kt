package com.widelyhr.clock.ui.clock

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.util.Base64
import androidx.core.content.ContextCompat
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.google.android.gms.location.FusedLocationProviderClient
import com.google.android.gms.location.LocationServices
import com.widelyhr.clock.data.model.ClockPolicies
import com.widelyhr.clock.data.network.dto.TimelineEvent
import com.widelyhr.clock.data.repository.ClockRepository
import com.widelyhr.clock.data.repository.SettingsRepository
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.tasks.await
import java.security.MessageDigest
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale
import javax.inject.Inject

data class ClockUiState(
    val employeeDisplayName: String = "",
    val employeeNumber: String = "",
    val employeeProfilePictureUrl: String? = null,
    val clockStatus: String = "clocked_out", // "clocked_in", "clocked_out", "on_break"
    val clockTimeLabel: String = "Not clocked in",
    val elapsedDuration: String = "",
    val breakDuration: String = "",
    val isSubmitting: Boolean = false,
    val error: String? = null,
    val successMessage: String? = null,
    val timelineEvents: List<TimelineEvent> = emptyList(),
    val totalHours: String = "0.0",
    val attendanceStatus: String = "absent",
    val gpsStatus: String = "", // "GPS: Within office area" or warning
    val gpsEnabled: Boolean = false,
    val latitude: Double? = null,
    val longitude: Double? = null,
    val policies: ClockPolicies? = null,
    val showSettings: Boolean = false,
    val showPinEntry: Boolean = false,
    val pinEntry: String = "",
    val pinError: String? = null,
    val pendingAction: String? = null, // "clock_in", "clock_out", "break_start", "break_end"

    // ── Attendance History (full-screen) ──────────────────────────
    val showAttendanceHistory: Boolean = false,
    val historyEvents: List<TimelineEvent> = emptyList(),
    val historyLoading: Boolean = false,
    val historyError: String? = null,
    val historyFrom: String = "",
    val historyTo: String = "",
    val historyTotalHours: String = "0.0"
)

@HiltViewModel
class ClockViewModel @Inject constructor(
    @ApplicationContext private val context: Context,
    private val clockRepository: ClockRepository,
    private val settingsRepository: SettingsRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow(ClockUiState())
    val uiState: StateFlow<ClockUiState> = _uiState.asStateFlow()

    private val fusedLocationClient: FusedLocationProviderClient =
        LocationServices.getFusedLocationProviderClient(context)

    init {
        loadInitialData()
    }

    init {
        // Collect employee info reactively from DataStore
        viewModelScope.launch {
            settingsRepository.settingsFlow.collect { settings ->
                // Rewrite localhost URLs to use the app's configured base URL
                val picUrl = settings.employeeProfilePictureUrl?.let { url ->
                    if (url.startsWith("http://localhost") && settings.baseUrl.isNotBlank()) {
                        val baseHost = try {
                            java.net.URI(settings.baseUrl).let { uri ->
                                "${uri.scheme}://${uri.host}:${uri.port}"
                            }
                        } catch (_: Exception) { null }
                        if (baseHost != null) url.replace("http://localhost:8000", baseHost)
                        else url
                    } else url
                }

                _uiState.value = _uiState.value.copy(
                    employeeDisplayName = settings.employeeDisplayName,
                    employeeNumber = settings.employeeNumber,
                    employeeProfilePictureUrl = picUrl,
                    clockStatus = settings.lastClockStatus,
                    clockTimeLabel = if (settings.lastClockTime > 0) {
                        formatTimestamp(settings.lastClockTime)
                    } else "Not clocked in"
                )
            }
        }
    }

    private fun loadInitialData() {
        viewModelScope.launch {
            // Load policies
            clockRepository.getPolicies().onSuccess { policies ->
                _uiState.value = _uiState.value.copy(policies = policies)
            }

            // Load today's timeline
            loadTimeline()

            // Check GPS
            try {
                checkGpsStatus()
            } catch (_: Exception) {}
        }
    }

    fun loadTimeline() {
        viewModelScope.launch {
            val today = java.time.LocalDate.now().toString()
            // Limit to the last 5 events — the Clock screen shows a compact
            // preview; full history lives on the Attendance History screen.
            clockRepository.getTimeline(today, limit = 5).onSuccess { timeline ->
                _uiState.value = _uiState.value.copy(
                    timelineEvents = timeline.events,
                    totalHours = timeline.totalHours,
                    attendanceStatus = timeline.status
                )
            }
        }
    }

    // ── Attendance History ────────────────────────────────────────

    /**
     * Open the full-screen Attendance History view, defaulting to the
     * current month.
     */
    fun openAttendanceHistory() {
        val today = java.time.LocalDate.now()
        val from = today.withDayOfMonth(1).toString()
        val to = today.toString()

        _uiState.value = _uiState.value.copy(
            showAttendanceHistory = true,
            historyFrom = from,
            historyTo = to
        )
        loadHistory(from, to)
    }

    fun closeAttendanceHistory() {
        _uiState.value = _uiState.value.copy(showAttendanceHistory = false)
    }

    /**
     * Reload history for a new date range (inclusive).
     */
    fun setHistoryRange(from: String, to: String) {
        _uiState.value = _uiState.value.copy(historyFrom = from, historyTo = to)
        loadHistory(from, to)
    }

    private fun loadHistory(from: String, to: String) {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(historyLoading = true, historyError = null)

            clockRepository.getTimelineRange(from, to).fold(
                onSuccess = { timeline ->
                    _uiState.value = _uiState.value.copy(
                        historyLoading = false,
                        historyEvents = timeline.events,
                        historyTotalHours = timeline.totalHours
                    )
                },
                onFailure = { e ->
                    _uiState.value = _uiState.value.copy(
                        historyLoading = false,
                        historyError = e.message ?: "Failed to load attendance history"
                    )
                }
            )
        }
    }

    private fun checkGpsStatus() {
        viewModelScope.launch {
            val hasPermission = ContextCompat.checkSelfPermission(
                context, Manifest.permission.ACCESS_FINE_LOCATION
            ) == PackageManager.PERMISSION_GRANTED

            if (hasPermission) {
                try {
                    val location = fusedLocationClient.lastLocation.await()
                    if (location != null) {
                        _uiState.value = _uiState.value.copy(
                            gpsEnabled = true,
                            gpsStatus = "GPS: Available",
                            latitude = location.latitude,
                            longitude = location.longitude
                        )
                    } else {
                        _uiState.value = _uiState.value.copy(
                            gpsStatus = "GPS: Signal weak"
                        )
                    }
                } catch (e: Exception) {
                    _uiState.value = _uiState.value.copy(
                        gpsStatus = "GPS: Not available"
                    )
                }
            } else {
                _uiState.value = _uiState.value.copy(
                    gpsStatus = "GPS: Permission needed"
                )
            }
        }
    }

    fun requestGpsPermission() {
        // This is called from the screen when the user needs to enable GPS
        // The screen handles the permission request and calls back
    }

    fun onGpsPermissionGranted() {
        checkGpsStatus()
    }

    // Clock in/out actions — all require PIN verification first
    fun requestClockIn() {
        if (_uiState.value.policies?.gpsRequired == true && !_uiState.value.gpsEnabled) {
            _uiState.value = _uiState.value.copy(
                error = "Please enable GPS to clock in"
            )
            return
        }
        _uiState.value = _uiState.value.copy(
            showPinEntry = true,
            pinEntry = "",
            pinError = null,
            pendingAction = "clock_in"
        )
    }

    fun requestClockOut() {
        _uiState.value = _uiState.value.copy(
            showPinEntry = true,
            pinEntry = "",
            pinError = null,
            pendingAction = "clock_out"
        )
    }

    fun requestBreakStart() {
        _uiState.value = _uiState.value.copy(
            showPinEntry = true,
            pinEntry = "",
            pinError = null,
            pendingAction = "break_start"
        )
    }

    fun requestBreakEnd() {
        _uiState.value = _uiState.value.copy(
            showPinEntry = true,
            pinEntry = "",
            pinError = null,
            pendingAction = "break_end"
        )
    }

    fun onPinDigitEntered(digit: String) {
        val current = _uiState.value.pinEntry
        if (current.length < 4) {
            _uiState.value = _uiState.value.copy(pinEntry = current + digit, pinError = null)
        }
    }

    fun onPinBackspace() {
        val current = _uiState.value.pinEntry
        if (current.isNotEmpty()) {
            _uiState.value = _uiState.value.copy(pinEntry = current.dropLast(1))
        }
    }

    fun confirmPin() {
        val pin = _uiState.value.pinEntry
        val pendingAction = _uiState.value.pendingAction ?: return

        viewModelScope.launch {
            val savedPin = settingsRepository.getPinCode()
            val hashedInput = hashPin(pin)

            if (savedPin.isBlank() || hashedInput == savedPin) {
                // PIN verified, proceed with action
                _uiState.value = _uiState.value.copy(showPinEntry = false, pinEntry = "")
                executeAction(pendingAction)
            } else {
                _uiState.value = _uiState.value.copy(pinError = "Incorrect PIN")
            }
        }
    }

    fun cancelPinEntry() {
        _uiState.value = _uiState.value.copy(
            showPinEntry = false,
            pinEntry = "",
            pinError = null,
            pendingAction = null
        )
    }

    private fun executeAction(action: String) {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isSubmitting = true, error = null)

            val eventType = when (action) {
                "clock_in" -> "check-in"
                "clock_out" -> "check-out"
                "break_start" -> "break_start"
                "break_end" -> "break_end"
                else -> return@launch
            }

            // Get current GPS location
            var lat: Double? = _uiState.value.latitude
            var lng: Double? = _uiState.value.longitude

            if (_uiState.value.policies?.gpsRequired == true) {
                try {
                    val hasPermission = ContextCompat.checkSelfPermission(
                        context, Manifest.permission.ACCESS_FINE_LOCATION
                    ) == PackageManager.PERMISSION_GRANTED
                    if (hasPermission) {
                        val location = fusedLocationClient.lastLocation.await()
                        lat = location?.latitude
                        lng = location?.longitude
                    }
                } catch (_: Exception) {}
            }

            val result = clockRepository.submitClockEvent(eventType, lat, lng)

            result.fold(
                onSuccess = {
                    val now = System.currentTimeMillis()
                    val newStatus = when (action) {
                        "clock_in" -> "clocked_in"
                        "clock_out" -> "clocked_out"
                        "break_start" -> "on_break"
                        "break_end" -> "clocked_in"
                        else -> _uiState.value.clockStatus
                    }

                    settingsRepository.saveLastClockStatus(newStatus)
                    settingsRepository.saveLastClockTime(now)

                    if (action == "break_start") {
                        settingsRepository.saveBreakStartTime(now)
                    }

                    val message = when (action) {
                        "clock_in" -> "Clocked in at ${formatTime(now)}"
                        "clock_out" -> "Clocked out at ${formatTime(now)}"
                        "break_start" -> "Break started at ${formatTime(now)}"
                        "break_end" -> "Break ended at ${formatTime(now)}"
                        else -> "Done!"
                    }

                    _uiState.value = _uiState.value.copy(
                        isSubmitting = false,
                        clockStatus = newStatus,
                        clockTimeLabel = formatTimestamp(now),
                        successMessage = message
                    )

                    // Refresh timeline
                    loadTimeline()
                },
                onFailure = { e ->
                    _uiState.value = _uiState.value.copy(
                        isSubmitting = false,
                        error = e.message ?: "Failed to record clock event"
                    )
                }
            )
        }
    }

    fun dismissSuccessMessage() {
        _uiState.value = _uiState.value.copy(successMessage = null)
    }

    fun dismissError() {
        _uiState.value = _uiState.value.copy(error = null)
    }

    fun toggleSettings() {
        _uiState.value = _uiState.value.copy(showSettings = !_uiState.value.showSettings)
    }

    fun logout() {
        viewModelScope.launch {
            settingsRepository.clearAuthData()
            // MainActivity will detect blank token and show LoginScreen
        }
    }

    private fun formatTimestamp(millis: Long): String {
        if (millis == 0L) return ""
        val formatter = DateTimeFormatter.ofPattern("h:mm a", Locale.getDefault())
        return formatter.format(Instant.ofEpochMilli(millis).atZone(ZoneId.systemDefault()))
    }

    private fun formatTime(millis: Long): String {
        return formatTimestamp(millis)
    }

    private fun hashPin(pin: String): String {
        val digest = MessageDigest.getInstance("SHA-256")
        val hash = digest.digest(pin.toByteArray())
        return Base64.encodeToString(hash, Base64.NO_WRAP)
    }
}
