package com.widelyhr.kiosk.sync

import android.util.Log
import com.widelyhr.kiosk.data.repository.EmployeeRepository
import com.widelyhr.kiosk.data.repository.SettingsRepository
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class EmployeeSyncManager @Inject constructor(
    private val employeeRepository: EmployeeRepository,
    private val settingsRepository: SettingsRepository
) {

    fun syncIfNeeded() {
        CoroutineScope(Dispatchers.IO).launch {
            try {
                val lastSync = settingsRepository.settings.value.lastEmployeeSync
                val now = System.currentTimeMillis()
                val intervalMs = settingsRepository.settings.value.syncIntervalMinutes * 60 * 1000L

                if (now - lastSync > intervalMs) {
                    Log.d(TAG, "Starting employee sync...")
                    val result = employeeRepository.syncFromServer()
                    result.onSuccess { count ->
                        settingsRepository.updateLastEmployeeSync()
                        Log.d(TAG, "Employee sync complete: $count employees")
                    }.onFailure { e ->
                        Log.e(TAG, "Employee sync failed: ${e.message}", e)
                    }
                }
            } catch (e: Exception) {
                Log.e(TAG, "Employee sync error: ${e.message}", e)
            }
        }
    }

    companion object {
        private const val TAG = "EmployeeSyncManager"
    }
}
