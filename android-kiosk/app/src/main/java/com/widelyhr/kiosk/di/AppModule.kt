package com.widelyhr.kiosk.di

import android.content.Context
import com.widelyhr.kiosk.data.local.AppDatabase
import com.widelyhr.kiosk.data.local.dao.ClockEventDao
import com.widelyhr.kiosk.data.local.dao.EmployeeDao
import com.widelyhr.kiosk.data.network.KioskApiService
import com.widelyhr.kiosk.data.network.RetrofitClient
import com.widelyhr.kiosk.data.repository.SettingsRepository
import dagger.Module
import dagger.Provides
import dagger.hilt.InstallIn
import dagger.hilt.android.qualifiers.ApplicationContext
import dagger.hilt.components.SingletonComponent
import javax.inject.Singleton

@Module
@InstallIn(SingletonComponent::class)
object AppModule {

    @Provides
    @Singleton
    fun provideAppDatabase(@ApplicationContext context: Context): AppDatabase {
        return AppDatabase.getDatabase(context)
    }

    @Provides
    fun provideEmployeeDao(database: AppDatabase): EmployeeDao {
        return database.employeeDao()
    }

    @Provides
    fun provideClockEventDao(database: AppDatabase): ClockEventDao {
        return database.clockEventDao()
    }

    @Provides
    @Singleton
    fun provideKioskApiService(
        @ApplicationContext context: Context,
        settingsRepository: SettingsRepository
    ): KioskApiService {
        return RetrofitClient.getApiService(context, settingsRepository)
    }
}
