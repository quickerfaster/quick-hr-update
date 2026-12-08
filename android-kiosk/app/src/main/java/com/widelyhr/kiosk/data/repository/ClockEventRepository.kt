package com.widelyhr.kiosk.data.repository

import com.widelyhr.kiosk.data.local.dao.ClockEventDao
import com.widelyhr.kiosk.data.local.entity.ClockEvent
import com.widelyhr.kiosk.data.local.entity.Employee
import com.widelyhr.kiosk.data.network.KioskApiService
import com.widelyhr.kiosk.data.network.dto.BatchRequest
import com.widelyhr.kiosk.data.network.dto.ClockEventRequest
import kotlinx.coroutines.flow.Flow
import java.util.TimeZone
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class ClockEventRepository @Inject constructor(
    private val clockEventDao: ClockEventDao,
    private val apiService: KioskApiService,
    private val settingsRepository: SettingsRepository
) {

    fun getRecentEvents(limit: Int = 20): Flow<List<ClockEvent>> =
        clockEventDao.getRecentEvents(limit)

    suspend fun getLastEventForEmployee(employeeId: Long) = clockEventDao.getLastEventForEmployee(employeeId)

    suspend fun recordEvent(
        employee: Employee,
        latitude: Double? = null,
        longitude: Double? = null,
        locationName: String? = null,
        notes: String? = null
    ): Result<ClockEvent> {
        val now = System.currentTimeMillis()

        // Determine event type: alternate check-in/check-out
        val lastEvent = clockEventDao.getLastEventForEmployee(employee.id)
        val eventType = if (lastEvent?.eventType == "check-in") "check-out" else "check-in"

        val deviceId = settingsRepository.getDeviceId()
        val deviceName = settingsRepository.getDeviceName()

        val event = ClockEvent(
            employeeId = employee.id,
            employeeNumber = employee.employeeNumber,
            employeeName = employee.fullName,
            profilePictureUrl = employee.profilePictureUrl,
            eventType = eventType,
            timestamp = now,
            deviceId = deviceId,
            deviceName = deviceName,
            latitude = latitude,
            longitude = longitude,
            locationName = locationName,
            timezone = TimeZone.getDefault().id,
            notes = notes,
            syncStatus = "pending"
        )

        clockEventDao.insert(event)

        // Try immediate sync
        try {
            val request = event.toRequest()
            android.util.Log.d("ClockEventRepo", "Syncing: ${request.employeeNumber} ${request.eventType} lat=${request.latitude} lng=${request.longitude}")
            val response = apiService.uploadEvent(request)
            android.util.Log.d("ClockEventRepo", "Response: ${response.code()} ${response.message()}")
            if (response.isSuccessful) {
                clockEventDao.markAsSynced(event.id)
            } else if (response.code() == 403) {
                // Geofence blocked — delete the local event and return failure
                clockEventDao.deleteEvent(event.id)
                return Result.failure(Exception("Clock-in blocked: Outside allowed geofence area"))
            }
        } catch (e: Exception) {
            android.util.Log.e("ClockEventRepo", "Sync failed: ${e.message}", e)
            // Leave as pending — WorkManager will retry
        }

        return Result.success(event)
    }

    suspend fun getPendingCount(): Int = clockEventDao.getPendingCount()

    suspend fun syncPendingEvents(): Result<Int> {
        return syncPendingEvents(apiService)
    }

    suspend fun syncPendingEvents(service: KioskApiService): Result<Int> {
        val pending = clockEventDao.getPendingEvents(50)
        if (pending.isEmpty()) return Result.success(0)

        return try {
            val batch = pending.map { it.toRequest() }
            val response = service.uploadBatch(BatchRequest(events = batch))

            if (response.isSuccessful) {
                response.body()?.results?.forEachIndexed { index, result ->
                    if (result.status in listOf("created", "duplicate")) {
                        clockEventDao.markAsSynced(pending[index].id)
                    } else {
                        clockEventDao.incrementSyncAttempts(pending[index].id)
                    }
                }
                Result.success(pending.size)
            } else {
                Result.failure(Exception("Sync failed: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun deleteSyncedEventsOlderThan(days: Int = 30) {
        val cutoff = System.currentTimeMillis() - (days.toLong() * 24 * 60 * 60 * 1000)
        clockEventDao.deleteSyncedEventsOlderThan(cutoff)
    }

    suspend fun deleteAll() = clockEventDao.deleteAll()
}

fun ClockEvent.toRequest(): ClockEventRequest = ClockEventRequest(
    employeeNumber = employeeNumber,
    eventType = eventType,
    timestamp = timestamp,
    deviceId = deviceId,
    deviceName = deviceName,
    latitude = latitude,
    longitude = longitude,
    locationName = locationName,
    timezone = timezone,
    notes = notes
)
