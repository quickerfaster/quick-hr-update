package com.widelyhr.clock.data.model

data class ClockPolicies(
    val gpsRequired: Boolean = true,
    val geofenceEnabled: Boolean = false,
    val geofenceRadiusMeters: Int = 100,
    val allowedClockMethods: List<String> = listOf("pin"),
    val clockWindowMinutes: Int = 30,
    val minAppVersion: String = "1.0.0",
    val breakTrackingEnabled: Boolean = false,
    val photoCaptureEnabled: Boolean = false,
    val sessionTimeoutHours: Int = 12
)
