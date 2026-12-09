package com.widelyhr.kiosk.data.model

data class AppSettings(
    val baseUrl: String = "https://agriwatts-demo.quickerfaster.com",
    val authToken: String = "",
    val authTokenExpiry: Long = 0,
    val companyId: String = "",
    val companyName: String = "",
    val devicePinHash: String = "",
    val adminEmail: String = "",
    val kioskMode: Boolean = true,
    val isSetupComplete: Boolean = false,
    val syncIntervalMinutes: Int = 15,
    val lastEmployeeSync: Long = 0,
    val faceMatchThreshold: Float = 0.65f,
    val autoClockOutEnabled: Boolean = false,
    val soundEnabled: Boolean = true,
    val faceEnrollmentGracePeriodMinutes: Int = 30,
    val deviceId: String = "",
    val deviceName: String = "WidelyHR Kiosk",
    val deviceModel: String = android.os.Build.MODEL,
    val appVersion: String = "1.0.0",
    val requireGeofence: Boolean = false,
    val allowedClockMethods: List<String> = listOf("face", "pin"),
    val configVersion: Int = 0,
    val deviceStatus: String = "active",
    val isMultiCompany: Boolean = false
)
