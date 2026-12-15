package com.widelyhr.clock.ui.clock

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.widelyhr.clock.ui.components.TimelineItem
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

/**
 * Full-screen attendance history with date-range filters.
 *
 * Opened from the Clock screen's "View All Attendance" button. Shows all
 * clock events for the selected range, newest first — mirroring the kiosk
 * attendance page.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AttendanceHistoryScreen(
    uiState: ClockUiState,
    onBack: () -> Unit,
    onRangeSelected: (from: String, to: String) -> Unit
) {
    val today = remember { LocalDate.now() }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("My Attendance") },
                navigationIcon = {
                    IconButton(onClick = onBack) {
                        Icon(
                            Icons.AutoMirrored.Filled.ArrowBack,
                            contentDescription = "Back"
                        )
                    }
                }
            )
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
        ) {
            // ── Range filter chips ────────────────────────────────
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 8.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                FilterChip(
                    selected = uiState.historyFrom == today.toString(),
                    onClick = {
                        onRangeSelected(today.toString(), today.toString())
                    },
                    label = { Text("Today") }
                )
                FilterChip(
                    selected = uiState.historyFrom == today.minusDays(6).toString(),
                    onClick = {
                        onRangeSelected(today.minusDays(6).toString(), today.toString())
                    },
                    label = { Text("Last 7 days") }
                )
                FilterChip(
                    selected = uiState.historyFrom == today.withDayOfMonth(1).toString(),
                    onClick = {
                        onRangeSelected(today.withDayOfMonth(1).toString(), today.toString())
                    },
                    label = { Text("This month") }
                )
            }

            // ── Range label + total hours ─────────────────────────
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    text = formatRange(uiState.historyFrom, uiState.historyTo),
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
                if (uiState.historyTotalHours != "0.0" && uiState.historyTotalHours != "0.00") {
                    Text(
                        text = "${uiState.historyTotalHours}h total",
                        style = MaterialTheme.typography.bodySmall,
                        fontWeight = FontWeight.SemiBold,
                        color = MaterialTheme.colorScheme.primary
                    )
                }
            }

            HorizontalDivider(modifier = Modifier.padding(vertical = 8.dp))

            // ── Content ───────────────────────────────────────────
            when {
                uiState.historyLoading -> {
                    Box(
                        modifier = Modifier.fillMaxSize(),
                        contentAlignment = Alignment.Center
                    ) {
                        CircularProgressIndicator()
                    }
                }

                uiState.historyError != null -> {
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(24.dp),
                        contentAlignment = Alignment.Center
                    ) {
                        Text(
                            text = uiState.historyError,
                            color = MaterialTheme.colorScheme.error,
                            style = MaterialTheme.typography.bodyMedium
                        )
                    }
                }

                uiState.historyEvents.isEmpty() -> {
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(24.dp),
                        contentAlignment = Alignment.Center
                    ) {
                        Text(
                            text = "No clock events in this period",
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                }

                else -> {
                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(bottom = 24.dp)
                    ) {
                        items(uiState.historyEvents) { event ->
                            TimelineItem(
                                eventType = event.eventType,
                                timestamp = event.timestamp,
                                method = event.method
                            )
                        }
                    }
                }
            }
        }
    }
}

private fun formatRange(from: String, to: String): String {
    if (from.isBlank() || to.isBlank()) return ""
    return try {
        val fmt = DateTimeFormatter.ofPattern("d MMM yyyy", Locale.getDefault())
        val f = LocalDate.parse(from).format(fmt)
        val t = LocalDate.parse(to).format(fmt)
        if (from == to) f else "$f – $t"
    } catch (_: Exception) {
        "$from – $to"
    }
}
