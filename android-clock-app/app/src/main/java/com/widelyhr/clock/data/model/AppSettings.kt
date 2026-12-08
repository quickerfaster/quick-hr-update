package com.widelyhr.clock.data.model

import com.google.gson.Gson
import com.google.gson.reflect.TypeToken

data class AppSettings(
    val baseUrl: String = "",
    val authToken: String = "",
    val employeeId: String = "",
    val employeeNumber: String = "",
    val employeeName: String = "",
    val employeeEmail: String = "",
    val employeeDisplayName: String = "",
    val employeeProfilePictureUrl: String? = null,
    val pinCode: String = "",                // Hashed 4-digit PIN
    val biometricEnabled: Boolean = false,
    val lastClockStatus: String = "clocked_out", // "clocked_in" | "clocked_out" | "on_break"
    val lastClockTime: Long = 0,
    val breakStartTime: Long = 0
)
