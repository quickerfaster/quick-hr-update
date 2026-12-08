package com.widelyhr.kiosk.data.local.dao

import androidx.room.Dao
import androidx.room.Insert
import androidx.room.OnConflictStrategy
import androidx.room.Query
import androidx.room.Update
import com.widelyhr.kiosk.data.local.entity.Employee
import kotlinx.coroutines.flow.Flow

@Dao
interface EmployeeDao {

    @Query("SELECT * FROM employees WHERE is_active = 1 ORDER BY first_name ASC")
    fun getAllActive(): Flow<List<Employee>>

    @Query("SELECT * FROM employees WHERE is_active = 1 ORDER BY first_name ASC")
    suspend fun getAllActiveList(): List<Employee>

    @Query("SELECT * FROM employees WHERE is_active = 1 AND face_embedding IS NOT NULL")
    suspend fun getAllActiveWithEmbeddings(): List<Employee>

    @Query("SELECT * FROM employees WHERE employee_number = :employeeNumber LIMIT 1")
    suspend fun getByEmployeeNumber(employeeNumber: String): Employee?

    @Query("SELECT * FROM employees WHERE server_id = :serverId LIMIT 1")
    suspend fun getByServerId(serverId: String): Employee?

    @Query("SELECT * FROM employees WHERE id = :id LIMIT 1")
    suspend fun getById(id: Long): Employee?

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertAll(employees: List<Employee>)

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insert(employee: Employee): Long

    @Update
    suspend fun update(employee: Employee)

    @Query("UPDATE employees SET face_embedding = :embedding, face_enrolled_at = :enrolledAt WHERE id = :employeeId")
    suspend fun updateFaceEmbedding(employeeId: Long, embedding: ByteArray, enrolledAt: Long)

    @Query("DELETE FROM employees WHERE server_id NOT IN (:activeServerIds)")
    suspend fun deleteStaleEmployees(activeServerIds: List<String>)

    @Query("DELETE FROM employees")
    suspend fun deleteAll()

    @Query("SELECT COUNT(*) FROM employees")
    suspend fun getActiveCount(): Int
}
