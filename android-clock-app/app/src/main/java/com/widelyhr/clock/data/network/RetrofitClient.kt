package com.widelyhr.clock.data.network

import android.content.Context
import com.widelyhr.clock.data.repository.SettingsRepository
import kotlinx.coroutines.runBlocking
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

object RetrofitClient {

    private var authApiService: AuthApiService? = null
    private var clockApiService: ClockApiService? = null
    private var currentBaseUrl: String? = null

    fun getAuthApiService(settingsRepository: SettingsRepository): AuthApiService {
        val rawUrl = runBlocking { settingsRepository.getBaseUrl() }
        val baseUrl = normalizeUrl(rawUrl)

        if (authApiService == null || baseUrl != currentBaseUrl) {
            rebuildServices(baseUrl, settingsRepository)
        }

        return authApiService!!
    }

    fun getClockApiService(settingsRepository: SettingsRepository): ClockApiService {
        val rawUrl = runBlocking { settingsRepository.getBaseUrl() }
        val baseUrl = normalizeUrl(rawUrl)

        if (clockApiService == null || baseUrl != currentBaseUrl) {
            rebuildServices(baseUrl, settingsRepository)
        }

        return clockApiService!!
    }

    private fun normalizeUrl(url: String): String {
        return if (!url.startsWith("http://") && !url.startsWith("https://")) {
            "https://$url"
        } else {
            url
        }
    }

    private fun rebuildServices(baseUrl: String, settingsRepository: SettingsRepository) {
        currentBaseUrl = baseUrl

        val loggingInterceptor = HttpLoggingInterceptor().apply {
            level = HttpLoggingInterceptor.Level.BODY
        }

        val authInterceptor = AuthInterceptor(settingsRepository)
        val hostInterceptor = HostHeaderInterceptor(baseUrl)

        val authClient = OkHttpClient.Builder()
            .addInterceptor(loggingInterceptor)
            .addInterceptor(hostInterceptor)
            .connectTimeout(30, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()

        val authenticatedClient = OkHttpClient.Builder()
            .addInterceptor(authInterceptor)
            .addInterceptor(loggingInterceptor)
            .addInterceptor(hostInterceptor)
            .connectTimeout(30, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()

        val normalizedUrl = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"

        val authRetrofit = Retrofit.Builder()
            .baseUrl(normalizedUrl)
            .client(authClient)
            .addConverterFactory(GsonConverterFactory.create())
            .build()

        val clockRetrofit = Retrofit.Builder()
            .baseUrl(normalizedUrl)
            .client(authenticatedClient)
            .addConverterFactory(GsonConverterFactory.create())
            .build()

        authApiService = authRetrofit.create(AuthApiService::class.java)
        clockApiService = clockRetrofit.create(ClockApiService::class.java)
    }

    fun resetClient() {
        authApiService = null
        clockApiService = null
        currentBaseUrl = null
    }
}

class AuthInterceptor(
    private val settingsRepository: SettingsRepository
) : okhttp3.Interceptor {

    override fun intercept(chain: okhttp3.Interceptor.Chain): okhttp3.Response {
        val originalRequest = chain.request()

        // Skip auth for login endpoint
        val path = originalRequest.url.encodedPath
        if (path.contains("/api/auth/login")) {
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

        if (host == "localhost" || host == "127.0.0.1" || host == "10.0.2.2") {
            val newRequest = originalRequest.newBuilder()
                .header("Host", "hr-consuming-app.test")
                .build()
            return chain.proceed(newRequest)
        }

        return chain.proceed(originalRequest)
    }
}
