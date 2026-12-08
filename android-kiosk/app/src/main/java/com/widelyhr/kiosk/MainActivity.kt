package com.widelyhr.kiosk

import android.os.Bundle
import android.view.View
import android.view.WindowManager
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.Surface
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import com.widelyhr.kiosk.data.repository.SettingsRepository
import com.widelyhr.kiosk.ui.admin.ActivationScreen
import com.widelyhr.kiosk.ui.admin.AdminLoginScreen
import com.widelyhr.kiosk.ui.admin.SettingsScreen
import com.widelyhr.kiosk.ui.admin.AttendanceRecordsScreen
import com.widelyhr.kiosk.ui.enrollment.EnrollmentScreen
import com.widelyhr.kiosk.ui.kiosk.KioskScreen
import com.widelyhr.kiosk.ui.theme.WidelyHRKioskTheme
import dagger.hilt.android.AndroidEntryPoint
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import javax.inject.Inject

@AndroidEntryPoint
class MainActivity : ComponentActivity() {

    @Inject
    lateinit var settingsRepository: SettingsRepository

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()

        // Immersive mode
        window.decorView.systemUiVisibility = (
            View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY
            or View.SYSTEM_UI_FLAG_LAYOUT_STABLE
            or View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION
            or View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN
            or View.SYSTEM_UI_FLAG_HIDE_NAVIGATION
            or View.SYSTEM_UI_FLAG_FULLSCREEN
        )

        // Keep screen on
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)

        setContent {
            WidelyHRKioskTheme {
                Surface(modifier = Modifier.fillMaxSize()) {
                    KioskApp(settingsRepository = settingsRepository)
                }
            }
        }
    }

    override fun onResume() {
        super.onResume()
        // Enable kiosk mode (screen pinning) if configured
        if (settingsRepository.settings.value.kioskMode) {
            try {
                startLockTask()
            } catch (_: Exception) {
                // Screen pinning may not be enabled in device settings
            }
        }
    }
}

enum class Screen {
    ACTIVATION, KIOSK, ADMIN_LOGIN, SETTINGS, ENROLLMENT, ATTENDANCE_RECORDS
}

@Composable
fun KioskApp(settingsRepository: SettingsRepository) {
    var currentScreen by remember { mutableStateOf(Screen.ACTIVATION) }

    // Check if setup is already complete
    LaunchedEffect(Unit) {
        val isSetupComplete = settingsRepository.settings.value.isSetupComplete
        if (isSetupComplete) {
            currentScreen = Screen.KIOSK
        }
    }

    when (currentScreen) {
        Screen.ACTIVATION -> {
            ActivationScreen(
                onActivationComplete = { currentScreen = Screen.KIOSK }
            )
        }

        Screen.KIOSK -> {
            KioskScreen(
                onNavigateToAdmin = { currentScreen = Screen.ADMIN_LOGIN }
            )
        }

        Screen.ADMIN_LOGIN -> {
            AdminLoginScreen(
                onBack = { currentScreen = Screen.KIOSK },
                onUnlocked = { currentScreen = Screen.SETTINGS }
            )
        }

        Screen.SETTINGS -> {
            SettingsScreen(
                onBack = { currentScreen = Screen.KIOSK },
                onNavigateToEnrollment = { currentScreen = Screen.ENROLLMENT },
                onNavigateToAttendanceRecords = { currentScreen = Screen.ATTENDANCE_RECORDS },
                onLogout = {
                    CoroutineScope(Dispatchers.Main).launch {
                        settingsRepository.clearAll()
                        currentScreen = Screen.ACTIVATION
                    }
                }
            )
        }

        Screen.ENROLLMENT -> {
            EnrollmentScreen(
                onBack = { currentScreen = Screen.SETTINGS }
            )
        }

        Screen.ATTENDANCE_RECORDS -> {
            AttendanceRecordsScreen(
                onBack = { currentScreen = Screen.SETTINGS }
            )
        }
    }
}
