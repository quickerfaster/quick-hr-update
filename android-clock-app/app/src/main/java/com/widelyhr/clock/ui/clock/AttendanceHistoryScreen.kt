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
import com.widelyhr.clock.data.network.dto.TimelineEvent
import com.widelyhr.clock.ui.components.TimelineItem
import java.time.Duration
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

/**
 * Full-screen attendance history with date-range filters and a
 * day-grouped summary.
 *
 * Opened from the Clock screen's "View All Attendance" button. Events are
 * grouped by day, each with a per-day total, newest first.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AttendanceHistoryScreen(
    uiState: ClockUiState,
    onBack: () -> Unit,
    onRangeSelected: (from: String, to: String) -> Unit
) {
    val today = remember { LocalDate.now() }
    var showCustomPicker by remember { mutableStateOf(false) }

    // Preset range detection for chip highlighting
    val isToday = uiState.historyFrom == today.toString() && uiState.historyTo == today.toString()
    val isLast7 = uiState.historyFrom == today.minusDays(6).toString() && uiState.historyTo == today.toString()
    val isThisMonth = uiState.historyFrom == today.withDayOfMonth(1).toString() && uiState.historyTo == today.toString()
    val isCustom = !isToday && !isLast7 && !isThisMonth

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
                    selected = isToday,
                    onClick = { onRangeSelected(today.toString(), today.toString()) },
                    label = { Text("Today") }
                )
                FilterChip(
                    selected = isLast7,
                    onClick = { onRangeSelected(today.minusDays(6).toString(), today.toString()) },
                    label = { Text("7 days") }
                )
                FilterChip(
                    selected = isThisMonth,
                    onClick = { onRangeSelected(today.withDayOfMonth(1).toString(), today.toString()) },
                    label = { Text("This month") }
                )
                FilterChip(
                    selected = isCustom,
                    onClick = { showCustomPicker = true },
                    label = { Text("Custom") }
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
                    val groups = remember(uiState.historyEvents) {
                        groupEventsByDay(uiState.historyEvents)
                    }

                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(bottom = 24.dp)
                    ) {
                        groups.forEach { group ->
                            item(key = "header-${group.date}") {
                                DayHeader(group)
                            }
                            items(group.events, key = { "${group.date}-${it.timestamp}-${it.eventType}" }) { event ->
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

    // ── Custom date range picker ──────────────────────────────────
    if (showCustomPicker) {
        CustomRangePickerDialog(
            onDismiss = { showCustomPicker = false },
            onConfirm = { from, to ->
                showCustomPicker = false
                onRangeSelected(from, to)
            }
        )
    }
}

/**
 * A single day's events with a computed total.
 */
private data class DayGroup(
    val date: LocalDate,
    val events: List<TimelineEvent>,
    val totalHours: Double
)

@Composable
private fun DayHeader(group: DayGroup) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 8.dp),
        horizontalArrangement = Arrangement.SpaceBetween,
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(
            text = group.date.format(DateTimeFormatter.ofPattern("EEE, d MMM", Locale.getDefault())),
            style = MaterialTheme.typography.labelLarge,
            fontWeight = FontWeight.SemiBold,
            color = MaterialTheme.colorScheme.primary
        )
        if (group.totalHours > 0) {
            Text(
                text = String.format(Locale.getDefault(), "%.1fh", group.totalHours),
                style = MaterialTheme.typography.labelMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun CustomRangePickerDialog(
    onDismiss: () -> Unit,
    onConfirm: (from: String, to: String) -> Unit
) {
    val state = rememberDateRangePickerState()

    DatePickerDialog(
        onDismissRequest = onDismiss,
        confirmButton = {
            TextButton(
                onClick = {
                    val start = state.selectedStartDateMillis
                    val end = state.selectedEndDateMillis
                    if (start != null && end != null) {
                        onConfirm(millisToDate(start), millisToDate(end))
                    }
                }
            ) { Text("Apply") }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("Cancel") }
        }
    ) {
        DateRangePicker(
            state = state,
            title = {
                Text(
                    "Select date range",
                    modifier = Modifier.padding(start = 24.dp, top = 16.dp)
                )
            }
        )
    }
}

// ── Helpers ───────────────────────────────────────────────────────

private fun millisToDate(millis: Long): String {
    return Instant.ofEpochMilli(millis)
        .atZone(ZoneId.of("UTC"))
        .toLocalDate()
        .toString()
}

private fun parseLocalDate(isoTimestamp: String): LocalDate? {
    return try {
        Instant.parse(isoTimestamp).atZone(ZoneId.systemDefault()).toLocalDate()
    } catch (_: Exception) {
        null
    }
}

/**
 * Group events by local day (newest day first), computing per-day hours
 * by pairing clock-in/out events chronologically.
 */
private fun groupEventsByDay(events: List<TimelineEvent>): List<DayGroup> {
    return events
        .mapNotNull { e -> parseLocalDate(e.timestamp)?.let { it to e } }
        .groupBy({ it.first }, { it.second })
        .map { (date, dayEvents) ->
            DayGroup(
                date = date,
                events = dayEvents.sortedByDescending { it.timestamp },
                totalHours = calculateDayHours(dayEvents)
            )
        }
        .sortedByDescending { it.date }
}

private fun calculateDayHours(events: List<TimelineEvent>): Double {
    val sorted = events.sortedBy { it.timestamp } // chronological
    var totalMinutes = 0.0
    var clockIn: Instant? = null

    for (e in sorted) {
        val instant = try {
            Instant.parse(e.timestamp)
        } catch (_: Exception) {
            continue
        }

        val isIn = e.eventType.contains("check-in") || e.eventType == "clock_in"
        val isOut = e.eventType.contains("check-out") || e.eventType == "clock_out"

        when {
            isIn -> clockIn = instant
            isOut && clockIn != null -> {
                totalMinutes += Duration.between(clockIn, instant).toMinutes().toDouble()
                clockIn = null
            }
        }
    }

    return totalMinutes / 60.0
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
