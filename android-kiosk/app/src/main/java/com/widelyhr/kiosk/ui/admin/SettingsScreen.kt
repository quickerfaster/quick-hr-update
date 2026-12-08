package com.widelyhr.kiosk.ui.admin

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.DateRange
import androidx.compose.material.icons.filled.Download
import androidx.compose.material.icons.filled.Face
import androidx.compose.material.icons.filled.Sync
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Slider
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SettingsScreen(
    onBack: () -> Unit,
    onLogout: () -> Unit,
    onNavigateToEnrollment: () -> Unit = {},
    onNavigateToAttendanceRecords: () -> Unit = {},
    viewModel: SettingsViewModel = hiltViewModel()
) {
    val uiState by viewModel.uiState.collectAsStateWithLifecycle()

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Color(0xFF121212))
    ) {
        // Top bar
        TopAppBar(
            title = {
                Text("Settings", color = Color.White)
            },
            navigationIcon = {
                IconButton(onClick = onBack) {
                    Icon(Icons.Default.ArrowBack, "Back", tint = Color.White)
                }
            },
            colors = TopAppBarDefaults.topAppBarColors(
                containerColor = Color(0xFF1E1E1E)
            )
        )

        Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
                .padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            // Server URL
            SectionHeader("Server")
            OutlinedTextField(
                value = uiState.serverUrl,
                onValueChange = { viewModel.updateServerUrl(it) },
                label = { Text("Server URL", color = Color.White.copy(alpha = 0.6f)) },
                modifier = Modifier.fillMaxWidth(),
                singleLine = true,
                colors = androidx.compose.material3.OutlinedTextFieldDefaults.colors(
                    focusedTextColor = Color.White,
                    unfocusedTextColor = Color.White,
                    focusedBorderColor = Color(0xFF4CAF50),
                    unfocusedBorderColor = Color.White.copy(alpha = 0.3f)
                )
            )

            Divider(color = Color.White.copy(alpha = 0.1f))

            // Clocking
            SectionHeader("Clocking")
            SettingsToggle(
                label = "Kiosk Mode (Lock Screen)",
                checked = uiState.kioskMode,
                onCheckedChange = { viewModel.updateKioskMode(it) }
            )
            SettingsToggle(
                label = "Auto Clock-Out (8pm)",
                checked = uiState.autoClockOut,
                onCheckedChange = { viewModel.updateAutoClockOut(it) }
            )
            SettingsToggle(
                label = "Require Geofence for Clock-In",
                checked = uiState.requireGeofence,
                onCheckedChange = { viewModel.updateRequireGeofence(it) }
            )

            Button(
                onClick = { viewModel.forceAutoClockOut() },
                modifier = Modifier
                    .fillMaxWidth()
                    .height(40.dp),
                enabled = !uiState.isSyncing,
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFFF9800).copy(alpha = 0.3f)),
                shape = RoundedCornerShape(8.dp)
            ) {
                Text("Test Auto Clock-Out Now", color = Color(0xFFFF9800), fontSize = 13.sp)
            }

            Divider(color = Color.White.copy(alpha = 0.1f))

            // Sound
            SectionHeader("Sound")
            SettingsToggle(
                label = "Sound Effects",
                checked = uiState.soundEnabled,
                onCheckedChange = { viewModel.updateSoundEnabled(it) }
            )

            Divider(color = Color.White.copy(alpha = 0.1f))

            // Face Recognition
            SectionHeader("Face Recognition")
            Text(
                text = "Match Threshold: ${String.format("%.2f", uiState.faceMatchThreshold)}",
                color = Color.White.copy(alpha = 0.7f),
                fontSize = 14.sp
            )
            Slider(
                value = uiState.faceMatchThreshold,
                onValueChange = { viewModel.updateFaceMatchThreshold(it) },
                valueRange = 0.3f..0.9f,
                modifier = Modifier.fillMaxWidth(),
                colors = androidx.compose.material3.SliderDefaults.colors(
                    thumbColor = Color(0xFF4CAF50),
                    activeTrackColor = Color(0xFF4CAF50)
                )
            )

            Spacer(modifier = Modifier.height(12.dp))

            Button(
                onClick = onNavigateToEnrollment,
                modifier = Modifier
                    .fillMaxWidth()
                    .height(48.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF4CAF50)),
                shape = RoundedCornerShape(8.dp)
            ) {
                Icon(Icons.Default.Face, null, Modifier.size(20.dp))
                Spacer(Modifier.width(8.dp))
                Text("Enroll Employee Faces", color = Color.White, fontSize = 14.sp)
            }

            Divider(color = Color.White.copy(alpha = 0.1f))

            // Sync
            SectionHeader("Sync")
            Text(
                text = "Last Sync: ${uiState.lastSyncTime}",
                color = Color.White.copy(alpha = 0.7f),
                fontSize = 14.sp
            )

            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Button(
                    onClick = { viewModel.syncEmployees() },
                    modifier = Modifier.weight(1f),
                    enabled = !uiState.isSyncing,
                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF2196F3)),
                    shape = RoundedCornerShape(8.dp)
                ) {
                    if (uiState.isSyncing) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(16.dp),
                            color = Color.White,
                            strokeWidth = 2.dp
                        )
                    } else {
                        Icon(Icons.Default.Download, null, Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Download Employees", fontSize = 12.sp)
                    }
                }

                Button(
                    onClick = { viewModel.syncClockEvents() },
                    modifier = Modifier.weight(1f),
                    enabled = !uiState.isSyncing,
                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFFF9800)),
                    shape = RoundedCornerShape(8.dp)
                ) {
                    Icon(Icons.Default.Sync, null, Modifier.size(16.dp))
                    Spacer(Modifier.width(4.dp))
                    Text("Sync Events", fontSize = 12.sp)
                }
            }

            Spacer(modifier = Modifier.height(8.dp))

            Button(
                onClick = onNavigateToAttendanceRecords,
                modifier = Modifier
                    .fillMaxWidth()
                    .height(48.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF2196F3)),
                shape = RoundedCornerShape(8.dp)
            ) {
                Icon(Icons.Default.DateRange, null, Modifier.size(20.dp))
                Spacer(Modifier.width(8.dp))
                Text("Attendance Records", color = Color.White, fontSize = 14.sp)
            }

            Divider(color = Color.White.copy(alpha = 0.1f))

            // Danger zone
            SectionHeader("Danger Zone", Color(0xFFF44336))

            Button(
                onClick = { viewModel.clearLocalData() },
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFF44336)),
                shape = RoundedCornerShape(8.dp)
            ) {
                Icon(Icons.Default.Delete, null, Modifier.size(16.dp))
                Spacer(Modifier.width(4.dp))
                Text("Clear Local Data")
            }

            Button(
                onClick = onLogout,
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF757575)),
                shape = RoundedCornerShape(8.dp)
            ) {
                Icon(Icons.Default.Close, null, Modifier.size(16.dp))
                Spacer(Modifier.width(4.dp))
                Text("Logout (Return to Setup)")
            }

            Divider(color = Color.White.copy(alpha = 0.1f))

            // About
            SectionHeader("About")
            InfoRow("Version", uiState.appVersion)
            InfoRow("Device ID", uiState.deviceId)
            InfoRow("Company", uiState.companyName)
            InfoRow("Employees", "${uiState.employeeCount}")
            InfoRow("Pending Events", "${uiState.pendingEventCount}")

            Spacer(modifier = Modifier.height(32.dp))
        }
    }
}

@Composable
private fun SectionHeader(title: String, color: Color = Color(0xFF4CAF50)) {
    Text(
        text = title,
        color = color,
        fontSize = 14.sp,
        fontWeight = FontWeight.Bold,
        modifier = Modifier.padding(top = 8.dp)
    )
}

@Composable
private fun SettingsToggle(
    label: String,
    checked: Boolean,
    onCheckedChange: (Boolean) -> Unit
) {
    Row(
        modifier = Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.SpaceBetween,
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(
            text = label,
            color = Color.White,
            fontSize = 14.sp
        )
        Switch(
            checked = checked,
            onCheckedChange = onCheckedChange,
            colors = androidx.compose.material3.SwitchDefaults.colors(
                checkedThumbColor = Color(0xFF4CAF50),
                checkedTrackColor = Color(0xFF4CAF50).copy(alpha = 0.5f)
            )
        )
    }
}

@Composable
private fun InfoRow(label: String, value: String) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 4.dp),
        horizontalArrangement = Arrangement.SpaceBetween
    ) {
        Text(
            text = label,
            color = Color.White.copy(alpha = 0.6f),
            fontSize = 13.sp
        )
        Text(
            text = value,
            color = Color.White,
            fontSize = 13.sp
        )
    }
}
