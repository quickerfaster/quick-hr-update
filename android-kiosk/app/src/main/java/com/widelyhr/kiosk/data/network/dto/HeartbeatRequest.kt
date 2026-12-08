package com.widelyhr.kiosk.data.network.dto

import com.google.gson.annotations.SerializedName

data class HeartbeatRequest(
    @SerializedName("device_id")
    val deviceId: String,

    @SerializedName("battery_pct")
    val batteryPct: Int? = null,

    @SerializedName("storage_free_mb")
    val storageFreeMb: Int? = null,

    @SerializedName("app_version")
    val appVersion: String? = null,

    @SerializedName("last_event_at")
    val lastEventAt: String? = null
)

data class HeartbeatResponse(
    val status: String?,
    @SerializedName("config_version")
    val configVersion: Int?,
    @SerializedName("require_geofence")
    val requireGeofence: Boolean?,
    @SerializedName("allowed_clock_methods")
    val allowedClockMethods: List<String>?,
    @SerializedName("force_sync")
    val forceSync: Boolean?,
    val config: KioskConfig?,
    val message: String?
)
