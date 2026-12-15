package com.widelyhr.clock.ui.clock

import android.Manifest
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.ui.graphics.Color
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Coffee
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color as ComposeColor
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.widelyhr.clock.data.repository.SettingsRepository
import com.widelyhr.clock.ui.components.EmployeeAvatar
import com.widelyhr.clock.ui.components.GpsStatusBadge
import com.widelyhr.clock.ui.components.TimelineItem
import com.widelyhr.clock.ui.login.PinSetupScreen
import com.widelyhr.clock.ui.settings.SettingsScreen
import com.widelyhr.clock.ui.theme.ClockColors

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ClockScreen(
    viewModel: ClockViewModel = hiltViewModel(),
    onLogout: (() -> Unit)? = null,
    settingsRepository: SettingsRepository? = null
) {
    val uiState by viewModel.uiState.collectAsState()
    val context = LocalContext.current

    // Location permission launcher
    val locationPermissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            viewModel.onGpsPermissionGranted()
        }
    }

    // Request location permission when GPS is needed
    LaunchedEffect(uiState.gpsStatus) {
        if (uiState.gpsStatus == "GPS: Permission needed") {
            locationPermissionLauncher.launch(Manifest.permission.ACCESS_FINE_LOCATION)
        }
    }

    if (uiState.showSettings) {
        SettingsScreen(
            onDismiss = { viewModel.toggleSettings() },
            onLogout = {
                viewModel.logout()
                onLogout?.invoke()
            },
            settingsRepository = settingsRepository
        )
        return
    }

    // Full-screen attendance history
    if (uiState.showAttendanceHistory) {
        AttendanceHistoryScreen(
            uiState = uiState,
            onBack = { viewModel.closeAttendanceHistory() },
            onRangeSelected = { from, to -> viewModel.setHistoryRange(from, to) }
        )
        return
    }

    // PIN entry overlay
    if (uiState.showPinEntry) {
        PinEntryOverlay(
            pinEntry = uiState.pinEntry,
            pinError = uiState.pinError,
            actionLabel = when (uiState.pendingAction) {
                "clock_in" -> "Clock In"
                "clock_out" -> "Clock Out"
                "break_start" -> "Start Break"
                "break_end" -> "End Break"
                else -> "Verify"
            },
            onDigitEntered = { viewModel.onPinDigitEntered(it) },
            onBackspace = { viewModel.onPinBackspace() },
            onConfirm = { viewModel.confirmPin() },
            onCancel = { viewModel.cancelPinEntry() }
        )
        return
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
    ) {
        // Top bar
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 12.dp),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                EmployeeAvatar(
                    profilePictureUrl = uiState.employeeProfilePictureUrl,
                    displayName = uiState.employeeDisplayName,
                    size = 40.dp
                )
                Spacer(modifier = Modifier.width(12.dp))
                Column {
                    Text(
                        text = uiState.employeeDisplayName.ifBlank { "Employee" },
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.SemiBold
                    )
                    Text(
                        text = uiState.employeeNumber,
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }

            IconButton(onClick = { viewModel.toggleSettings() }) {
                Icon(Icons.Default.Settings, contentDescription = "Settings")
            }
        }

        Spacer(modifier = Modifier.height(8.dp))

        // Error banner
        if (uiState.error != null) {
            Surface(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp),
                color = MaterialTheme.colorScheme.errorContainer,
                shape = RoundedCornerShape(8.dp)
            ) {
                Text(
                    text = uiState.error!!,
                    modifier = Modifier.padding(12.dp),
                    color = MaterialTheme.colorScheme.onErrorContainer,
                    style = MaterialTheme.typography.bodyMedium
                )
            }
            Spacer(modifier = Modifier.height(8.dp))
        }

        // Success message
        if (uiState.successMessage != null) {
            Surface(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp),
                color = MaterialTheme.colorScheme.primaryContainer,
                shape = RoundedCornerShape(8.dp)
            ) {
                Text(
                    text = uiState.successMessage!!,
                    modifier = Modifier.padding(12.dp),
                    color = MaterialTheme.colorScheme.onPrimaryContainer,
                    style = MaterialTheme.typography.bodyMedium
                )
            }
            Spacer(modifier = Modifier.height(8.dp))

            // Auto-dismiss success after 3 seconds
            LaunchedEffect(uiState.successMessage) {
                kotlinx.coroutines.delay(3000)
                viewModel.dismissSuccessMessage()
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Main status card
        Card(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp)
                .height(160.dp),
            shape = RoundedCornerShape(16.dp),
            colors = CardDefaults.cardColors(
                containerColor = when (uiState.clockStatus) {
                    "clocked_in" -> ClockColors.clockInGreen
                    "on_break" -> ClockColors.breakYellow
                    else -> MaterialTheme.colorScheme.surfaceVariant
                }
            )
        ) {
            Column(
                modifier = Modifier.fillMaxSize(),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.Center
            ) {
                val emoji = when (uiState.clockStatus) {
                    "clocked_in" -> "\uD83D\uDFE2"
                    "on_break" -> "\uD83D\uDFE1"
                    else -> "\u26AA"
                }
                Text(text = emoji, fontSize = 32.sp)

                val statusText = when (uiState.clockStatus) {
                    "clocked_in" -> "CLOCKED IN"
                    "on_break" -> "ON BREAK"
                    else -> "CLOCKED OUT"
                }
                Text(
                    text = statusText,
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.Bold,
                    color = when (uiState.clockStatus) {
                        "clocked_out" -> MaterialTheme.colorScheme.onSurface
                        else -> ComposeColor.White
                    }
                )

                if (uiState.clockStatus != "clocked_out") {
                    Text(
                        text = "Since ${uiState.clockTimeLabel}",
                        color = when (uiState.clockStatus) {
                            "clocked_out" -> MaterialTheme.colorScheme.onSurface
                            else -> ComposeColor.White
                        }.copy(alpha = 0.8f)
                    )
                }

                if (uiState.totalHours != "0.0" && uiState.totalHours != "0.00") {
                    Text(
                        text = "${uiState.totalHours}h today",
                        color = when (uiState.clockStatus) {
                            "clocked_out" -> MaterialTheme.colorScheme.onSurface
                            else -> ComposeColor.White
                        }.copy(alpha = 0.8f)
                    )
                }
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Action buttons
        Column(
            modifier = Modifier.padding(horizontal = 16.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            when (uiState.clockStatus) {
                "clocked_out" -> {
                    Button(
                        onClick = { viewModel.requestClockIn() },
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(56.dp),
                        enabled = !uiState.isSubmitting,
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = ClockColors.clockInGreen
                        )
                    ) {
                        if (uiState.isSubmitting) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(24.dp),
                                color = ComposeColor.White
                            )
                        } else {
                            Text("\uD83D\uDFE2 Clock In", fontSize = 18.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                }
                "clocked_in" -> {
                    // Break button
                    if (uiState.policies?.breakTrackingEnabled == true) {
                        OutlinedButton(
                            onClick = { viewModel.requestBreakStart() },
                            modifier = Modifier
                                .fillMaxWidth()
                                .height(48.dp),
                            shape = RoundedCornerShape(12.dp)
                        ) {
                            Icon(Icons.Default.Coffee, contentDescription = null)
                            Spacer(modifier = Modifier.width(8.dp))
                            Text("\u2615 Start Break")
                        }
                    }

                    Button(
                        onClick = { viewModel.requestClockOut() },
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(56.dp),
                        enabled = !uiState.isSubmitting,
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = ClockColors.clockOutRed
                        )
                    ) {
                        if (uiState.isSubmitting) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(24.dp),
                                color = ComposeColor.White
                            )
                        } else {
                            Text("\uD83D\uDD34 Clock Out", fontSize = 18.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                }
                "on_break" -> {
                    Button(
                        onClick = { viewModel.requestBreakEnd() },
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(56.dp),
                        enabled = !uiState.isSubmitting,
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = ClockColors.clockInGreen
                        )
                    ) {
                        Text("\uD83D\uDFE2 End Break", fontSize = 18.sp, fontWeight = FontWeight.Bold)
                    }

                    OutlinedButton(
                        onClick = { viewModel.requestClockOut() },
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(48.dp),
                        shape = RoundedCornerShape(12.dp)
                    ) {
                        Text("\uD83D\uDD34 Clock Out (Skip Break)")
                    }
                }
            }
        }

        Spacer(modifier = Modifier.height(12.dp))

        // GPS status
        GpsStatusBadge(
            status = uiState.gpsStatus,
            modifier = Modifier.padding(horizontal = 16.dp)
        )

        Spacer(modifier = Modifier.height(20.dp))

        // Today's timeline
        Text(
            text = "─── Today's Timeline ───",
            style = MaterialTheme.typography.titleSmall,
            fontWeight = FontWeight.SemiBold,
            modifier = Modifier.padding(horizontal = 16.dp),
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )

        Spacer(modifier = Modifier.height(8.dp))

        if (uiState.timelineEvents.isEmpty()) {
            Text(
                text = "No clock events today",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)
            )
        } else {
            uiState.timelineEvents.forEach { event ->
                TimelineItem(
                    eventType = event.eventType,
                    timestamp = event.timestamp,
                    method = event.method
                )
            }
        }

        Spacer(modifier = Modifier.height(12.dp))

        // View full attendance history
        OutlinedButton(
            onClick = { viewModel.openAttendanceHistory() },
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp)
                .height(48.dp),
            shape = RoundedCornerShape(12.dp)
        ) {
            Text("View All Attendance")
        }

        Spacer(modifier = Modifier.height(32.dp))
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PinEntryOverlay(
    pinEntry: String,
    pinError: String?,
    actionLabel: String,
    onDigitEntered: (String) -> Unit,
    onBackspace: () -> Unit,
    onConfirm: () -> Unit,
    onCancel: () -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Text(text = "\uD83D\uDD12", fontSize = 48.sp)
        Spacer(modifier = Modifier.height(12.dp))

        Text(
            text = "Enter PIN to $actionLabel",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.SemiBold
        )

        Spacer(modifier = Modifier.height(16.dp))

        // PIN dots
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            repeat(4) { index ->
                Box(
                    modifier = Modifier
                        .size(20.dp)
                        .clip(CircleShape)
                        .background(
                            if (index < pinEntry.length)
                                MaterialTheme.colorScheme.primary
                            else
                                MaterialTheme.colorScheme.surfaceVariant
                        )
                )
            }
        }

        if (pinError != null) {
            Spacer(modifier = Modifier.height(8.dp))
            Text(pinError, color = MaterialTheme.colorScheme.error)
        }

        Spacer(modifier = Modifier.height(20.dp))

        // Keypad
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            for (row in listOf(listOf("1", "2", "3"), listOf("4", "5", "6"), listOf("7", "8", "9"))) {
                Row(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    modifier = Modifier.fillMaxWidth()
                ) {
                    row.forEach { digit ->
                        OutlinedButton(
                            onClick = { onDigitEntered(digit) },
                            modifier = Modifier.weight(1f).height(52.dp),
                            shape = RoundedCornerShape(12.dp)
                        ) { Text(digit, fontSize = 20.sp) }
                    }
                }
            }
            Row(
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier.fillMaxWidth()
            ) {
                TextButton(
                    onClick = onCancel,
                    modifier = Modifier.weight(1f)
                ) { Text("Cancel") }

                OutlinedButton(
                    onClick = onBackspace,
                    modifier = Modifier.weight(1f).height(52.dp),
                    shape = RoundedCornerShape(12.dp)
                ) { Text("\u232B", fontSize = 20.sp) }

                Button(
                    onClick = onConfirm,
                    modifier = Modifier.weight(1f).height(52.dp),
                    enabled = pinEntry.length == 4,
                    shape = RoundedCornerShape(12.dp)
                ) { Text("OK", fontSize = 16.sp) }
            }
        }
    }
}
