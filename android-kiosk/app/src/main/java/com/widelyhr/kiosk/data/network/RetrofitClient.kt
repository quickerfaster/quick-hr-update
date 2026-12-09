package com.widelyhr.kiosk.data.network

import android.content.Context
import com.widelyhr.kiosk.data.repository.SettingsRepository
import kotlinx.coroutines.runBlocking
import okhttp3.Authenticator
import okhttp3.OkHttpClient
import okhttp3.Route
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Response
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

object RetrofitClient {

    private var apiService: KioskApiService? = null
    private var currentBaseUrl: String? = null

    fun getApiService(context: Context, settingsRepository: SettingsRepository): KioskApiService {
        val rawUrl = runBlocking { settingsRepository.getBaseUrl() }
        // Safety net: ensure URL has a scheme (should already be normalized by SettingsRepository)
        val baseUrl = if (!rawUrl.startsWith("http://") && !rawUrl.startsWith("https://")) {
            "https://$rawUrl"
        } else {
            rawUrl
        }

        if (apiService == null || baseUrl != currentBaseUrl) {
            currentBaseUrl = baseUrl

            val loggingInterceptor = HttpLoggingInterceptor().apply {
                level = HttpLoggingInterceptor.Level.BODY
            }

            val authInterceptor = AuthInterceptor(settingsRepository)

            // When using localhost (adb reverse), force the Host header
            // so Valet/Herd routes to the correct site
            val hostInterceptor = HostHeaderInterceptor(baseUrl)

            val client = OkHttpClient.Builder()
                .addInterceptor(authInterceptor)
                .addInterceptor(hostInterceptor)
                .addInterceptor(loggingInterceptor)
                .connectTimeout(30, TimeUnit.SECONDS)
                .readTimeout(30, TimeUnit.SECONDS)
                .writeTimeout(30, TimeUnit.SECONDS)
                .build()

            val normalizedUrl = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"

            val retrofit = Retrofit.Builder()
                .baseUrl(normalizedUrl)
                .client(client)
                .addConverterFactory(GsonConverterFactory.create())
                .build()

            apiService = retrofit.create(KioskApiService::class.java)
        }

        return apiService!!
    }

    fun resetClient() {
        apiService = null
        currentBaseUrl = null
    }
}

class AuthInterceptor(
    private val settingsRepository: SettingsRepository
) : okhttp3.Interceptor {

    override fun intercept(chain: okhttp3.Interceptor.Chain): okhttp3.Response {
        val originalRequest = chain.request()

        // Skip auth for activation endpoints
        val path = originalRequest.url.encodedPath
        if (path.contains("/api/kiosk/activate") || path.contains("/api/kiosk/check-activation")) {
            return chain.proceed(originalRequest)
        }

        val token = runBlocking { settingsRepository.getAuthToken() }
        if (token.isBlank()) {
            return chain.proceed(originalRequest)
        }

        val authenticatedRequest = originalRequest.newBuilder()
            .header("Authorization", "Bearer $token")
            .header("Accept", "application/json")
            .build()

        return chain.proceed(authenticatedRequest)
    }
}

/**
 * Rewrites the Host header when connecting via localhost (adb reverse).
 * Valet/Herd uses the Host header to route to the correct site.
 */
class HostHeaderInterceptor(
    private val baseUrl: String
) : okhttp3.Interceptor {
    override fun intercept(chain: okhttp3.Interceptor.Chain): okhttp3.Response {
        val originalRequest = chain.request()
        val host = originalRequest.url.host

        // If connecting via localhost or 127.0.0.1, rewrite Host to the .test domain
        if (host == "localhost" || host == "127.0.0.1" || host == "10.0.2.2") {
            val newRequest = originalRequest.newBuilder()
                .header("Host", "hr-consuming-app.test")
                .build()
            return chain.proceed(newRequest)
        }

        return chain.proceed(originalRequest)
    }
}
