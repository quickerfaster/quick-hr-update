package com.widelyhr.kiosk.data.repository

import com.widelyhr.kiosk.data.local.dao.EmployeeDao
import com.widelyhr.kiosk.data.local.entity.Employee
import com.widelyhr.kiosk.data.network.KioskApiService
import kotlinx.coroutines.flow.Flow
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class EmployeeRepository @Inject constructor(
    private val employeeDao: EmployeeDao,
    private val apiService: KioskApiService,
    private val settingsRepository: SettingsRepository
) {

    private suspend fun resolveUrl(path: String?): String? {
        if (path.isNullOrBlank()) return null
        // Already a full URL
        if (path.startsWith("http://") || path.startsWith("https://")) return path
        // Relative path — prepend base URL
        val base = settingsRepository.getBaseUrl().trimEnd('/')
        return "$base/$path".replace("//", "/").replace(":/", "://")
    }

    fun getAllActive(): Flow<List<Employee>> = employeeDao.getAllActive()

    suspend fun getAllActiveList(): List<Employee> = employeeDao.getAllActiveList()

    suspend fun getAllActiveWithEmbeddings(): List<Employee> = employeeDao.getAllActiveWithEmbeddings()

    suspend fun getByEmployeeNumber(employeeNumber: String): Employee? =
        employeeDao.getByEmployeeNumber(employeeNumber)

    suspend fun getById(id: Long): Employee? = employeeDao.getById(id)

    suspend fun updateFaceEmbedding(employeeId: Long, embedding: FloatArray) {
        val bytes = ByteArray(embedding.size * Float.SIZE_BYTES)
        java.nio.ByteBuffer.wrap(bytes).order(java.nio.ByteOrder.LITTLE_ENDIAN)
            .asFloatBuffer().put(embedding)
        employeeDao.updateFaceEmbedding(employeeId, bytes, System.currentTimeMillis())
    }

    suspend fun syncFromServer(): Result<Int> {
        return syncFromServer(apiService)
    }

    suspend fun syncFromServer(service: KioskApiService): Result<Int> {
        return try {
            val response = service.getEmployees()
            if (response.isSuccessful) {
                val employees = response.body()?.employees ?: return Result.failure(
                    Exception("Empty response")
                )

                val entities = employees.map { dto ->
                    // Try to preserve existing face embedding
                    val existing = employeeDao.getByServerId(dto.id)
                    Employee(
                        id = existing?.id ?: 0,
                        serverId = dto.id,
                        employeeNumber = dto.employeeNumber,
                        firstName = dto.firstName,
                        lastName = dto.lastName,
                        displayName = dto.displayName,
                        department = dto.department,
                        companyId = dto.companyId,
                        companyName = dto.companyName,
                        profilePictureUrl = resolveUrl(dto.profilePictureUrl),
                        locationLat = dto.locationLat,
                        locationLng = dto.locationLng,
                        locationRadius = dto.locationRadius,
                        faceEmbedding = existing?.faceEmbedding,
                        faceEnrolledAt = existing?.faceEnrolledAt,
                        isActive = dto.isActive,
                        syncedAt = System.currentTimeMillis()
                    )
                }

                employeeDao.insertAll(entities)

                // Remove employees no longer on server
                val activeServerIds = employees.map { it.id }
                employeeDao.deleteStaleEmployees(activeServerIds)

                Result.success(entities.size)
            } else {
                Result.failure(Exception("Server error: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun getActiveCount(): Int = employeeDao.getActiveCount()

    suspend fun deleteAll() = employeeDao.deleteAll()
}
