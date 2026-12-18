package com.widelyhr.clock.data.network.dto

import com.google.gson.annotations.SerializedName

data class PoliciesResponse(
    @SerializedName("gps_required") val gpsRequired: Boolean = true,
    @SerializedName("geofence_enabled") val geofenceEnabled: Boolean = false,
    @SerializedName("geofence_radius_meters") val geofenceRadiusMeters: Int = 100,
    @SerializedName("allowed_clock_methods") val allowedClockMethods: List<String> = listOf("pin"),
    @SerializedName("clock_window_minutes") val clockWindowMinutes: Int = 30,
    @SerializedName("min_app_version") val minAppVersion: String = "1.0.0",
    @SerializedName("break_tracking_enabled") val breakTrackingEnabled: Boolean = false,
    @SerializedName("photo_capture_enabled") val photoCaptureEnabled: Boolean = false,
    @SerializedName("session_timeout_hours") val sessionTimeoutHours: Int = 12
)

data class TimelineResponse(
    val date: String? = null,
    val from: String? = null,
    val to: String? = null,
    val events: List<TimelineEvent>,
    @SerializedName("total_hours") val totalHours: String,
    val status: String
)

data class TimelineEvent(
    @SerializedName("event_type") val eventType: String,
    val timestamp: String,
    val method: String?
)
