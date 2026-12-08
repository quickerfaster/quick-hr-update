package com.widelyhr.kiosk.ui.admin

import android.content.Context
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.widelyhr.kiosk.data.network.KioskApiService
import com.widelyhr.kiosk.util.SoundManager
import com.widelyhr.kiosk.data.repository.ClockEventRepository
import com.widelyhr.kiosk.data.repository.EmployeeRepository
import com.widelyhr.kiosk.data.repository.SettingsRepository
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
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

data class SettingsUiState(
    val serverUrl: String = "",
    val kioskMode: Boolean = true,
    val autoClockOut: Boolean = false,
    val requireGeofence: Boolean = false,
    val soundEnabled: Boolean = true,
    val faceMatchThreshold: Float = 0.65f,
    val lastSyncTime: String = "Never",
    val isSyncing: Boolean = false,
    val appVersion: String = "1.0.0",
    val deviceId: String = "",
    val companyName: String = "",
    val employeeCount: Int = 0,
    val pendingEventCount: Int = 0,
    val syncMessage: String? = null
)

@HiltViewModel
class SettingsViewModel @Inject constructor(
    private val settingsRepository: SettingsRepository,
    private val employeeRepository: EmployeeRepository,
    private val clockEventRepository: ClockEventRepository,
    @ApplicationContext private val context: Context
) : ViewModel() {

    private val _uiState = MutableStateFlow(SettingsUiState())
    val uiState: StateFlow<SettingsUiState> = _uiState.asStateFlow()

    init {
        loadSettings()
    }

    private fun loadSettings() {
        viewModelScope.launch {
            // Reactive collection — picks up heartbeat config changes live
            settingsRepository.settings.collect { settings ->
                val lastSync = settings.lastEmployeeSync
                val lastSyncStr = if (lastSync > 0) {
                    SimpleDateFormat("MMM d, h:mm a", Locale.getDefault()).format(Date(lastSync))
                } else "Never"

                _uiState.value = _uiState.value.copy(
                    serverUrl = settings.baseUrl,
                    kioskMode = settings.kioskMode,
                    autoClockOut = settings.autoClockOutEnabled,
                    requireGeofence = settings.requireGeofence,
                    soundEnabled = settings.soundEnabled,
                    faceMatchThreshold = settings.faceMatchThreshold,
                    lastSyncTime = lastSyncStr,
                    appVersion = settings.appVersion,
                    deviceId = settings.deviceId,
                    companyName = settings.companyName
                )
            }
        }

        // Load counts once
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(
                employeeCount = employeeRepository.getActiveCount(),
                pendingEventCount = clockEventRepository.getPendingCount()
            )
        }
    }

    fun updateServerUrl(url: String) {
        _uiState.value = _uiState.value.copy(serverUrl = url)
        viewModelScope.launch { settingsRepository.saveBaseUrl(url) }
    }

    fun updateKioskMode(enabled: Boolean) {
        _uiState.value = _uiState.value.copy(kioskMode = enabled)
        viewModelScope.launch { settingsRepository.updateKioskMode(enabled) }
    }

    fun updateAutoClockOut(enabled: Boolean) {
        _uiState.value = _uiState.value.copy(autoClockOut = enabled)
        viewModelScope.launch {
            settingsRepository.updateAutoClockOut(enabled)
        }
    }

    fun updateRequireGeofence(enabled: Boolean) {
        _uiState.value = _uiState.value.copy(requireGeofence = enabled)
        viewModelScope.launch { settingsRepository.updateRequireGeofence(enabled) }
    }

    fun updateSoundEnabled(enabled: Boolean) {
        _uiState.value = _uiState.value.copy(soundEnabled = enabled)
        SoundManager.isMuted = !enabled
        viewModelScope.launch { settingsRepository.updateSoundEnabled(enabled) }
    }

    fun updateFaceMatchThreshold(threshold: Float) {
        _uiState.value = _uiState.value.copy(faceMatchThreshold = threshold)
        viewModelScope.launch { settingsRepository.updateFaceMatchThreshold(threshold) }
    }

    fun syncEmployees() {
        _uiState.value = _uiState.value.copy(isSyncing = true, syncMessage = null)
        viewModelScope.launch {
            // Build a fresh API service with the current server URL
            val settings = settingsRepository.settings.first()
            val baseUrl = settings.baseUrl
            val token = settings.authToken
            val normalizedUrl = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
            val client = OkHttpClient.Builder()
                .addInterceptor { chain ->
                    val request = chain.request().newBuilder()
                        .header("Authorization", "Bearer $token")
                        .header("Accept", "application/json")
                        .build()
                    chain.proceed(request)
                }
                .connectTimeout(30, TimeUnit.SECONDS)
                .readTimeout(30, TimeUnit.SECONDS)
                .build()
            val retrofit = Retrofit.Builder()
                .baseUrl(normalizedUrl)
                .client(client)
                .addConverterFactory(GsonConverterFactory.create())
                .build()
            val freshService = retrofit.create(KioskApiService::class.java)

            val result = employeeRepository.syncFromServer(freshService)
            kotlinx.coroutines.delay(500) // ensure spinner is visible
            result.onSuccess { count ->
                settingsRepository.updateLastEmployeeSync()
                _uiState.value = _uiState.value.copy(
                    isSyncing = false,
                    syncMessage = "Downloaded $count employees",
                    employeeCount = count,
                    lastSyncTime = SimpleDateFormat("MMM d, h:mm a", Locale.getDefault()).format(Date())
                )
            }.onFailure { e ->
                _uiState.value = _uiState.value.copy(
                    isSyncing = false,
                    syncMessage = "Sync failed: ${e.message}"
                )
            }
        }
    }

    fun syncClockEvents() {
        _uiState.value = _uiState.value.copy(isSyncing = true, syncMessage = null)
        viewModelScope.launch {
            val settings = settingsRepository.settings.first()
            val baseUrl = settings.baseUrl
            val token = settings.authToken
            val normalizedUrl = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
            val client = OkHttpClient.Builder()
                .addInterceptor { chain ->
                    val request = chain.request().newBuilder()
                        .header("Authorization", "Bearer $token")
                        .header("Accept", "application/json")
                        .build()
                    chain.proceed(request)
                }
                .connectTimeout(30, TimeUnit.SECONDS)
                .readTimeout(30, TimeUnit.SECONDS)
                .build()
            val retrofit = Retrofit.Builder()
                .baseUrl(normalizedUrl)
                .client(client)
                .addConverterFactory(GsonConverterFactory.create())
                .build()
            val freshService = retrofit.create(KioskApiService::class.java)

            val result = clockEventRepository.syncPendingEvents(freshService)
            kotlinx.coroutines.delay(500) // ensure spinner is visible
            result.onSuccess { count ->
                _uiState.value = _uiState.value.copy(
                    isSyncing = false,
                    syncMessage = "Synced $count events",
                    pendingEventCount = clockEventRepository.getPendingCount()
                )
            }.onFailure { e ->
                _uiState.value = _uiState.value.copy(
                    isSyncing = false,
                    syncMessage = "Sync failed: ${e.message}"
                )
            }
        }
    }

    fun forceAutoClockOut() {
        _uiState.value = _uiState.value.copy(isSyncing = true, syncMessage = null)
        viewModelScope.launch {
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

                _uiState.value = _uiState.value.copy(
                    isSyncing = false,
                    syncMessage = "Auto clock-out: $clockedOut employees"
                )
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(
                    isSyncing = false,
                    syncMessage = "Auto clock-out failed: ${e.message}"
                )
            }
        }
    }

    fun clearLocalData() {
        viewModelScope.launch {
            employeeRepository.deleteAll()
            clockEventRepository.deleteAll()
            _uiState.value = _uiState.value.copy(
                employeeCount = 0,
                pendingEventCount = 0,
                syncMessage = "Local data cleared"
            )
        }
    }
}
