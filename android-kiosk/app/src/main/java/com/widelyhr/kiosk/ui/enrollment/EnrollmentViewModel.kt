package com.widelyhr.kiosk.ui.enrollment

import android.content.Context
import android.graphics.Bitmap
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.widelyhr.kiosk.data.local.entity.Employee
import com.widelyhr.kiosk.data.network.KioskApiService
import com.widelyhr.kiosk.data.network.dto.PinVerifyRequest
import com.widelyhr.kiosk.data.repository.EmployeeRepository
import com.widelyhr.kiosk.data.repository.SettingsRepository
import com.widelyhr.kiosk.domain.FaceRecognitionEngine
import com.widelyhr.kiosk.util.SoundManager
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import okhttp3.OkHttpClient
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit
import javax.inject.Inject

data class EnrollmentUiState(
    val employees: List<Employee> = emptyList(),
    val selectedEmployee: Employee? = null,
    val capturedFaces: List<Bitmap> = emptyList(),
    val requiredCaptures: Int = 3,
    val isCapturing: Boolean = false,
    val isSaving: Boolean = false,
    val isLoadingEmployees: Boolean = false,
    val enrollmentComplete: Boolean = false,
    val message: String? = null,
    val errorMessage: String? = null,
    val showPinSetup: Boolean = false,
    val pinCode: String = "",
    val pinConfirm: String = "",
    val pinError: String? = null,
    val isSettingPin: Boolean = false,
    val pinSetupComplete: Boolean = false
)

@HiltViewModel
class EnrollmentViewModel @Inject constructor(
    private val employeeRepository: EmployeeRepository,
    private val faceRecognitionEngine: FaceRecognitionEngine,
    private val settingsRepository: SettingsRepository,
    @ApplicationContext private val context: Context
) : ViewModel() {

    private val _uiState = MutableStateFlow(EnrollmentUiState())
    val uiState: StateFlow<EnrollmentUiState> = _uiState.asStateFlow()

    private val soundManager = SoundManager(context)

    init {
        loadEmployees()
    }

    private fun loadEmployees() {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoadingEmployees = true)
            val employees = employeeRepository.getAllActiveList()
            kotlinx.coroutines.delay(400) // minimum spinner visibility
            _uiState.value = _uiState.value.copy(employees = employees, isLoadingEmployees = false)
        }
    }

    fun refreshEmployees() {
        loadEmployees()
    }

    fun selectEmployee(employee: Employee) {
        _uiState.value = _uiState.value.copy(
            selectedEmployee = employee,
            capturedFaces = emptyList(),
            enrollmentComplete = false,
            message = null,
            errorMessage = null
        )
    }

    fun captureFace(bitmap: Bitmap) {
        val currentFaces = _uiState.value.capturedFaces
        if (currentFaces.size >= _uiState.value.requiredCaptures) return

        _uiState.value = _uiState.value.copy(
            capturedFaces = currentFaces + bitmap,
            isCapturing = false,
            message = "Face ${currentFaces.size + 1} of ${_uiState.value.requiredCaptures} captured"
        )
        soundManager.play(SoundManager.Sound.FACE_CAPTURED)
    }

    fun retakeLastFace() {
        val currentFaces = _uiState.value.capturedFaces
        if (currentFaces.isNotEmpty()) {
            _uiState.value = _uiState.value.copy(
                capturedFaces = currentFaces.dropLast(1),
                message = "Retake face ${currentFaces.size}"
            )
        }
    }

    fun saveEnrollment() {
        val employee = _uiState.value.selectedEmployee ?: return
        val faces = _uiState.value.capturedFaces
        if (faces.size < _uiState.value.requiredCaptures) {
            _uiState.value = _uiState.value.copy(
                errorMessage = "Need ${_uiState.value.requiredCaptures} face captures"
            )
            return
        }

        _uiState.value = _uiState.value.copy(isSaving = true, errorMessage = null)

        viewModelScope.launch {
            val result = faceRecognitionEngine.enrollEmployee(employee, faces)
            result.onSuccess {
                // Reload employees to reflect enrollment status
                loadEmployees()
                _uiState.value = _uiState.value.copy(
                    isSaving = false,
                    enrollmentComplete = true,
                    showPinSetup = true,  // Show PIN setup after face enrollment
                    message = "Face enrolled! Now set a PIN for clock in/out."
                )
                // Play success sound
                soundManager.play(SoundManager.Sound.SUCCESS)
            }.onFailure { e ->
                _uiState.value = _uiState.value.copy(
                    isSaving = false,
                    errorMessage = "Enrollment failed: ${e.message}"
                )
            }
        }
    }

    fun resetEnrollment() {
        _uiState.value = _uiState.value.copy(
            selectedEmployee = null,
            capturedFaces = emptyList(),
            enrollmentComplete = false,
            showPinSetup = false,
            pinCode = "",
            pinConfirm = "",
            pinError = null,
            pinSetupComplete = false,
            message = null,
            errorMessage = null
        )
    }

    fun updatePinDigit(digit: String) {
        val current = _uiState.value.pinCode
        if (current.length < 6) {
            _uiState.value = _uiState.value.copy(pinCode = current + digit, pinError = null)
        }
    }

    fun deletePinDigit() {
        val current = _uiState.value.pinCode
        if (current.isNotEmpty()) {
            _uiState.value = _uiState.value.copy(pinCode = current.dropLast(1))
        }
    }

    fun savePin() {
        val pin = _uiState.value.pinCode
        if (pin.length < 4) {
            _uiState.value = _uiState.value.copy(pinError = "PIN must be at least 4 digits")
            return
        }

        val employee = _uiState.value.selectedEmployee ?: return
        _uiState.value = _uiState.value.copy(isSettingPin = true, pinError = null)

        viewModelScope.launch {
            try {
                val baseUrl = settingsRepository.settings.first().baseUrl
                val normalizedUrl = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
                val token = settingsRepository.getAuthToken()
                val client = OkHttpClient.Builder()
                    .addInterceptor { chain ->
                        val request = chain.request().newBuilder()
                            .header("Authorization", "Bearer $token")
                            .header("Accept", "application/json")
                            .build()
                        chain.proceed(request)
                    }
                    .connectTimeout(15, TimeUnit.SECONDS)
                    .build()
                val retrofit = Retrofit.Builder()
                    .baseUrl(normalizedUrl)
                    .client(client)
                    .addConverterFactory(GsonConverterFactory.create())
                    .build()
                val service = retrofit.create(KioskApiService::class.java)

                val response = service.setPin(
                    PinVerifyRequest(employeeNumber = employee.employeeNumber, pin = pin)
                )

                if (response.isSuccessful && response.body()?.success == true) {
                    _uiState.value = _uiState.value.copy(
                        isSettingPin = false,
                        pinSetupComplete = true,
                        message = "PIN set successfully! Employee can now use PIN to clock in/out."
                    )
                } else {
                    _uiState.value = _uiState.value.copy(
                        isSettingPin = false,
                        pinError = "Failed to save PIN. Please try again."
                    )
                }
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(
                    isSettingPin = false,
                    pinError = "Cannot connect to server. Try again later."
                )
            }
        }
    }

    fun skipPin() {
        _uiState.value = _uiState.value.copy(
            showPinSetup = false,
            pinCode = "",
            pinError = null,
            message = "Face enrolled. PIN can be set later by an admin."
        )
    }

    fun dismissMessage() {
        _uiState.value = _uiState.value.copy(message = null, errorMessage = null)
    }

    override fun onCleared() {
        super.onCleared()
        soundManager.release()
    }
}
