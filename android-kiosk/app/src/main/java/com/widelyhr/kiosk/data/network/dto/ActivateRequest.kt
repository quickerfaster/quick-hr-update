package com.widelyhr.kiosk.data.network.dto

import com.google.gson.annotations.SerializedName

data class ActivateRequest(
    @SerializedName("activation_code")
    val activationCode: String,

    @SerializedName("device_id")
    val deviceId: String,

    @SerializedName("device_name")
    val deviceName: String,

    @SerializedName("device_model")
    val deviceModel: String,

    @SerializedName("app_version")
    val appVersion: String
)
