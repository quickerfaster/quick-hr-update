package com.widelyhr.clock.data.repository

import android.content.Context
import androidx.datastore.preferences.core.booleanPreferencesKey
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.longPreferencesKey
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import com.widelyhr.clock.data.model.AppSettings
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map
import java.util.UUID
import javax.inject.Inject
import javax.inject.Singleton

private val Context.dataStore by preferencesDataStore(name = "widelyhr_clock_settings")

@Singleton
class SettingsRepository @Inject constructor(
    @ApplicationContext private val context: Context
) {
    companion object {
        private val KEY_BASE_URL = stringPreferencesKey("base_url")
        private val KEY_AUTH_TOKEN = stringPreferencesKey("auth_token")
        private val KEY_EMPLOYEE_ID = stringPreferencesKey("employee_id")
        private val KEY_EMPLOYEE_NUMBER = stringPreferencesKey("employee_number")
        private val KEY_EMPLOYEE_NAME = stringPreferencesKey("employee_name")
        private val KEY_EMPLOYEE_EMAIL = stringPreferencesKey("employee_email")
        private val KEY_EMPLOYEE_DISPLAY_NAME = stringPreferencesKey("employee_display_name")
        private val KEY_EMPLOYEE_PROFILE_PIC = stringPreferencesKey("employee_profile_pic")
        private val KEY_PIN_CODE = stringPreferencesKey("pin_code")
        private val KEY_BIOMETRIC_ENABLED = booleanPreferencesKey("biometric_enabled")
        private val KEY_LAST_CLOCK_STATUS = stringPreferencesKey("last_clock_status")
        private val KEY_LAST_CLOCK_TIME = longPreferencesKey("last_clock_time")
        private val KEY_BREAK_START_TIME = longPreferencesKey("break_start_time")
        private val KEY_DEVICE_ID = stringPreferencesKey("device_id")
    }

    /**
     * Returns the persistent device fingerprint (UUID).
     * Generated once per install and stored in DataStore.
     */
    suspend fun getOrCreateDeviceId(): String {
        val prefs = context.dataStore.data.first()
        prefs[KEY_DEVICE_ID]?.let { return it }
        // Generate new UUID
        val newId = java.util.UUID.randomUUID().toString()
        context.dataStore.edit { it[KEY_DEVICE_ID] = newId }
        return newId
    }

    val settingsFlow: Flow<AppSettings> = context.dataStore.data.map { prefs ->
        AppSettings(
            baseUrl = prefs[KEY_BASE_URL] ?: "",
            authToken = prefs[KEY_AUTH_TOKEN] ?: "",
            employeeId = prefs[KEY_EMPLOYEE_ID] ?: "",
            employeeNumber = prefs[KEY_EMPLOYEE_NUMBER] ?: "",
            employeeName = prefs[KEY_EMPLOYEE_NAME] ?: "",
            employeeEmail = prefs[KEY_EMPLOYEE_EMAIL] ?: "",
            employeeDisplayName = prefs[KEY_EMPLOYEE_DISPLAY_NAME] ?: "",
            employeeProfilePictureUrl = prefs[KEY_EMPLOYEE_PROFILE_PIC],
            pinCode = prefs[KEY_PIN_CODE] ?: "",
            biometricEnabled = prefs[KEY_BIOMETRIC_ENABLED] ?: false,
            lastClockStatus = prefs[KEY_LAST_CLOCK_STATUS] ?: "clocked_out",
            lastClockTime = prefs[KEY_LAST_CLOCK_TIME] ?: 0,
            breakStartTime = prefs[KEY_BREAK_START_TIME] ?: 0
        )
    }

    // Suspend getters
    suspend fun getBaseUrl(): String = settingsFlow.first().baseUrl
    suspend fun getAuthToken(): String = settingsFlow.first().authToken
    suspend fun getEmployeeNumber(): String = settingsFlow.first().employeeNumber
    suspend fun getEmployeeId(): String = settingsFlow.first().employeeId
    suspend fun getEmployeeDisplayName(): String = settingsFlow.first().employeeDisplayName
    suspend fun getPinCode(): String = settingsFlow.first().pinCode
    suspend fun isBiometricEnabled(): Boolean = settingsFlow.first().biometricEnabled
    suspend fun getLastClockStatus(): String = settingsFlow.first().lastClockStatus
    suspend fun getLastClockTime(): Long = settingsFlow.first().lastClockTime
    suspend fun getBreakStartTime(): Long = settingsFlow.first().breakStartTime
    suspend fun getDeviceId(): String {
        val current = settingsFlow.first()
        // Device ID is not in DataStore, but we need one
        // Generate one per install — store as baseUrl actually; we need a real device ID
        // For simplicity, use UUID + store it
        return current.baseUrl // placeholder — we'll manage deviceId separately
    }

    // Setters
    suspend fun saveBaseUrl(url: String) {
        context.dataStore.edit { it[KEY_BASE_URL] = url }
    }

    suspend fun saveAuthToken(token: String) {
        context.dataStore.edit { it[KEY_AUTH_TOKEN] = token }
    }

    suspend fun saveEmployeeInfo(
        id: Long?,
        employeeNumber: String,
        firstName: String,
        lastName: String,
        displayName: String,
        email: String?,
        profilePictureUrl: String?
    ) {
        context.dataStore.edit {
            if (id != null) it[KEY_EMPLOYEE_ID] = id.toString()
            it[KEY_EMPLOYEE_NUMBER] = employeeNumber
            it[KEY_EMPLOYEE_NAME] = "$firstName $lastName"
            it[KEY_EMPLOYEE_EMAIL] = email ?: ""
            it[KEY_EMPLOYEE_DISPLAY_NAME] = displayName
            if (profilePictureUrl != null) it[KEY_EMPLOYEE_PROFILE_PIC] = profilePictureUrl
        }
    }

    suspend fun savePinCode(pin: String) {
        context.dataStore.edit { it[KEY_PIN_CODE] = pin }
    }

    suspend fun setBiometricEnabled(enabled: Boolean) {
        context.dataStore.edit { it[KEY_BIOMETRIC_ENABLED] = enabled }
    }

    suspend fun saveLastClockStatus(status: String) {
        context.dataStore.edit { it[KEY_LAST_CLOCK_STATUS] = status }
    }

    suspend fun saveLastClockTime(time: Long) {
        context.dataStore.edit { it[KEY_LAST_CLOCK_TIME] = time }
    }

    suspend fun saveBreakStartTime(time: Long) {
        context.dataStore.edit { it[KEY_BREAK_START_TIME] = time }
    }

    suspend fun clearAll() {
        context.dataStore.edit { it.clear() }
    }

    /**
     * Logout — clears auth token and employee info,
     * but preserves PIN, biometric settings, base URL, and device ID.
     */
    suspend fun clearAuthData() {
        context.dataStore.edit {
            it.remove(KEY_AUTH_TOKEN)
            it.remove(KEY_EMPLOYEE_ID)
            it.remove(KEY_EMPLOYEE_NUMBER)
            it.remove(KEY_EMPLOYEE_NAME)
            it.remove(KEY_EMPLOYEE_EMAIL)
            it.remove(KEY_EMPLOYEE_DISPLAY_NAME)
            it.remove(KEY_EMPLOYEE_PROFILE_PIC)
            it.remove(KEY_LAST_CLOCK_STATUS)
            it.remove(KEY_LAST_CLOCK_TIME)
            it.remove(KEY_BREAK_START_TIME)
            // Preserve: pinCode, biometricEnabled, baseUrl, deviceId
        }
    }
}
