package com.widelyhr.kiosk.data.repository

import android.content.Context
import android.content.SharedPreferences
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey
import com.google.gson.Gson
import com.google.gson.reflect.TypeToken
import com.widelyhr.kiosk.data.model.AppSettings
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import java.util.UUID
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class SettingsRepository @Inject constructor(
    @ApplicationContext private val context: Context
) {
    private val gson = Gson()

    // Encrypted storage for sensitive data
    private val masterKey = MasterKey.Builder(context)
        .setKeyScheme(MasterKey.KeyScheme.AES256_GCM)
        .build()

    private val encryptedPrefs: SharedPreferences = EncryptedSharedPreferences.create(
        context,
        "widelyhr_kiosk_secure_prefs",
        masterKey,
        EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
        EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM
    )

    // Regular prefs for non-sensitive data
    private val regularPrefs: SharedPreferences =
        context.getSharedPreferences("widelyhr_kiosk_prefs", Context.MODE_PRIVATE)

    private val _settings = MutableStateFlow(loadSettings())
    val settings: StateFlow<AppSettings> = _settings.asStateFlow()

    private fun loadSettings(): AppSettings {
        val deviceId = regularPrefs.getString(KEY_DEVICE_ID, null) ?: run {
            val newId = UUID.randomUUID().toString()
            regularPrefs.edit().putString(KEY_DEVICE_ID, newId).apply()
            newId
        }

        return AppSettings(
            baseUrl = regularPrefs.getString(KEY_BASE_URL, "https://agriwatts-demo.quickerfaster.com") ?: "https://agriwatts-demo.quickerfaster.com",
            authToken = encryptedPrefs.getString(KEY_AUTH_TOKEN, "") ?: "",
            authTokenExpiry = regularPrefs.getLong(KEY_AUTH_TOKEN_EXPIRY, 0),
            companyId = regularPrefs.getString(KEY_COMPANY_ID, "") ?: "",
            companyName = regularPrefs.getString(KEY_COMPANY_NAME, "") ?: "",
            devicePinHash = encryptedPrefs.getString(KEY_DEVICE_PIN_HASH, "") ?: "",
            adminEmail = regularPrefs.getString(KEY_ADMIN_EMAIL, "") ?: "",
            kioskMode = regularPrefs.getBoolean(KEY_KIOSK_MODE, true),
            isSetupComplete = regularPrefs.getBoolean(KEY_IS_SETUP_COMPLETE, false),
            syncIntervalMinutes = regularPrefs.getInt(KEY_SYNC_INTERVAL, 15),
            lastEmployeeSync = regularPrefs.getLong(KEY_LAST_EMPLOYEE_SYNC, 0),
            faceMatchThreshold = regularPrefs.getFloat(KEY_FACE_MATCH_THRESHOLD, 0.65f),
            autoClockOutEnabled = regularPrefs.getBoolean(KEY_AUTO_CLOCK_OUT, false),
            soundEnabled = regularPrefs.getBoolean(KEY_SOUND_ENABLED, true),
            faceEnrollmentGracePeriodMinutes = regularPrefs.getInt(KEY_GRACE_PERIOD, 30),
            deviceId = deviceId,
            deviceName = regularPrefs.getString(KEY_DEVICE_NAME, "WidelyHR Kiosk") ?: "WidelyHR Kiosk",
            deviceModel = android.os.Build.MODEL,
            appVersion = "1.0.0",
            requireGeofence = regularPrefs.getBoolean(KEY_REQUIRE_GEOFENCE, false),
            allowedClockMethods = getStringList(KEY_ALLOWED_CLOCK_METHODS, listOf("face", "pin")),
            configVersion = regularPrefs.getInt(KEY_CONFIG_VERSION, 0),
            deviceStatus = regularPrefs.getString(KEY_DEVICE_STATUS, "active") ?: "active"
        )
    }

    private fun saveSettings(settings: AppSettings) {
        regularPrefs.edit().apply {
            putString(KEY_BASE_URL, settings.baseUrl)
            putLong(KEY_AUTH_TOKEN_EXPIRY, settings.authTokenExpiry)
            putString(KEY_COMPANY_ID, settings.companyId)
            putString(KEY_COMPANY_NAME, settings.companyName)
            putString(KEY_ADMIN_EMAIL, settings.adminEmail)
            putBoolean(KEY_KIOSK_MODE, settings.kioskMode)
            putBoolean(KEY_IS_SETUP_COMPLETE, settings.isSetupComplete)
            putInt(KEY_SYNC_INTERVAL, settings.syncIntervalMinutes)
            putLong(KEY_LAST_EMPLOYEE_SYNC, settings.lastEmployeeSync)
            putFloat(KEY_FACE_MATCH_THRESHOLD, settings.faceMatchThreshold)
            putBoolean(KEY_AUTO_CLOCK_OUT, settings.autoClockOutEnabled)
            putBoolean(KEY_SOUND_ENABLED, settings.soundEnabled)
            putInt(KEY_GRACE_PERIOD, settings.faceEnrollmentGracePeriodMinutes)
            putString(KEY_DEVICE_NAME, settings.deviceName)
            putBoolean(KEY_REQUIRE_GEOFENCE, settings.requireGeofence)
            putString(KEY_ALLOWED_CLOCK_METHODS, gson.toJson(settings.allowedClockMethods))
            putInt(KEY_CONFIG_VERSION, settings.configVersion)
            putString(KEY_DEVICE_STATUS, settings.deviceStatus)
            apply()
        }

        encryptedPrefs.edit().apply {
            putString(KEY_AUTH_TOKEN, settings.authToken)
            putString(KEY_DEVICE_PIN_HASH, settings.devicePinHash)
            apply()
        }

        _settings.value = settings
    }

    // --- Individual getters/setters ---

    suspend fun getBaseUrl(): String = _settings.value.baseUrl
    suspend fun getAuthToken(): String = _settings.value.authToken
    suspend fun isSetupComplete(): Boolean = _settings.value.isSetupComplete
    suspend fun getDeviceId(): String = _settings.value.deviceId
    suspend fun getDeviceName(): String = _settings.value.deviceName
    suspend fun getCompanyId(): String = _settings.value.companyId
    suspend fun getFaceMatchThreshold(): Float = _settings.value.faceMatchThreshold
    suspend fun getDevicePinHash(): String = _settings.value.devicePinHash
    suspend fun isKioskMode(): Boolean = _settings.value.kioskMode

    suspend fun saveBaseUrl(url: String) {
        // Ensure the URL always has a scheme — OkHttp requires it
        val normalized = if (!url.startsWith("http://") && !url.startsWith("https://")) {
            "https://$url"
        } else {
            url
        }
        saveSettings(_settings.value.copy(baseUrl = normalized))
    }

    suspend fun saveAuthToken(token: String, expiry: Long = 0) {
        saveSettings(_settings.value.copy(authToken = token, authTokenExpiry = expiry))
    }

    suspend fun saveCompanyInfo(companyId: String, companyName: String) {
        saveSettings(_settings.value.copy(companyId = companyId, companyName = companyName))
    }

    suspend fun saveDevicePin(pinHash: String) {
        saveSettings(_settings.value.copy(devicePinHash = pinHash))
    }

    suspend fun markSetupComplete() {
        saveSettings(_settings.value.copy(isSetupComplete = true))
    }

    suspend fun saveKioskConfig(config: com.widelyhr.kiosk.data.network.dto.KioskConfig) {
        saveSettings(_settings.value.copy(
            syncIntervalMinutes = config.syncIntervalMinutes,
            faceMatchThreshold = config.faceMatchThreshold,
            requireGeofence = config.requireGeofence,
            allowedClockMethods = config.allowedClockMethods ?: listOf("face", "pin"),
            kioskMode = config.kioskModeEnabled,
            isMultiCompany = config.isMultiCompany
        ))
    }

    suspend fun updateLastEmployeeSync() {
        saveSettings(_settings.value.copy(lastEmployeeSync = System.currentTimeMillis()))
    }

    suspend fun updateFaceMatchThreshold(threshold: Float) {
        saveSettings(_settings.value.copy(faceMatchThreshold = threshold))
    }

    suspend fun updateSyncInterval(minutes: Int) {
        saveSettings(_settings.value.copy(syncIntervalMinutes = minutes))
    }

    suspend fun updateKioskMode(enabled: Boolean) {
        saveSettings(_settings.value.copy(kioskMode = enabled))
    }

    suspend fun updateSoundEnabled(enabled: Boolean) {
        saveSettings(_settings.value.copy(soundEnabled = enabled))
    }

    suspend fun updateAutoClockOut(enabled: Boolean) {
        saveSettings(_settings.value.copy(autoClockOutEnabled = enabled))
    }

    suspend fun updateRequireGeofence(enabled: Boolean) {
        saveSettings(_settings.value.copy(requireGeofence = enabled))
    }

    suspend fun updateDeviceStatus(status: String) {
        saveSettings(_settings.value.copy(deviceStatus = status))
    }

    suspend fun updateConfigVersion(version: Int) {
        saveSettings(_settings.value.copy(configVersion = version))
    }

    suspend fun clearAll() {
        regularPrefs.edit().clear().apply()
        encryptedPrefs.edit().clear().apply()
        _settings.value = AppSettings()
    }

    private fun getStringList(key: String, default: List<String>): List<String> {
        val json = regularPrefs.getString(key, null) ?: return default
        return try {
            gson.fromJson(json, object : TypeToken<List<String>>() {}.type)
        } catch (e: Exception) {
            default
        }
    }

    companion object {
        private const val KEY_BASE_URL = "base_url"
        private const val KEY_AUTH_TOKEN = "auth_token"
        private const val KEY_AUTH_TOKEN_EXPIRY = "auth_token_expiry"
        private const val KEY_COMPANY_ID = "company_id"
        private const val KEY_COMPANY_NAME = "company_name"
        private const val KEY_DEVICE_PIN_HASH = "device_pin_hash"
        private const val KEY_ADMIN_EMAIL = "admin_email"
        private const val KEY_KIOSK_MODE = "kiosk_mode"
        private const val KEY_IS_SETUP_COMPLETE = "is_setup_complete"
        private const val KEY_SYNC_INTERVAL = "sync_interval"
        private const val KEY_LAST_EMPLOYEE_SYNC = "last_employee_sync"
        private const val KEY_FACE_MATCH_THRESHOLD = "face_match_threshold"
        private const val KEY_AUTO_CLOCK_OUT = "auto_clock_out"
        private const val KEY_GRACE_PERIOD = "grace_period"
        private const val KEY_DEVICE_ID = "device_id"
        private const val KEY_DEVICE_NAME = "device_name"
        private const val KEY_REQUIRE_GEOFENCE = "require_geofence"
        private const val KEY_ALLOWED_CLOCK_METHODS = "allowed_clock_methods"
        private const val KEY_CONFIG_VERSION = "config_version"
        private const val KEY_DEVICE_STATUS = "device_status"
        private const val KEY_SOUND_ENABLED = "sound_enabled"
    }
}
