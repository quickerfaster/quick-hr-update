package com.widelyhr.kiosk.ui.admin

import android.content.Context
import android.util.Log
import android.widget.Toast
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.widelyhr.kiosk.data.network.KioskApiService
import com.widelyhr.kiosk.data.network.RetrofitClient
import com.widelyhr.kiosk.data.network.dto.ActivateRequest
import com.widelyhr.kiosk.data.repository.EmployeeRepository
import com.widelyhr.kiosk.data.repository.SettingsRepository
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.runBlocking
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.io.IOException
import java.net.ConnectException
import java.net.SocketTimeoutException
import java.util.concurrent.TimeUnit
import javax.inject.Inject

data class ActivationUiState(
    val serverUrl: String = "https://agriwatts-demo.quickerfaster.com",
    val activationCode: String = "",
    val shortCode: String = "",
    val isActivating: Boolean = false,
    val isPolling: Boolean = false,
    val activationSuccess: Boolean = false,
    val companyName: String = "",
    val errorMessage: String? = null,
    val showManualEntry: Boolean = false
)

@HiltViewModel
class ActivationViewModel @Inject constructor(
    private val settingsRepository: SettingsRepository,
    private val employeeRepository: EmployeeRepository,
    private val apiService: KioskApiService,
    @ApplicationContext private val context: Context
) : ViewModel() {

    private val _uiState = MutableStateFlow(ActivationUiState())
    val uiState: StateFlow<ActivationUiState> = _uiState.asStateFlow()

    private var pollingJob: kotlinx.coroutines.Job? = null

    fun updateServerUrl(url: String) {
        _uiState.value = _uiState.value.copy(serverUrl = url)
    }

    fun updateActivationCode(code: String) {
        _uiState.value = _uiState.value.copy(activationCode = code.uppercase())
    }

    fun toggleManualEntry() {
        _uiState.value = _uiState.value.copy(
            showManualEntry = !_uiState.value.showManualEntry
        )
    }

    fun onQrCodeScanned(scannedText: String) {
        // Try to extract activation code and server URL from the scanned text
        // Could be a URL like https://hr-consuming-app.test/activate?code=ABC123
        // or a plain code like XXXX-XXXX-XXXX
        val (code, serverUrl) = extractCodeAndUrlFromQrText(scannedText)

        val newState = _uiState.value.copy(
            activationCode = code,
            errorMessage = null
        )

        // If the QR code contained a server URL, update it
        if (serverUrl != null) {
            _uiState.value = newState.copy(serverUrl = serverUrl)
        } else {
            _uiState.value = newState
        }

        if (code.length <= 8) {
            // Short code — use polling flow
            startPolling(code)
        } else {
            // Full activation code — use direct activation
            activate()
        }
    }

    private fun extractCodeAndUrlFromQrText(text: String): Pair<String, String?> {
        try {
            val uri = java.net.URI(text)
            val scheme = uri.scheme
            if (scheme == "http" || scheme == "https") {
                // Extract server URL (scheme + host, optionally port)
                val serverUrl = if (uri.port > 0) {
                    "${scheme}://${uri.host}:${uri.port}"
                } else {
                    "${scheme}://${uri.host}"
                }

                val query = uri.query
                if (query != null) {
                    val params = query.split("&").associate {
                        val parts = it.split("=", limit = 2)
                        parts[0] to (parts.getOrNull(1) ?: "")
                    }
                    params["code"]?.let { return Pair(it, serverUrl) }
                }

                // Check path segments for a code
                val path = uri.path
                if (path != null) {
                    val segments = path.split("/").filter { it.isNotBlank() }
                    if (segments.isNotEmpty()) {
                        val lastSegment = segments.last()
                        if (lastSegment.length in 4..20 && lastSegment.any { it.isLetterOrDigit() }) {
                            return Pair(lastSegment, serverUrl)
                        }
                    }
                }
            }
        } catch (_: Exception) { }

        // If not a URL, use the raw text (trimmed)
        return Pair(text.trim(), null)
    }

    fun activate() {
        val state = _uiState.value
        if (state.activationCode.isBlank()) {
            _uiState.value = state.copy(errorMessage = "Please enter an activation code")
            return
        }

        _uiState.value = state.copy(isActivating = true, errorMessage = null)

        viewModelScope.launch {
            // Save the server URL first
            settingsRepository.saveBaseUrl(state.serverUrl)

            // Build a fresh Retrofit instance with the entered URL,
            // including HostHeaderInterceptor for adb reverse compatibility
            // and HttpLoggingInterceptor for debugging.
            // Ensure the URL has a scheme — OkHttp requires it for base URLs.
            val urlWithScheme = if (!state.serverUrl.startsWith("http://") && !state.serverUrl.startsWith("https://")) {
                "http://${state.serverUrl}"
            } else {
                state.serverUrl
            }
            val normalizedUrl = if (urlWithScheme.endsWith("/")) urlWithScheme else "${urlWithScheme}/"
            Log.d("ActivationVM", "Normalized URL: $normalizedUrl")

            val loggingInterceptor = HttpLoggingInterceptor().apply {
                level = HttpLoggingInterceptor.Level.BODY
            }

            val hostInterceptor = com.widelyhr.kiosk.data.network.HostHeaderInterceptor(state.serverUrl)

            val client = OkHttpClient.Builder()
                .addInterceptor { chain ->
                    val token = runBlocking { settingsRepository.getAuthToken() }
                    val request = if (token.isNotBlank()) {
                        chain.request().newBuilder()
                            .header("Authorization", "Bearer $token")
                            .header("Accept", "application/json")
                            .build()
                    } else {
                        chain.request()
                    }
                    chain.proceed(request)
                }
                .addInterceptor(hostInterceptor)
                .addInterceptor(loggingInterceptor)
                .connectTimeout(60, TimeUnit.SECONDS)
                .readTimeout(60, TimeUnit.SECONDS)
                .writeTimeout(60, TimeUnit.SECONDS)
                .build()

            val retrofit = Retrofit.Builder()
                .baseUrl(normalizedUrl)
                .client(client)
                .addConverterFactory(GsonConverterFactory.create())
                .build()

            val freshApiService = retrofit.create(KioskApiService::class.java)

            val request = ActivateRequest(
                activationCode = state.activationCode,
                deviceId = settingsRepository.getDeviceId(),
                deviceName = settingsRepository.getDeviceName(),
                deviceModel = android.os.Build.MODEL,
                appVersion = "1.0.0"
            )

            // Retry with exponential backoff for transient network errors.
            // The server is now idempotent: if the same device_id retries
            // with an already-used code, it returns the existing token.
            val maxRetries = 3
            var lastException: Exception? = null

            for (attempt in 1..maxRetries) {
                try {
                    Log.d("ActivationVM", "Attempt $attempt/$maxRetries: Sending activation request to ${state.serverUrl}")
                    val response = freshApiService.activate(request)
                    Log.d("ActivationVM", "Attempt $attempt: Received response code=${response.code()}, success=${response.isSuccessful}")

                    if (response.isSuccessful) {
                        val body = response.body()
                        Log.d("ActivationVM", "Attempt $attempt: body success=${body?.success}, token=${if (body?.token != null) "present" else "null"}")
                        Log.d("ActivationVM", "Attempt $attempt: config present=${body?.config != null}, threshold=${body?.config?.faceMatchThreshold}, syncInterval=${body?.config?.syncIntervalMinutes}")
                        if (body?.success == true && body.token != null) {
                            settingsRepository.saveAuthToken(body.token)
                            settingsRepository.saveCompanyInfo(
                                body.companyId ?: "",
                                body.companyName ?: ""
                            )
                            body.config?.let {
                                Log.d("ActivationVM", "Saving config: threshold=${it.faceMatchThreshold}, syncInterval=${it.syncIntervalMinutes}, kioskMode=${it.kioskModeEnabled}")
                                settingsRepository.saveKioskConfig(it)
                                val savedThreshold = settingsRepository.getFaceMatchThreshold()
                                Toast.makeText(context, "Config saved! Threshold: $savedThreshold", Toast.LENGTH_LONG).show()
                            } ?: Toast.makeText(context, "WARNING: Config is null!", Toast.LENGTH_LONG).show()
                            settingsRepository.markSetupComplete()

                            // Download employees using the fresh API service
                            syncEmployees(freshApiService)

                            _uiState.value = _uiState.value.copy(
                                isActivating = false,
                                activationSuccess = true,
                                companyName = body.companyName ?: "Connected"
                            )
                            return@launch
                        } else {
                            _uiState.value = _uiState.value.copy(
                                isActivating = false,
                                errorMessage = body?.message ?: "Activation failed"
                            )
                            return@launch
                        }
                    } else {
                        // Server returned a non-2xx — don't retry, show error
                        Log.w("ActivationVM", "Attempt $attempt: Server error code=${response.code()}, body=${response.errorBody()?.string()}")
                        val friendlyMessage = when (response.code()) {
                            400 -> "This activation code has already been used by a different device. Please get a new code from the admin panel."
                            404 -> "Invalid activation code. Please check and try again."
                            422 -> "Invalid code format. Activation codes are 14 characters (e.g., XXXX-XXXX-XXXX)."
                            403 -> "This device is not authorized. Contact your administrator."
                            500 -> "Server error. Please try again later."
                            else -> "Unable to activate (error ${response.code()}). Please try again."
                        }
                        _uiState.value = _uiState.value.copy(
                            isActivating = false,
                            errorMessage = friendlyMessage
                        )
                        return@launch
                    }
                } catch (e: Exception) {
                    lastException = e
                    Log.e("ActivationVM", "Attempt $attempt: Exception type=${e.javaClass.simpleName}, message=${e.message}", e)
                    val isNetworkError = e.message?.contains("Unable to resolve host") == true ||
                        e.message?.contains("Failed to connect") == true ||
                        e.message?.contains("timeout") == true ||
                        e.message?.contains("ECONNREFUSED") == true ||
                        e.message?.contains("Connection reset") == true ||
                        e.message?.contains("EOF") == true ||
                        e.message?.contains("SocketException") == true ||
                        e is java.net.SocketTimeoutException ||
                        e is java.net.ConnectException ||
                        e is java.io.IOException

                    Log.d("ActivationVM", "Attempt $attempt: isNetworkError=$isNetworkError, willRetry=${isNetworkError && attempt < maxRetries}")

                    if (isNetworkError && attempt < maxRetries) {
                        // Exponential backoff: 1s, 2s, 4s
                        val backoffMs = 1000L * (1 shl (attempt - 1))
                        Log.d("ActivationVM", "Attempt $attempt: Retrying in ${backoffMs}ms")
                        delay(backoffMs)
                        continue
                    }
                    break
                }
            }

            // All retries exhausted or non-retryable error
            Log.e("ActivationVM", "All retries exhausted. Last exception: ${lastException?.javaClass?.simpleName}: ${lastException?.message}")
            val friendlyMessage = when {
                lastException?.message?.contains("Unable to resolve host") == true ->
                    "Cannot reach the server. Check the URL and ensure the server is running."
                lastException?.message?.contains("Failed to connect") == true ->
                    "Cannot connect to the server. Make sure the server is running and accessible."
                lastException?.message?.contains("timeout") == true ->
                    "Connection timed out after multiple attempts. Check your network connection."
                else -> "Connection failed after $maxRetries attempts. Check your server URL and network connection."
            }
            _uiState.value = _uiState.value.copy(
                isActivating = false,
                errorMessage = friendlyMessage
            )
        }
    }

    private suspend fun syncEmployees(service: KioskApiService) {
        try {
            employeeRepository.syncFromServer(service)
        } catch (_: Exception) { }
    }

    fun startPolling(code: String) {
        pollingJob?.cancel()
        _uiState.value = _uiState.value.copy(isPolling = true, shortCode = code)

        pollingJob = viewModelScope.launch {
            // Save the current server URL and build a fresh API service
            val state = _uiState.value
            settingsRepository.saveBaseUrl(state.serverUrl)

            val urlWithScheme = if (!state.serverUrl.startsWith("http://") && !state.serverUrl.startsWith("https://")) {
                "http://${state.serverUrl}"
            } else {
                state.serverUrl
            }
            val normalizedUrl = if (urlWithScheme.endsWith("/")) urlWithScheme else "${urlWithScheme}/"

            val loggingInterceptor = HttpLoggingInterceptor().apply {
                level = HttpLoggingInterceptor.Level.BODY
            }

            val hostInterceptor = com.widelyhr.kiosk.data.network.HostHeaderInterceptor(state.serverUrl)

            val client = OkHttpClient.Builder()
                .addInterceptor { chain ->
                    val token = runBlocking { settingsRepository.getAuthToken() }
                    val request = if (token.isNotBlank()) {
                        chain.request().newBuilder()
                            .header("Authorization", "Bearer $token")
                            .header("Accept", "application/json")
                            .build()
                    } else {
                        chain.request()
                    }
                    chain.proceed(request)
                }
                .addInterceptor(hostInterceptor)
                .addInterceptor(loggingInterceptor)
                .connectTimeout(60, TimeUnit.SECONDS)
                .readTimeout(60, TimeUnit.SECONDS)
                .build()

            val retrofit = Retrofit.Builder()
                .baseUrl(normalizedUrl)
                .client(client)
                .addConverterFactory(GsonConverterFactory.create())
                .build()

            val pollingApiService = retrofit.create(KioskApiService::class.java)

            while (true) {
                try {
                    val response = pollingApiService.checkActivation(code)
                    if (response.isSuccessful) {
                        val body = response.body()
                        if (body?.activated == true && body.token != null) {
                            settingsRepository.saveAuthToken(body.token)
                            settingsRepository.saveCompanyInfo(
                                body.companyId ?: "",
                                body.companyName ?: ""
                            )
                            body.config?.let { settingsRepository.saveKioskConfig(it) }
                            settingsRepository.markSetupComplete()

                            syncEmployees(pollingApiService)

                            _uiState.value = _uiState.value.copy(
                                isPolling = false,
                                activationSuccess = true,
                                companyName = body.companyName ?: "Connected"
                            )
                            return@launch
                        }
                    }
                } catch (_: Exception) { }

                delay(5000) // Poll every 5 seconds
            }
        }
    }

    fun stopPolling() {
        pollingJob?.cancel()
        _uiState.value = _uiState.value.copy(isPolling = false)
    }

    fun dismissError() {
        _uiState.value = _uiState.value.copy(errorMessage = null)
    }
}
