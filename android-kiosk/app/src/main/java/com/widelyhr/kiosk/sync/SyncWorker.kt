package com.widelyhr.kiosk.sync

import android.content.Context
import android.util.Log
import androidx.hilt.work.HiltWorker
import androidx.work.BackoffPolicy
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.widelyhr.kiosk.data.local.AppDatabase
import com.widelyhr.kiosk.data.network.RetrofitClient
import com.widelyhr.kiosk.data.network.dto.BatchRequest
import com.widelyhr.kiosk.data.repository.SettingsRepository
import dagger.assisted.Assisted
import dagger.assisted.AssistedInject
import java.util.concurrent.TimeUnit

@HiltWorker
class SyncWorker @AssistedInject constructor(
    @Assisted context: Context,
    @Assisted params: WorkerParameters,
    private val settingsRepository: SettingsRepository
) : CoroutineWorker(context, params) {

    override suspend fun doWork(): Result {
        val database = AppDatabase.getDatabase(applicationContext)
        val clockEventDao = database.clockEventDao()

        val pending = clockEventDao.getPendingEvents(50)
        if (pending.isEmpty()) {
            Log.d(TAG, "No pending events to sync")
            return Result.success()
        }

        return try {
            val apiService = RetrofitClient.getApiService(applicationContext, settingsRepository)
            val batch = pending.map { event ->
                com.widelyhr.kiosk.data.network.dto.ClockEventRequest(
                    employeeNumber = event.employeeNumber,
                    eventType = event.eventType,
                    timestamp = event.timestamp,
                    deviceId = event.deviceId,
                    deviceName = event.deviceName,
                    latitude = event.latitude,
                    longitude = event.longitude,
                    locationName = event.locationName,
                    timezone = event.timezone,
                    notes = event.notes
                )
            }

            val response = apiService.uploadBatch(BatchRequest(events = batch))

            if (response.isSuccessful) {
                response.body()?.results?.forEachIndexed { index, result ->
                    if (result.status in listOf("created", "duplicate")) {
                        clockEventDao.markAsSynced(pending[index].id)
                    } else {
                        clockEventDao.incrementSyncAttempts(pending[index].id)
                    }
                }
                Log.d(TAG, "Synced ${pending.size} events successfully")
                Result.success()
            } else {
                Log.w(TAG, "Sync failed with code: ${response.code()}")
                if (runAttemptCount < 3) Result.retry() else Result.failure()
            }
        } catch (e: Exception) {
            Log.e(TAG, "Sync error: ${e.message}", e)
            if (runAttemptCount < 3) Result.retry() else Result.failure()
        }
    }

    companion object {
        private const val TAG = "SyncWorker"
        private const val WORK_NAME = "clock-event-sync"

        fun schedule(context: Context) {
            val constraints = Constraints.Builder()
                .setRequiredNetworkType(NetworkType.CONNECTED)
                .build()

            val syncRequest = PeriodicWorkRequestBuilder<SyncWorker>(15, TimeUnit.MINUTES)
                .setConstraints(constraints)
                .setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 1, TimeUnit.MINUTES)
                .build()

            WorkManager.getInstance(context).enqueueUniquePeriodicWork(
                WORK_NAME,
                ExistingPeriodicWorkPolicy.KEEP,
                syncRequest
            )
        }

        fun cancel(context: Context) {
            WorkManager.getInstance(context).cancelUniqueWork(WORK_NAME)
        }
    }
}
