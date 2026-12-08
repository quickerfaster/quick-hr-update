package com.widelyhr.kiosk.data.local.entity

import androidx.room.ColumnInfo
import androidx.room.Entity
import androidx.room.Index
import androidx.room.PrimaryKey
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

@Entity(
    tableName = "clock_events",
    indices = [
        Index(value = ["employee_id"]),
        Index(value = ["sync_status"]),
        Index(value = ["timestamp"])
    ]
)
data class ClockEvent(
    @PrimaryKey(autoGenerate = true)
    val id: Long = 0,

    @ColumnInfo(name = "employee_id")
    val employeeId: Long,

    @ColumnInfo(name = "employee_number")
    val employeeNumber: String,

    @ColumnInfo(name = "employee_name")
    val employeeName: String = "",

    @ColumnInfo(name = "profile_picture_url")
    val profilePictureUrl: String? = null,

    @ColumnInfo(name = "event_type")
    val eventType: String, // "check-in" | "check-out" | "break_start" | "break_end"

    @ColumnInfo(name = "timestamp")
    val timestamp: Long,

    @ColumnInfo(name = "device_id")
    val deviceId: String,

    @ColumnInfo(name = "device_name")
    val deviceName: String,

    @ColumnInfo(name = "latitude")
    val latitude: Double? = null,

    @ColumnInfo(name = "longitude")
    val longitude: Double? = null,

    @ColumnInfo(name = "location_name")
    val locationName: String? = null,

    @ColumnInfo(name = "timezone")
    val timezone: String = TimeZone.getDefault().id,

    @ColumnInfo(name = "sync_status")
    val syncStatus: String = "pending",

    @ColumnInfo(name = "sync_attempts")
    val syncAttempts: Int = 0,

    @ColumnInfo(name = "notes")
    val notes: String? = null,

    @ColumnInfo(name = "created_at")
    val createdAt: Long = System.currentTimeMillis()
) {
    val attendanceDate: String
        get() {
            val fmt = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault())
            return fmt.format(Date(timestamp))
        }
}
