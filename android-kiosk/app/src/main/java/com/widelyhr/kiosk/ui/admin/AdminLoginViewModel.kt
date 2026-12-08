package com.widelyhr.kiosk.ui.admin

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.widelyhr.kiosk.data.repository.SettingsRepository
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import java.security.MessageDigest
import javax.inject.Inject

data class AdminLoginUiState(
    val pin: String = "",
    val isVerifying: Boolean = false,
    val isUnlocked: Boolean = false,
    val errorMessage: String? = null
)

@HiltViewModel
class AdminLoginViewModel @Inject constructor(
    private val settingsRepository: SettingsRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow(AdminLoginUiState())
    val uiState: StateFlow<AdminLoginUiState> = _uiState.asStateFlow()

    fun updatePin(pin: String) {
        if (pin.length <= 6 && pin.all { it.isDigit() }) {
            _uiState.value = _uiState.value.copy(pin = pin, errorMessage = null)
        }
    }

    fun verifyPin() {
        val pin = _uiState.value.pin
        if (pin.length < 4) {
            _uiState.value = _uiState.value.copy(errorMessage = "PIN must be at least 4 digits")
            return
        }

        _uiState.value = _uiState.value.copy(isVerifying = true, errorMessage = null)

        viewModelScope.launch {
            val storedHash = settingsRepository.getDevicePinHash()

            if (storedHash.isBlank()) {
                // First time setup — save this PIN
                val hash = hashPin(pin)
                settingsRepository.saveDevicePin(hash)
                _uiState.value = _uiState.value.copy(
                    isVerifying = false,
                    isUnlocked = true
                )
            } else {
                // Verify against stored hash
                val hash = hashPin(pin)
                if (hash == storedHash) {
                    _uiState.value = _uiState.value.copy(
                        isVerifying = false,
                        isUnlocked = true
                    )
                } else {
                    _uiState.value = _uiState.value.copy(
                        isVerifying = false,
                        errorMessage = "Incorrect PIN"
                    )
                }
            }
        }
    }

    private fun hashPin(pin: String): String {
        val digest = MessageDigest.getInstance("SHA-256")
        val hash = digest.digest(pin.toByteArray())
        return hash.joinToString("") { "%02x".format(it) }
    }
}
