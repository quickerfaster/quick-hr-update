package com.widelyhr.kiosk.data.network.dto

import com.google.gson.annotations.SerializedName

data class CheckActivationResponse(
    val activated: Boolean,
    val token: String?,
    @SerializedName("company_id")
    val companyId: String?,
    @SerializedName("company_name")
    val companyName: String?,
    val config: KioskConfig?,
    val message: String?
)
