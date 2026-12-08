package com.widelyhr.clock

import android.os.Bundle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.hilt.navigation.compose.hiltViewModel
import com.widelyhr.clock.data.repository.SettingsRepository
import com.widelyhr.clock.ui.clock.ClockViewModel
import com.widelyhr.clock.ui.ess.MainScreenWithEss
import com.widelyhr.clock.ui.login.BiometricUnlockScreen
import com.widelyhr.clock.ui.login.LoginScreen
import com.widelyhr.clock.ui.theme.WidelyHRClockTheme
import dagger.hilt.android.AndroidEntryPoint
import javax.inject.Inject

@AndroidEntryPoint
class MainActivity : AppCompatActivity() {

    @Inject
    lateinit var settingsRepository: SettingsRepository

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()

        setContent {
            WidelyHRClockTheme {
                Surface(
                    modifier = Modifier.fillMaxSize(),
                    color = MaterialTheme.colorScheme.background
                ) {
                    val settings by settingsRepository.settingsFlow.collectAsState(
                        initial = com.widelyhr.clock.data.model.AppSettings()
                    )
                    var biometricUnlocked by remember { mutableStateOf(false) }

                    if (settings.authToken.isNotBlank() && settings.biometricEnabled && !biometricUnlocked) {
                        BiometricUnlockScreen(
                            onUnlocked = { biometricUnlocked = true },
                            onUsePin = { biometricUnlocked = true },
                            activity = this@MainActivity
                        )
                    } else if (settings.authToken.isNotBlank()) {
                        val clockViewModel: ClockViewModel = hiltViewModel()
                        MainScreenWithEss(
                            onLogout = {
                                // Will clear token and show login
                            },
                            clockViewModel = clockViewModel,
                            settingsRepository = settingsRepository
                        )
                    } else {
                        LoginScreen()
                    }
                }
            }
        }
    }
}
