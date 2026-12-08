package com.widelyhr.clock.ui.components

import androidx.compose.foundation.layout.*
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.widelyhr.clock.ui.theme.ClockColors
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

@Composable
fun TimelineItem(
    eventType: String,
    timestamp: String,
    method: String?,
    modifier: Modifier = Modifier
) {
    val (icon, label, color) = when {
        eventType.contains("check-in") || eventType == "clock_in" -> Triple(
            "\uD83D\uDFE2", "Clocked In", ClockColors.clockInGreen
        )
        eventType.contains("check-out") || eventType == "clock_out" -> Triple(
            "\uD83D\uDD34", "Clocked Out", ClockColors.clockOutRed
        )
        eventType.contains("break_start") -> Triple(
            "\u2615", "Break Start", ClockColors.breakYellow
        )
        eventType.contains("break_end") -> Triple(
            "\u2615", "Break End", ClockColors.breakYellow
        )
        else -> Triple("\u23F3", eventType.replace("_", " ").replaceFirstChar { it.uppercase() }, ClockColors.textSecondary)
    }

    Row(
        modifier = modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(text = icon, fontSize = 18.sp)

        Spacer(modifier = Modifier.width(12.dp))

        Column(modifier = Modifier.weight(1f)) {
            Text(
                text = label,
                style = MaterialTheme.typography.bodyMedium,
                fontWeight = FontWeight.Medium
            )
            if (method != null && method != "pin") {
                Text(
                    text = "via $method",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }

        Text(
            text = formatTimelineTimestamp(timestamp),
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
    }
}

private fun formatTimelineTimestamp(isoTimestamp: String): String {
    return try {
        val instant = Instant.parse(isoTimestamp)
        val formatter = DateTimeFormatter.ofPattern("h:mm a", Locale.getDefault())
        formatter.format(instant.atZone(ZoneId.systemDefault()))
    } catch (e: Exception) {
        isoTimestamp
    }
}
