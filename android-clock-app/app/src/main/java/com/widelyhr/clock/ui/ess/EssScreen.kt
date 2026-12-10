package com.widelyhr.clock.ui.ess

import android.content.Intent
import android.net.Uri
import androidx.browser.customtabs.CustomTabsIntent
import androidx.compose.foundation.layout.*
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccessTime
import androidx.compose.material.icons.filled.OpenInBrowser
import androidx.compose.material.icons.filled.Person
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.widelyhr.clock.data.repository.SettingsRepository
import androidx.core.net.toUri

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun MainScreenWithEss(
    onLogout: () -> Unit,
    clockViewModel: com.widelyhr.clock.ui.clock.ClockViewModel,
    settingsRepository: SettingsRepository?
) {
    var selectedTab by remember { mutableIntStateOf(0) }
    var baseUrl by remember { mutableStateOf("") }

    LaunchedEffect(Unit) {
        settingsRepository?.let {
            baseUrl = it.getBaseUrl()
        }
    }

    val context = LocalContext.current

    // Launch Chrome Custom Tab when ESS tab is selected
    LaunchedEffect(selectedTab) {
        if (selectedTab == 1 && baseUrl.isNotBlank()) {
            // Reset to Clock tab so returning to app shows clock
            selectedTab = 0
            // Open ESS in Chrome Custom Tab
            val normalized = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
            val essUrl = "${normalized}hr/my-portal"

            val builder = CustomTabsIntent.Builder()
            builder.setShowTitle(true)
            builder.setInstantAppsEnabled(true)
            builder.setToolbarColor(0xFF1565C0.toInt()) // Blue 800

            val customTabsIntent = builder.build()
            customTabsIntent.launchUrl(context, essUrl.toUri())
        }
    }

    Scaffold(
        bottomBar = {
            NavigationBar {
                NavigationBarItem(
                    selected = selectedTab == 0,
                    onClick = { selectedTab = 0 },
                    icon = { Icon(Icons.Default.AccessTime, contentDescription = "Clock") },
                    label = { Text("Clock") }
                )
                NavigationBarItem(
                    selected = selectedTab == 1,
                    onClick = { selectedTab = 1 },
                    icon = { Icon(Icons.Default.Person, contentDescription = "ESS") },
                    label = { Text("ESS") }
                )
            }
        }
    ) { padding ->
        Box(modifier = Modifier.padding(padding)) {
            when (selectedTab) {
                0 -> {
                    com.widelyhr.clock.ui.clock.ClockScreen(
                        viewModel = clockViewModel,
                        onLogout = onLogout
                    )
                }
                1 -> {
                    // ESS tab — shown briefly while Chrome Custom Tab launches,
                    // or if base URL is not configured
                    EssPlaceholder(baseUrl = baseUrl)
                }
            }
        }
    }
}

@Composable
fun EssPlaceholder(baseUrl: String) {
    val context = LocalContext.current

    if (baseUrl.isBlank()) {
        Box(
            modifier = Modifier.fillMaxSize(),
            contentAlignment = Alignment.Center
        ) {
            Text(
                text = "Server URL not configured.\nPlease set up your server URL in Settings.",
                textAlign = TextAlign.Center,
                modifier = Modifier.padding(32.dp)
            )
        }
        return
    }

    val normalized = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
    val essUrl = "${normalized}hr/my-portal"

    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Icon(
            Icons.Default.OpenInBrowser,
            contentDescription = null,
            modifier = Modifier.size(48.dp),
            tint = MaterialTheme.colorScheme.primary
        )
        Spacer(modifier = Modifier.height(16.dp))
        Text(
            text = "ESS Portal",
            style = MaterialTheme.typography.headlineSmall,
            fontWeight = FontWeight.Bold
        )
        Spacer(modifier = Modifier.height(8.dp))
        Text(
            text = "Opening in your browser...",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
        Spacer(modifier = Modifier.height(24.dp))
        Button(
            onClick = {
                val intent = Intent(Intent.ACTION_VIEW, Uri.parse(essUrl))
                context.startActivity(intent)
            }
        ) {
            Icon(
                Icons.Default.OpenInBrowser,
                contentDescription = null,
                modifier = Modifier.size(18.dp)
            )
            Spacer(modifier = Modifier.width(8.dp))
            Text("Open in Browser")
        }
        Spacer(modifier = Modifier.height(8.dp))
        Text(
            text = "Tap if it doesn't open automatically",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.6f)
        )
    }
}
