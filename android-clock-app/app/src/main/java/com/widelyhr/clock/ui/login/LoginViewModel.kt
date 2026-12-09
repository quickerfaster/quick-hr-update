package com.widelyhr.clock.ui.login

import android.util.Base64
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.widelyhr.clock.data.repository.AuthRepository
import com.widelyhr.clock.data.repository.SettingsRepository
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import java.security.MessageDigest
import javax.inject.Inject

data class LoginUiState(
    val serverUrl: String = "",
    val employeeNumber: String = "",
    val email: String = "",
    val password: String = "",
    val isLoading: Boolean = false,
    val error: String? = null,
    val isLoggedIn: Boolean = false,
    val showQrScanner: Boolean = false,
    val showBiometricSetup: Boolean = false,
    val biometricEnabled: Boolean = false,
    val showPinSetup: Boolean = false,
    val pinEntry: String = "",
    val pinConfirm: String = "",
    val pinError: String? = null
)

@HiltViewModel
class LoginViewModel @Inject constructor(
    private val authRepository: AuthRepository,
    private val settingsRepository: SettingsRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow(LoginUiState())
    val uiState: StateFlow<LoginUiState> = _uiState.asStateFlow()

    init {
        viewModelScope.launch {
            val savedUrl = settingsRepository.getBaseUrl()
            _uiState.value = _uiState.value.copy(serverUrl = savedUrl)
        }
    }

    fun updateServerUrl(url: String) {
        _uiState.value = _uiState.value.copy(serverUrl = url, error = null)
    }

    fun updateEmail(email: String) {
        _uiState.value = _uiState.value.copy(email = email, error = null)
    }

    fun updatePassword(password: String) {
        _uiState.value = _uiState.value.copy(password = password, error = null)
    }

    fun toggleQrScanner() {
        _uiState.value = _uiState.value.copy(showQrScanner = !_uiState.value.showQrScanner)
    }

    fun onQrCodeScanned(qrContent: String) {
        // Parse QR to extract server URL:
        //   widelyhr://setup?url=SERVER  → extracts url param
        //   https://SERVER/anything      → extracts scheme://host:port
        //   plain-domain                 → auto-prepends https://
        val url = try {
            if (qrContent.contains("://setup")) {
                val uri = java.net.URI(qrContent)
                val query = uri.query ?: ""
                query.split("&")
                    .firstOrNull { it.startsWith("url=") }
                    ?.removePrefix("url=") ?: qrContent
            } else if (qrContent.startsWith("http://") || qrContent.startsWith("https://")) {
                // Extract base URL (scheme + host + port) — strip path/query
                val uri = java.net.URI(qrContent)
                val port = if (uri.port > 0) ":${uri.port}" else ""
                "${uri.scheme}://${uri.host}$port"
            } else {
                "https://$qrContent"
            }
        } catch (e: Exception) {
            qrContent
        }

        _uiState.value = _uiState.value.copy(
            serverUrl = url,
            showQrScanner = false
        )
    }

    fun login() {
        val state = _uiState.value
        if (state.email.isBlank() || state.password.isBlank()) {
            _uiState.value = state.copy(error = "Please enter email and password")
            return
        }

        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)

            // Save server URL
            settingsRepository.saveBaseUrl(state.serverUrl)

            val result = authRepository.login(state.email, state.password)

            result.fold(
                onSuccess = {
                    // Skip biometric/PIN setup if already configured
                    val hasPin = settingsRepository.getPinCode().isNotBlank()
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        isLoggedIn = true,
                        showBiometricSetup = !hasPin,
                        showPinSetup = false
                    )
                },
                onFailure = { e ->
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        error = e.message ?: "Login failed"
                    )
                }
            )
        }
    }

    fun skipBiometric() {
        _uiState.value = _uiState.value.copy(
            showBiometricSetup = false,
            showPinSetup = true
        )
    }

    fun enableBiometric() {
        _uiState.value = _uiState.value.copy(
            biometricEnabled = true,
            showBiometricSetup = false,
            showPinSetup = true
        )
    }

    fun onPinDigitEntered(digit: String) {
        val current = _uiState.value.pinEntry
        if (current.length < 4) {
            _uiState.value = _uiState.value.copy(pinEntry = current + digit, pinError = null)
        }
    }

    fun onPinBackspace() {
        val current = _uiState.value.pinEntry
        if (current.isNotEmpty()) {
            _uiState.value = _uiState.value.copy(pinEntry = current.dropLast(1))
        }
    }

    fun confirmPin() {
        val pin = _uiState.value.pinEntry
        if (pin.length != 4) {
            _uiState.value = _uiState.value.copy(pinError = "PIN must be 4 digits")
            return
        }

        // Hash and save PIN
        val hashedPin = hashPin(pin)
        viewModelScope.launch {
            settingsRepository.savePinCode(hashedPin)
            if (_uiState.value.biometricEnabled) {
                settingsRepository.setBiometricEnabled(true)
            }
            // Complete setup
            _uiState.value = _uiState.value.copy(showPinSetup = false)
        }
    }

    fun dismissError() {
        _uiState.value = _uiState.value.copy(error = null)
    }

    private fun hashPin(pin: String): String {
        val digest = MessageDigest.getInstance("SHA-256")
        val hash = digest.digest(pin.toByteArray())
        return Base64.encodeToString(hash, Base64.NO_WRAP)
    }
}
