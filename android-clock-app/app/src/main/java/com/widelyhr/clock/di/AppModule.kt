package com.widelyhr.clock.di

import com.widelyhr.clock.data.repository.AuthRepository
import com.widelyhr.clock.data.repository.ClockRepository
import com.widelyhr.clock.data.repository.SettingsRepository
import dagger.Module
import dagger.Provides
import dagger.hilt.InstallIn
import dagger.hilt.components.SingletonComponent
import javax.inject.Singleton

@Module
@InstallIn(SingletonComponent::class)
object AppModule {

    @Provides
    @Singleton
    fun provideAuthRepository(settingsRepository: SettingsRepository): AuthRepository {
        return AuthRepository(settingsRepository)
    }

    @Provides
    @Singleton
    fun provideClockRepository(settingsRepository: SettingsRepository): ClockRepository {
        return ClockRepository(settingsRepository)
    }
}
