package com.widelyhr.kiosk.data.local.dao

import androidx.room.Dao
import androidx.room.Insert
import androidx.room.OnConflictStrategy
import androidx.room.Query
import com.widelyhr.kiosk.data.local.entity.ClockEvent
import kotlinx.coroutines.flow.Flow

@Dao
interface ClockEventDao {

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insert(event: ClockEvent): Long

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertAll(events: List<ClockEvent>)

    @Query("SELECT * FROM clock_events WHERE employee_id = :employeeId ORDER BY timestamp DESC LIMIT 1")
    suspend fun getLastEventForEmployee(employeeId: Long): ClockEvent?

    @Query("SELECT * FROM clock_events WHERE sync_status = 'pending' ORDER BY created_at ASC LIMIT :limit")
    suspend fun getPendingEvents(limit: Int = 50): List<ClockEvent>

    @Query("SELECT COUNT(*) FROM clock_events WHERE sync_status = 'pending'")
    suspend fun getPendingCount(): Int

    @Query("UPDATE clock_events SET sync_status = 'synced' WHERE id = :eventId")
    suspend fun markAsSynced(eventId: Long)

    @Query("UPDATE clock_events SET sync_status = 'failed', sync_attempts = sync_attempts + 1 WHERE id = :eventId")
    suspend fun incrementSyncAttempts(eventId: Long)

    @Query("SELECT * FROM clock_events ORDER BY timestamp DESC LIMIT :limit")
    fun getRecentEvents(limit: Int = 20): Flow<List<ClockEvent>>

    @Query("SELECT * FROM clock_events WHERE employee_id = :employeeId AND timestamp >= :since ORDER BY timestamp DESC")
    suspend fun getEventsForEmployeeSince(employeeId: Long, since: Long): List<ClockEvent>

    @Query("DELETE FROM clock_events WHERE sync_status = 'synced' AND created_at < :before")
    suspend fun deleteSyncedEventsOlderThan(before: Long)

    @Query("DELETE FROM clock_events WHERE id = :eventId")
    suspend fun deleteEvent(eventId: Long)

    @Query("DELETE FROM clock_events")
    suspend fun deleteAll()

    @Query("SELECT * FROM clock_events ORDER BY timestamp DESC LIMIT :limit OFFSET :offset")
    suspend fun getEventsPaginated(limit: Int, offset: Int): List<ClockEvent>

    @Query("SELECT * FROM clock_events WHERE employee_name LIKE '%' || :query || '%' OR employee_number LIKE '%' || :query || '%' ORDER BY timestamp DESC LIMIT :limit")
    suspend fun searchEvents(query: String, limit: Int = 100): List<ClockEvent>

    @Query("SELECT * FROM clock_events WHERE timestamp BETWEEN :startDate AND :endDate ORDER BY timestamp DESC")
    suspend fun getEventsByDateRange(startDate: Long, endDate: Long): List<ClockEvent>

    @Query("SELECT COUNT(*) FROM clock_events")
    suspend fun getTotalCount(): Int
}
