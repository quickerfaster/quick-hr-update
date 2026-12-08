package com.widelyhr.clock.data.network.dto

import com.google.gson.annotations.SerializedName

data class ClockEventRequest(
    @SerializedName("employee_id") val employeeId: String? = null,
    @SerializedName("employee_number") val employeeNumber: String,
    @SerializedName("event_type") val eventType: String,
    val timestamp: Long,
    @SerializedName("device_id") val deviceId: String? = null,
    @SerializedName("device_name") val deviceName: String? = null,
    val latitude: Double? = null,
    val longitude: Double? = null,
    @SerializedName("location_name") val locationName: String? = null,
    val timezone: String? = null,
    val notes: String? = null
)

data class ClockEventResponse(
    val success: Boolean,
    val message: String?,
    val data: ClockEventData?
)

data class ClockEventData(
    @SerializedName("event_id") val eventId: Long?,
    val status: String?
)
