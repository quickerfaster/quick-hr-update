package com.widelyhr.clock.data.repository

import com.google.gson.JsonParser
import com.widelyhr.clock.data.network.AuthApiService
import com.widelyhr.clock.data.network.RetrofitClient
import com.widelyhr.clock.data.network.dto.LoginRequest
import com.widelyhr.clock.data.network.dto.LoginResponse
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Parse server error JSON to extract a human-readable message.
 */
private fun parseError(rawJson: String?): String {
    if (rawJson.isNullOrBlank()) return "Login failed"
    return try {
        val obj = JsonParser.parseString(rawJson).asJsonObject
        obj.get("message")?.asString
            ?: obj.get("error")?.asString
            ?: rawJson
    } catch (_: Exception) {
        rawJson
    }
}

@Singleton
class AuthRepository @Inject constructor(
    private val settingsRepository: SettingsRepository
) {
    suspend fun login(email: String, password: String): Result<LoginResponse> {
        return try {
            val api = RetrofitClient.getAuthApiService(settingsRepository)
            val deviceId = settingsRepository.getOrCreateDeviceId()
            val response = api.login(LoginRequest(email, password, deviceId))

            if (response.isSuccessful) {
                val body = response.body()!!
                // Save to settings
                settingsRepository.saveAuthToken(body.token)
                settingsRepository.saveEmployeeInfo(
                    id = body.employee.id,
                    employeeNumber = body.employee.employeeNumber,
                    firstName = body.employee.firstName,
                    lastName = body.employee.lastName,
                    displayName = body.employee.displayName,
                    email = body.employee.email,
                    profilePictureUrl = body.employee.profilePictureUrl
                )
                Result.success(body)
            } else {
                val errorMsg = parseError(response.errorBody()?.string())
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    suspend fun isTokenValid(): Boolean {
        val token = settingsRepository.getAuthToken()
        return token.isNotBlank()
    }

    suspend fun refreshToken(): Result<String> {
        // For this app, token refresh isn't implemented server-side.
        // Employee re-authenticates. Return the existing token or fail.
        val token = settingsRepository.getAuthToken()
        return if (token.isNotBlank()) {
            Result.success(token)
        } else {
            Result.failure(Exception("No token available"))
        }
    }
}
