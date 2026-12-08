package com.widelyhr.clock.util

import android.content.Context
import android.util.Base64
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import java.security.MessageDigest

object BiometricHelper {

    private const val TAG = "BiometricHelper"

    sealed class BiometricResult {
        data class Success(val cryptoObject: BiometricPrompt.CryptoObject?) : BiometricResult()
        data class Error(val message: String) : BiometricResult()
        data object Failed : BiometricResult()
    }

    fun canAuthenticate(context: Context): Boolean {
        val biometricManager = androidx.biometric.BiometricManager.from(context)
        return when (biometricManager.canAuthenticate(androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_STRONG)) {
            androidx.biometric.BiometricManager.BIOMETRIC_SUCCESS -> true
            else -> false
        }
    }

    fun isBiometricAvailable(context: Context): Boolean {
        val biometricManager = androidx.biometric.BiometricManager.from(context)
        return biometricManager.canAuthenticate(androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_STRONG) ==
                androidx.biometric.BiometricManager.BIOMETRIC_SUCCESS
    }

    fun showBiometricPrompt(
        activity: FragmentActivity,
        title: String = "Unlock WidelyHR Clock",
        subtitle: String = "Use your fingerprint or face to unlock",
        negativeButtonText: String = "Use PIN",
        onResult: (BiometricResult) -> Unit
    ) {
        val executor = ContextCompat.getMainExecutor(activity)

        val promptInfo = BiometricPrompt.PromptInfo.Builder()
            .setTitle(title)
            .setSubtitle(subtitle)
            .setAllowedAuthenticators(
                androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_STRONG or
                        androidx.biometric.BiometricManager.Authenticators.DEVICE_CREDENTIAL
            )
            .build()

        val prompt = BiometricPrompt(activity, executor, object : BiometricPrompt.AuthenticationCallback() {
            override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                super.onAuthenticationSucceeded(result)
                onResult(BiometricResult.Success(result.cryptoObject))
            }

            override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                super.onAuthenticationError(errorCode, errString)
                if (errorCode == BiometricPrompt.ERROR_NEGATIVE_BUTTON ||
                    errorCode == BiometricPrompt.ERROR_USER_CANCELED) {
                    onResult(BiometricResult.Failed)
                } else {
                    onResult(BiometricResult.Error(errString.toString()))
                }
            }

            override fun onAuthenticationFailed() {
                super.onAuthenticationFailed()
                // Android plays a "not recognized" sound automatically
            }
        })

        prompt.authenticate(promptInfo)
    }

    fun showBiometricEnrollmentPrompt(
        activity: FragmentActivity,
        onResult: (BiometricResult) -> Unit
    ) {
        if (!canAuthenticate(activity)) {
            onResult(BiometricResult.Error("Biometric authentication is not available on this device"))
            return
        }

        showBiometricPrompt(
            activity = activity,
            title = "Set Up Quick Unlock",
            subtitle = "Use your fingerprint or face to unlock the app",
            negativeButtonText = "Cancel",
            onResult = onResult
        )
    }

    fun hashPin(pin: String): String {
        val digest = MessageDigest.getInstance("SHA-256")
        val hash = digest.digest(pin.toByteArray())
        return Base64.encodeToString(hash, Base64.NO_WRAP)
    }
}
