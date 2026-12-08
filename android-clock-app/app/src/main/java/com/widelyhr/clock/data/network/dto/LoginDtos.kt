package com.widelyhr.clock.data.network.dto

import com.google.gson.annotations.SerializedName

data class LoginRequest(
    val email: String,
    val password: String,
    @SerializedName("device_id") val deviceId: String? = null
)

data class LoginResponse(
    val token: String,
    val employee: EmployeeInfo
)

data class EmployeeInfo(
    val id: Long?,
    @SerializedName("employee_number") val employeeNumber: String,
    @SerializedName("first_name") val firstName: String,
    @SerializedName("last_name") val lastName: String,
    @SerializedName("display_name") val displayName: String,
    val email: String?,
    @SerializedName("profile_picture_url") val profilePictureUrl: String?
)
