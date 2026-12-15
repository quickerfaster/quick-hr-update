package com.widelyhr.clock.data.network

import com.widelyhr.clock.data.network.dto.ClockEventRequest
import com.widelyhr.clock.data.network.dto.ClockEventResponse
import com.widelyhr.clock.data.network.dto.LoginRequest
import com.widelyhr.clock.data.network.dto.LoginResponse
import com.widelyhr.clock.data.network.dto.PoliciesResponse
import com.widelyhr.clock.data.network.dto.TimelineResponse
import retrofit2.Response
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Query

interface AuthApiService {
    @POST("api/auth/login")
    suspend fun login(@Body request: LoginRequest): Response<LoginResponse>
}

interface ClockApiService {
    @POST("api/clock-events")
    suspend fun uploadEvent(@Body request: ClockEventRequest): Response<ClockEventResponse>

    @GET("api/clock-app/config")
    suspend fun getPolicies(): Response<PoliciesResponse>

    @GET("api/clock-app/timeline")
    suspend fun getTimeline(
        @Query("date") date: String? = null,
        @Query("from") from: String? = null,
        @Query("to") to: String? = null,
        @Query("limit") limit: Int? = null
    ): Response<TimelineResponse>
}
