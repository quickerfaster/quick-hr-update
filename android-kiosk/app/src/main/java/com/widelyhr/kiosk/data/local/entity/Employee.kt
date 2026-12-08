package com.widelyhr.kiosk.data.local.entity

import androidx.room.ColumnInfo
import androidx.room.Entity
import androidx.room.Index
import androidx.room.PrimaryKey

@Entity(
    tableName = "employees",
    indices = [
        Index(value = ["employee_number"], unique = true),
        Index(value = ["server_id"], unique = true)
    ]
)
data class Employee(
    @PrimaryKey(autoGenerate = true)
    val id: Long = 0,

    @ColumnInfo(name = "server_id")
    val serverId: String,

    @ColumnInfo(name = "employee_number")
    val employeeNumber: String,

    @ColumnInfo(name = "first_name")
    val firstName: String,

    @ColumnInfo(name = "last_name")
    val lastName: String,

    @ColumnInfo(name = "display_name")
    val displayName: String? = null,

    @ColumnInfo(name = "department")
    val department: String? = null,

    @ColumnInfo(name = "company_id")
    val companyId: String? = null,

    @ColumnInfo(name = "company_name")
    val companyName: String? = null,

    @ColumnInfo(name = "profile_picture_url")
    val profilePictureUrl: String? = null,

    @ColumnInfo(name = "location_lat")
    val locationLat: Double? = null,

    @ColumnInfo(name = "location_lng")
    val locationLng: Double? = null,

    @ColumnInfo(name = "location_radius")
    val locationRadius: Double? = null,

    @ColumnInfo(name = "face_embedding", typeAffinity = ColumnInfo.BLOB)
    val faceEmbedding: FloatArray? = null,

    @ColumnInfo(name = "face_enrolled_at")
    val faceEnrolledAt: Long? = null,

    @ColumnInfo(name = "is_active")
    val isActive: Boolean = true,

    @ColumnInfo(name = "synced_at")
    val syncedAt: Long = System.currentTimeMillis()
) {
    val fullName: String
        get() = "$firstName $lastName"

    override fun equals(other: Any?): Boolean {
        if (this === other) return true
        if (other !is Employee) return false
        return id == other.id && serverId == other.serverId
    }

    override fun hashCode(): Int = serverId.hashCode()
}
