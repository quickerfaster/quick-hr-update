package com.widelyhr.kiosk.data.network.dto

import com.google.gson.annotations.SerializedName

data class ActivateResponse(
    val success: Boolean,
    val token: String?,
    @SerializedName("expires_at")
    val expiresAt: String?,
    @SerializedName("company_id")
    val companyId: String?,
    @SerializedName("company_name")
    val companyName: String?,
    val config: KioskConfig?,
    val message: String?
)

data class KioskConfig(
    @SerializedName("sync_interval_minutes")
    val syncIntervalMinutes: Int = 15,
    @SerializedName("face_match_threshold")
    val faceMatchThreshold: Float = 0.65f,
    @SerializedName("require_geofence")
    val requireGeofence: Boolean = false,
    @SerializedName("allowed_clock_methods")
    val allowedClockMethods: List<String>? = null,
    @SerializedName("kiosk_mode_enabled")
    val kioskModeEnabled: Boolean = true,
    @SerializedName("is_multi_company")
    val isMultiCompany: Boolean = false
)
