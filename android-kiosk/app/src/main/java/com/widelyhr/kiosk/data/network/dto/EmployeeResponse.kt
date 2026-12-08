package com.widelyhr.kiosk.data.network.dto

import com.google.gson.annotations.SerializedName

data class EmployeeListResponse(
    val employees: List<EmployeeDto>
)

data class EmployeeDto(
    val id: String,
    @SerializedName("employee_number")
    val employeeNumber: String,
    @SerializedName("first_name")
    val firstName: String,
    @SerializedName("last_name")
    val lastName: String,
    @SerializedName("display_name")
    val displayName: String?,
    val department: String?,
    @SerializedName("profile_picture_url")
    val profilePictureUrl: String?,
    @SerializedName("is_active")
    val isActive: Boolean,
    val pin: String? = null,
    @SerializedName("company_id")
    val companyId: String? = null,
    @SerializedName("company_name")
    val companyName: String? = null,
    @SerializedName("location_lat")
    val locationLat: Double? = null,
    @SerializedName("location_lng")
    val locationLng: Double? = null,
    @SerializedName("location_radius")
    val locationRadius: Double? = null
)
