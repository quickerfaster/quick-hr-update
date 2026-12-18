package com.widelyhr.clock.data.repository

import com.google.gson.Gson
import com.google.gson.JsonParser
import com.widelyhr.clock.data.model.ClockPolicies
import com.widelyhr.clock.data.network.ClockApiService
import com.widelyhr.clock.data.network.RetrofitClient
import com.widelyhr.clock.data.network.dto.ClockEventRequest
import com.widelyhr.clock.data.network.dto.ClockEventResponse
import com.widelyhr.clock.data.network.dto.TimelineResponse
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Parse server error JSON to extract a human-readable message.
 * Server returns: {"success":false,"message":"..."} or {"message":"..."} or {"error":"..."}
 */
private fun parseErrorMessage(rawJson: String?): String? {
    if (rawJson.isNullOrBlank()) return null
    return try {
        val obj = JsonParser.parseString(rawJson).asJsonObject
        obj.get("message")?.asString
            ?: obj.get("reason")?.asString
            ?: obj.get("error")?.asString
            ?: rawJson
    } catch (_: Exception) {
        rawJson
    }
}

@Singleton
class ClockRepository @Inject constructor(
    private val settingsRepository: SettingsRepository
) {
    private var policiesCache: ClockPolicies? = null

    private fun getApi(): ClockApiService {
        return RetrofitClient.getClockApiService(settingsRepository)
    }

    suspend fun submitClockEvent(
        eventType: String,
        latitude: Double?,
        longitude: Double?
    ): Result<ClockEventResponse> {
        return try {
            val employeeNumber = settingsRepository.getEmployeeNumber()
            val employeeId = settingsRepository.getEmployeeId()
            val deviceName = android.os.Build.MODEL

            val request = ClockEventRequest(
                employeeId = employeeId.ifBlank { null },
                employeeNumber = employeeNumber,
                eventType = eventType,
                timestamp = System.currentTimeMillis(),
                deviceId = deviceName, // Using device model as identifier
                deviceName = deviceName,
                latitude = latitude,
                longitude = longitude,
                timezone = java.util.TimeZone.getDefault().id
            )

            val response = getApi().uploadEvent(request)

            if (response.isSuccessful) {
                Result.success(response.body()!!)
            } else {
                val errorMsg = parseErrorMessage(response.errorBody()?.string()) ?: "Failed to record clock event"
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun getPolicies(): Result<ClockPolicies> {
        return try {
            val response = getApi().getPolicies()

            if (response.isSuccessful) {
                val body = response.body()!!
                val policies = ClockPolicies(
                    gpsRequired = body.gpsRequired,
                    geofenceEnabled = body.geofenceEnabled,
                    geofenceRadiusMeters = body.geofenceRadiusMeters,
                    allowedClockMethods = body.allowedClockMethods,
                    clockWindowMinutes = body.clockWindowMinutes,
                    minAppVersion = body.minAppVersion,
                    breakTrackingEnabled = body.breakTrackingEnabled,
                    photoCaptureEnabled = body.photoCaptureEnabled,
                    sessionTimeoutHours = body.sessionTimeoutHours
                )
                policiesCache = policies
                Result.success(policies)
            } else {
                val errorMsg = parseErrorMessage(response.errorBody()?.string()) ?: "Failed to fetch policies"
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            // Return cached policies if offline
            policiesCache?.let { return Result.success(it) }
            Result.failure(e)
        }
    }

    suspend fun getTimeline(date: String, limit: Int? = null): Result<TimelineResponse> {
        return try {
            val response = getApi().getTimeline(date = date, limit = limit)

            if (response.isSuccessful) {
                Result.success(response.body()!!)
            } else {
                val errorMsg = parseErrorMessage(response.errorBody()?.string()) ?: "Failed to fetch timeline"
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    /**
     * Fetch clock events across a date range (inclusive), newest first.
     * Used by the Attendance History screen.
     */
    suspend fun getTimelineRange(from: String, to: String): Result<TimelineResponse> {
        return try {
            val response = getApi().getTimeline(from = from, to = to)

            if (response.isSuccessful) {
                Result.success(response.body()!!)
            } else {
                val errorMsg = parseErrorMessage(response.errorBody()?.string()) ?: "Failed to fetch attendance history"
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
}
