package com.widelyhr.kiosk.data.network

import com.widelyhr.kiosk.data.network.dto.ActivateRequest
import com.widelyhr.kiosk.data.network.dto.ActivateResponse
import com.widelyhr.kiosk.data.network.dto.BatchRequest
import com.widelyhr.kiosk.data.network.dto.BatchResponse
import com.widelyhr.kiosk.data.network.dto.CheckActivationResponse
import com.widelyhr.kiosk.data.network.dto.ClockEventRequest
import com.widelyhr.kiosk.data.network.dto.ClockEventResponse
import com.widelyhr.kiosk.data.network.dto.EmployeeListResponse
import com.widelyhr.kiosk.data.network.dto.HeartbeatRequest
import com.widelyhr.kiosk.data.network.dto.HeartbeatResponse
import com.widelyhr.kiosk.data.network.dto.PinVerifyRequest
import com.widelyhr.kiosk.data.network.dto.PinVerifyResponse
import retrofit2.Response
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Query

interface KioskApiService {

    @POST("api/kiosk/activate")
    suspend fun activate(@Body request: ActivateRequest): Response<ActivateResponse>

    @GET("api/kiosk/check-activation")
    suspend fun checkActivation(@Query("code") code: String): Response<CheckActivationResponse>

    @GET("api/kiosk/employees")
    suspend fun getEmployees(): Response<EmployeeListResponse>

    @POST("api/kiosk/heartbeat")
    suspend fun heartbeat(@Body request: HeartbeatRequest): Response<HeartbeatResponse>

    @POST("api/kiosk/pin-verify")
    suspend fun pinVerify(@Body request: PinVerifyRequest): Response<PinVerifyResponse>

    @POST("api/kiosk/set-pin")
    suspend fun setPin(@Body request: PinVerifyRequest): Response<PinVerifyResponse>

    @POST("api/clock-events")
    suspend fun uploadEvent(@Body request: ClockEventRequest): Response<ClockEventResponse>

    @POST("api/clock-events/batch")
    suspend fun uploadBatch(@Body request: BatchRequest): Response<BatchResponse>
}
