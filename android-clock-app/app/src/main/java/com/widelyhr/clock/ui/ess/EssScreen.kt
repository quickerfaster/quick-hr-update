package com.widelyhr.clock.ui.ess

import android.annotation.SuppressLint
import android.content.Intent
import android.net.Uri
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.layout.*
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccessTime
import androidx.compose.material.icons.filled.OpenInBrowser
import androidx.compose.material.icons.filled.Person
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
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
    val context = LocalContext.current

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

    Column(modifier = Modifier.fillMaxSize()) {
        // "Open in Browser" fallback button
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 8.dp, vertical = 4.dp),
            horizontalArrangement = Arrangement.End
        ) {
            TextButton(
                onClick = {
                    val intent = Intent(Intent.ACTION_VIEW, Uri.parse(essUrl))
                    context.startActivity(intent)
                }
            ) {
                Icon(
                    Icons.Default.OpenInBrowser,
                    contentDescription = "Open in browser",
                    modifier = Modifier.size(16.dp)
                )
                Spacer(modifier = Modifier.width(4.dp))
                Text("Open in Browser", fontSize = 12.sp)
            }
        }

        // WebView
        AndroidView(
            factory = { ctx ->
                WebView(ctx).apply {
                    // Enable remote debugging (Chrome DevTools via chrome://inspect)
                    if (android.os.Build.VERSION.SDK_INT >= android.os.Build.VERSION_CODES.KITKAT) {
                        WebView.setWebContentsDebuggingEnabled(true)
                    }

                    settings.apply {
                        javaScriptEnabled = true
                        domStorageEnabled = true
                        allowFileAccess = false
                        // Allow mixed content (HTTPS site loading HTTP resources)
                        mixedContentMode = android.webkit.WebSettings.MIXED_CONTENT_ALWAYS_ALLOW
                        // Improve rendering
                        loadWithOverviewMode = true
                        useWideViewPort = true
                        builtInZoomControls = true
                        displayZoomControls = false
                        // Set modern Chrome Mobile User-Agent for better server-side mobile detection
                        userAgentString = "Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.6723.102 Mobile Safari/537.36 WidelyHR-ClockApp/1.0"
                    }

                    addJavascriptInterface(object {
                        @JavascriptInterface
                        fun getAuthToken(): String = token
                    }, "WidelyHR")

                    // WebChromeClient — required for alert(), confirm(), file choosers,
                    // and proper rendering of dropdowns/offcanvas/drawers
                    webChromeClient = object : WebChromeClient() {
                        override fun onReceivedTitle(view: WebView, title: String) {
                            super.onReceivedTitle(view, title)
                        }
                    }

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
            modifier = Modifier
                .fillMaxSize()
                .weight(1f)
        )
    }
}
