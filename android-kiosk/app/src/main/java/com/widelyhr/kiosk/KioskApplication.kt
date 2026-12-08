package com.widelyhr.kiosk

import android.app.Application
import com.widelyhr.kiosk.sync.SyncWorker
import dagger.hilt.android.HiltAndroidApp

@HiltAndroidApp
class KioskApplication : Application() {

    override fun onCreate() {
        super.onCreate()

        // Schedule periodic sync
        SyncWorker.schedule(this)
    }
}
