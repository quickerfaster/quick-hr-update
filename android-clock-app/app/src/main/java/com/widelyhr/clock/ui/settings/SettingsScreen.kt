package com.widelyhr.clock.ui.settings

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Check
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.widelyhr.clock.data.repository.SettingsRepository
import com.widelyhr.clock.ui.theme.ClockColors
import com.widelyhr.clock.util.BiometricHelper
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SettingsScreen(
    onDismiss: () -> Unit,
    onLogout: () -> Unit,
    settingsRepository: SettingsRepository? = null
) {
    var serverUrl by remember { mutableStateOf("") }
    var biometricEnabled by remember { mutableStateOf(false) }
    var showChangePin by remember { mutableStateOf(false) }
    var newPin by remember { mutableStateOf("") }
    var pinConfirm by remember { mutableStateOf("") }
    var pinError by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val settingsFlow = settingsRepository?.settingsFlow

    // Collect settings reactively
    val appSettings by (settingsFlow?.collectAsState(
        initial = com.widelyhr.clock.data.model.AppSettings()
    ) ?: remember { mutableStateOf(com.widelyhr.clock.data.model.AppSettings()) })

    // Sync local state from repository
    LaunchedEffect(appSettings) {
        serverUrl = appSettings.baseUrl
        biometricEnabled = appSettings.biometricEnabled
    }

    if (showChangePin) {
        ChangePinScreen(
            newPin = newPin,
            pinConfirm = pinConfirm,
            pinError = pinError,
            onPinChange = { pin ->
                newPin = pin
                if (newPin.length == 4 && pinConfirm.isNotEmpty()) pinError = null
            },
            onConfirmChange = { confirm ->
                pinConfirm = confirm
                if (newPin.length == 4 && confirm.length == 4) {
                    if (newPin == confirm) {
                        // Save new PIN (hashed)
                        val hashedPin = BiometricHelper.hashPin(newPin)
                        pinError = null
                        showChangePin = false
                        newPin = ""
                        pinConfirm = ""
                        scope.launch {
                            settingsRepository?.savePinCode(hashedPin)
                        }
                    } else {
                        pinError = "PINs don't match"
                    }
                }
            },
            onBack = { showChangePin = false }
        )
        return
    }

    Column(modifier = Modifier
        .fillMaxSize()
        .statusBarsPadding()
        .navigationBarsPadding()) {
        // Top bar
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 8.dp, vertical = 8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            IconButton(onClick = onDismiss) {
                Icon(Icons.Default.ArrowBack, contentDescription = "Back")
            }
            Text(
                text = "Settings",
                style = MaterialTheme.typography.titleLarge,
                fontWeight = FontWeight.Bold
            )
        }

        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(horizontal = 16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            // Server URL
            Card(
                shape = RoundedCornerShape(12.dp)
            ) {
                Column(modifier = Modifier.padding(16.dp)) {
                    Text(
                        text = "Server URL",
                        style = MaterialTheme.typography.labelMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(
                        text = serverUrl,
                        style = MaterialTheme.typography.bodyLarge
                    )
                }
            }

            // Security section
            Text(
                text = "─── Security ───",
                style = MaterialTheme.typography.titleSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                fontWeight = FontWeight.SemiBold
            )

            // Biometric toggle
            Card(
                shape = RoundedCornerShape(12.dp)
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(16.dp),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Column {
                        Text(text = "Biometric Unlock", style = MaterialTheme.typography.bodyLarge)
                        Text(
                            text = "Use fingerprint or face to unlock",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                    Switch(
                        checked = biometricEnabled,
                        onCheckedChange = { enabled ->
                            biometricEnabled = enabled
                            scope.launch {
                                settingsRepository?.setBiometricEnabled(enabled)
                            }
                        }
                    )
                }
            }

            // Change PIN
            Card(
                shape = RoundedCornerShape(12.dp),
                onClick = { showChangePin = true }
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(16.dp),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(text = "Change PIN", style = MaterialTheme.typography.bodyLarge)
                    Text(
                        text = "\u203A",
                        style = MaterialTheme.typography.titleLarge,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }

            Spacer(modifier = Modifier.weight(1f))

            // About section
            Text(
                text = "─── About ───",
                style = MaterialTheme.typography.titleSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                fontWeight = FontWeight.SemiBold
            )

            Card(shape = RoundedCornerShape(12.dp)) {
                Column(modifier = Modifier.padding(16.dp)) {
                    Text("Version 1.0.0", style = MaterialTheme.typography.bodyMedium)
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(
                        text = "Logged in as employee",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }

            // Logout button
            Button(
                onClick = onLogout,
                modifier = Modifier
                    .fillMaxWidth()
                    .height(50.dp),
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = ClockColors.clockOutRed
                )
            ) {
                Text("Logout", fontSize = 16.sp, fontWeight = FontWeight.SemiBold)
            }

            Spacer(modifier = Modifier.height(16.dp))
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ChangePinScreen(
    newPin: String,
    pinConfirm: String,
    pinError: String?,
    onPinChange: (String) -> Unit,
    onConfirmChange: (String) -> Unit,
    onBack: () -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Text(text = "\uD83D\uDD12", fontSize = 48.sp)
        Spacer(modifier = Modifier.height(12.dp))

        Text(
            text = "Change PIN",
            style = MaterialTheme.typography.titleLarge,
            fontWeight = FontWeight.Bold
        )

        Spacer(modifier = Modifier.height(24.dp))

        OutlinedTextField(
            value = newPin,
            onValueChange = { if (it.length <= 4 && it.all { c -> c.isDigit() }) onPinChange(it) },
            label = { Text("New PIN (4 digits)") },
            modifier = Modifier.fillMaxWidth(),
            singleLine = true
        )

        Spacer(modifier = Modifier.height(12.dp))

        OutlinedTextField(
            value = pinConfirm,
            onValueChange = { if (it.length <= 4 && it.all { c -> c.isDigit() }) onConfirmChange(it) },
            label = { Text("Confirm PIN") },
            modifier = Modifier.fillMaxWidth(),
            singleLine = true,
            isError = pinError != null
        )

        if (pinError != null) {
            Spacer(modifier = Modifier.height(4.dp))
            Text(pinError!!, color = MaterialTheme.colorScheme.error)
        }

        Spacer(modifier = Modifier.height(24.dp))

        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            OutlinedButton(
                onClick = onBack,
                modifier = Modifier.weight(1f)
            ) { Text("Cancel") }

            Button(
                onClick = {
                    if (newPin.length == 4 && pinConfirm.length == 4) {
                        onConfirmChange(pinConfirm)
                    }
                },
                modifier = Modifier.weight(1f),
                enabled = newPin.length == 4 && pinConfirm.length == 4
            ) { Text("Save") }
        }
    }
}
