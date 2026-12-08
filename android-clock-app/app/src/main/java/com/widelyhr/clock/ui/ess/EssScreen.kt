package com.widelyhr.clock.ui.ess

import android.annotation.SuppressLint
import android.webkit.JavascriptInterface
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.layout.*
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccessTime
import androidx.compose.material.icons.filled.Person
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import com.widelyhr.clock.data.repository.SettingsRepository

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
                    EssWebView(
                        baseUrl = baseUrl,
                        settingsRepository = settingsRepository
                    )
                }
            }
        }
    }
}

@SuppressLint("SetJavaScriptEnabled")
@Composable
fun EssWebView(
    baseUrl: String,
    settingsRepository: SettingsRepository?
) {
    var token by remember { mutableStateOf("") }

    LaunchedEffect(Unit) {
        settingsRepository?.let {
            token = it.getAuthToken()
        }
    }

    val essUrl = if (baseUrl.isNotBlank()) {
        val normalized = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
        "${normalized}hr/my-portal"
    } else ""

    if (essUrl.isBlank()) {
        Box(modifier = Modifier.fillMaxSize()) {
            Text(
                text = "Server URL not configured",
                modifier = Modifier.padding(16.dp)
            )
        }
        return
    }

    AndroidView(
        factory = { context ->
            WebView(context).apply {
                settings.javaScriptEnabled = true
                settings.domStorageEnabled = true
                settings.allowFileAccess = false

                addJavascriptInterface(object {
                    @JavascriptInterface
                    fun getAuthToken(): String = token
                }, "WidelyHR")

                webViewClient = object : WebViewClient() {
                    override fun onPageFinished(view: WebView, url: String) {
                        super.onPageFinished(view, url)
                        // Inject token into localStorage
                        view.evaluateJavascript("""
                            localStorage.setItem('auth_token', '${token}');
                        """.trimIndent(), null)
                    }
                }

                loadUrl(essUrl)
            }
        },
        modifier = Modifier.fillMaxSize()
    )
}
