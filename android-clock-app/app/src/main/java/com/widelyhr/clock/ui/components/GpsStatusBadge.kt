package com.widelyhr.clock.ui.components

import androidx.compose.foundation.layout.*
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.widelyhr.clock.ui.theme.ClockColors

@Composable
fun GpsStatusBadge(
    status: String,
    modifier: Modifier = Modifier
) {
    val isOk = status.contains("Within", ignoreCase = true)
    val color = when {
        isOk -> ClockColors.clockInGreen
        status.contains("Permission", ignoreCase = true) -> ClockColors.warningOrange
        status.contains("weak", ignoreCase = true) -> ClockColors.warningOrange
        else -> ClockColors.textSecondary
    }

    Row(
        modifier = modifier.fillMaxWidth(),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center
    ) {
        Text(
            text = "\uD83D\uDCCD",
            fontSize = 14.sp
        )
        Spacer(modifier = Modifier.width(4.dp))
        Text(
            text = status,
            style = MaterialTheme.typography.bodySmall,
            color = color,
            fontWeight = if (isOk) FontWeight.Normal else FontWeight.Medium
        )
    }
}
