package com.widelyhr.kiosk.data.network.dto

import com.google.gson.annotations.SerializedName

data class PinVerifyRequest(
    @SerializedName("employee_number")
    val employeeNumber: String,
    val pin: String
)

data class PinVerifyResponse(
    val success: Boolean,
    val message: String?,
    @SerializedName("employee_id")
    val employeeId: String?,
    @SerializedName("employee_name")
    val employeeName: String?
)
