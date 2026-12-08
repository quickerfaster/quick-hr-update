package com.widelyhr.kiosk.data.local

import android.content.Context
import androidx.room.Database
import androidx.room.Room
import androidx.room.RoomDatabase
import androidx.room.TypeConverters
import com.widelyhr.kiosk.data.local.dao.ClockEventDao
import com.widelyhr.kiosk.data.local.dao.EmployeeDao
import com.widelyhr.kiosk.data.local.entity.ClockEvent
import com.widelyhr.kiosk.data.local.entity.Employee

@Database(
    entities = [Employee::class, ClockEvent::class],
    version = 5,
    exportSchema = false
)
@TypeConverters(Converters::class)
abstract class AppDatabase : RoomDatabase() {

    abstract fun employeeDao(): EmployeeDao
    abstract fun clockEventDao(): ClockEventDao

    companion object {
        @Volatile
        private var INSTANCE: AppDatabase? = null

        fun getDatabase(context: Context): AppDatabase {
            return INSTANCE ?: synchronized(this) {
                val instance = Room.databaseBuilder(
                    context.applicationContext,
                    AppDatabase::class.java,
                    "widelyhr_kiosk.db"
                )
                    .fallbackToDestructiveMigration()
                    .build()
                INSTANCE = instance
                instance
            }
        }
    }
}
