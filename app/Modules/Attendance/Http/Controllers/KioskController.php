<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Hr\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class KioskController extends Controller
{
    /**
     * Activate a kiosk device using an activation code.
     *
     * POST /api/kiosk/activate
     */
    public function activate(Request $request)
    {
        $validated = $request->validate([
            'activation_code' => 'required|string|size:14',
            'device_id'       => 'required|string',
            'device_name'     => 'nullable|string',
            'device_model'    => 'nullable|string',
            'app_version'     => 'nullable|string',
        ]);

        $device = KioskDevice::where('activation_code', $validated['activation_code'])->first();

        if (!$device) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid activation code.',
            ], 404);
        }

        // Idempotency: if this same device already activated with this code,
        // return the existing token instead of "already used".
        // This handles the case where adb reverse drops the response but the
        // server already processed the activation successfully.
        if ($device->activation_code_used) {
            if ($device->device_id === $validated['device_id'] && $device->api_token) {
                return response()->json([
                    'success'      => true,
                    'token'        => $device->api_token,
                    'expires_at'   => now()->addYear()->toIso8601String(),
                    'company_id'   => $device->company_id,
                    'company_name' => $device->company_id ? optional(\App\Modules\Hr\Models\Company::find($device->company_id))->name : null,
                    'config'       => [
                        'sync_interval_minutes'  => $device->sync_interval_minutes ?? 15,
                        'face_match_threshold'   => $device->face_match_threshold ?? 0.65,
                        'require_geofence'       => $device->require_geofence,
                        'allowed_clock_methods'  => is_string($device->allowed_clock_methods) ? json_decode($device->allowed_clock_methods, true) : ($device->allowed_clock_methods ?: ['face', 'pin']),
                        'kiosk_mode_enabled'     => $device->kiosk_mode ?? true,
                        'is_multi_company'       => $device->is_multi_company,
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'This activation code has already been used by a different device.',
            ], 400);
        }

        // Activate the device
        $device->update([
            'activation_code_used' => true,
            'device_id'            => $validated['device_id'],
            'device_name'          => $validated['device_name'] ?? $device->device_name,
            'device_model'         => $validated['device_model'] ?? $device->device_model,
            'app_version'          => $validated['app_version'] ?? $device->app_version,
            'status'               => 'active',
            'last_seen_at'         => now(),
        ]);

        // Generate a simple API token (stored as-is for short code activation)
        $token = Str::random(60);
        $device->update(['api_token' => $token]);

        return response()->json([
            'success'      => true,
            'token'        => $token,
            'expires_at'   => now()->addYear()->toIso8601String(),
            'company_id'   => $device->company_id,
            'company_name' => $device->company_id ? optional(\App\Modules\Hr\Models\Company::find($device->company_id))->name : null,
            'config'       => [
                'sync_interval_minutes'  => $device->sync_interval_minutes ?? 15,
                'face_match_threshold'   => $device->face_match_threshold ?? 0.65,
                'require_geofence'       => $device->require_geofence,
                'allowed_clock_methods'  => is_string($device->allowed_clock_methods) ? json_decode($device->allowed_clock_methods, true) : ($device->allowed_clock_methods ?: ['face', 'pin']),
                'kiosk_mode_enabled'     => $device->kiosk_mode ?? true,
                'is_multi_company'       => $device->is_multi_company,
            ],
        ]);
    }

    /**
     * Download employees for the kiosk's company.
     *
     * GET /api/kiosk/employees
     */
    public function employees(Request $request)
    {
        $device = $this->getDeviceFromToken($request);

        if (!$device || !$device->isActive()) {
            return response()->json(['success' => false, 'message' => 'Device not authorized.'], 403);
        }

        $query = Employee::query();

        if (!$device->is_multi_company) {
            $query->where('company_id', $device->company_id);
        }

        $employees = $query->get()
            ->map(fn ($e) => [
                'id'                 => $e->id,
                'employee_number'    => $e->employee_number,
                'first_name'         => $e->first_name,
                'last_name'          => $e->last_name,
                'display_name'       => $e->display_name ?? trim($e->first_name . ' ' . $e->last_name),
                'department'         => $e->department?->name,
                'profile_picture_url'=> $e->profile_picture_url,
                'is_active'          => true,
                'location_lat'       => $e->employeePosition?->location?->latitude,
                'location_lng'       => $e->employeePosition?->location?->longitude,
                'location_radius'    => $e->employeePosition?->location?->geofence_radius ?? 100,
                'pin'                => $e->kiosk_pin,
                'company_id'         => $e->company_id,
                'company_name'       => $e->company?->name,
            ]);

        return response()->json([
            'success'   => true,
            'employees' => $employees,
        ]);
    }

    /**
     * Device heartbeat — reports status and receives config updates.
     *
     * POST /api/kiosk/heartbeat
     */
    public function heartbeat(Request $request)
    {
        $device = $this->getDeviceFromToken($request);

        if (!$device) {
            return response()->json(['success' => false, 'message' => 'Device not found.'], 404);
        }

        $validated = $request->validate([
            'device_id'      => 'nullable|string',
            'battery_pct'    => 'nullable|integer|min:0|max:100',
            'storage_free_mb'=> 'nullable|integer',
            'app_version'    => 'nullable|string',
            'last_event_at'  => 'nullable|date',
        ]);

        $device->update([
            'last_seen_at'   => now(),
            'battery_pct'    => $validated['battery_pct'] ?? $device->battery_pct,
            'storage_free_mb'=> $validated['storage_free_mb'] ?? $device->storage_free_mb,
            'app_version'    => $validated['app_version'] ?? $device->app_version,
        ]);

        return response()->json([
            'status'                => $device->status,
            'config_version'        => $device->config_version,
            'config' => [
                'require_geofence'        => $device->require_geofence,
                'geofence_latitude'       => $device->geofence_latitude,
                'geofence_longitude'      => $device->geofence_longitude,
                'geofence_radius_meters'  => $device->geofence_radius_meters ?? 100,
                'allowed_clock_methods'   => is_string($device->allowed_clock_methods) ? json_decode($device->allowed_clock_methods, true) : ($device->allowed_clock_methods ?: ['face', 'pin']),
                'face_match_threshold'    => $device->face_match_threshold ?? 0.65,
                'sync_interval_minutes'   => $device->sync_interval_minutes ?? 15,
                'kiosk_mode_enabled'      => $device->kiosk_mode ?? true,
            ],
            'force_sync'            => false,
        ]);
    }

    /**
     * Verify an employee's PIN for fallback clock-in.
     *
     * POST /api/kiosk/pin-verify
     */
    public function pinVerify(Request $request)
    {
        $device = $this->getDeviceFromToken($request);

        if (!$device || !$device->isActive()) {
            return response()->json(['success' => false, 'message' => 'Device not authorized.'], 403);
        }

        $validated = $request->validate([
            'employee_number' => 'required|string',
            'pin'             => 'required|string|min:4|max:6',
        ]);

        $query = Employee::where('employee_number', $validated['employee_number']);

        if (!$device->is_multi_company && $device->company_id) {
            $query->where('company_id', $device->company_id);
        }

        $employee = $query->first();

        if (!$employee || !$employee->kiosk_pin) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid employee number or PIN not set.',
            ], 404);
        }

        // Verify PIN hash
        if (!password_verify($validated['pin'], $employee->kiosk_pin)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid PIN.',
            ], 401);
        }

        return response()->json([
            'success'         => true,
            'employee_id'     => $employee->id,
            'employee_number' => $employee->employee_number,
            'display_name'    => $employee->display_name ?? $employee->first_name,
        ]);
    }

    /**
     * Set an employee's kiosk PIN (self-service during enrollment).
     *
     * POST /api/kiosk/set-pin
     */
    public function setPin(Request $request)
    {
        $device = $this->getDeviceFromToken($request);

        if (!$device || !$device->isActive()) {
            return response()->json(['success' => false, 'message' => 'Device not authorized.'], 403);
        }

        $validated = $request->validate([
            'employee_number' => 'required|string',
            'pin'             => 'required|string|min:4|max:6',
        ]);

        $employee = Employee::where('employee_number', $validated['employee_number'])->first();

        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Employee not found.'], 404);
        }

        $employee->update([
            'kiosk_pin' => bcrypt($validated['pin']),
        ]);

        return response()->json([
            'success'         => true,
            'message'         => 'PIN set successfully.',
            'employee_number' => $employee->employee_number,
        ]);
    }

    /**
     * Resolve the kiosk device from the Bearer token.
     */
    /**
     * Check if a short activation code has been activated.
     * Polled by the kiosk every 5 seconds during setup.
     *
     * GET /api/kiosk/check-activation?code=A3F-K9M
     */
    public function checkActivation(Request $request)
    {
        $code = strtoupper(str_replace('-', '', $request->query('code', '')));

        if (strlen($code) !== 6) {
            return response()->json(['activated' => false, 'message' => 'Invalid code format.'], 400);
        }

        $device = KioskDevice::where('activation_code', $code)->first();

        if (!$device) {
            return response()->json(['activated' => false, 'message' => 'Code not found.']);
        }

        if ($device->activation_code_used && $device->api_token) {
            return response()->json([
                'activated'    => true,
                'token'        => $device->api_token, // Note: this is the hashed token — see note below
                'company_id'   => $device->company_id,
                'company_name' => optional(\App\Modules\Hr\Models\Company::find($device->company_id))->name,
                'config'       => [
                    'sync_interval_minutes'  => $device->sync_interval_minutes ?? 15,
                    'face_match_threshold'   => $device->face_match_threshold ?? 0.65,
                    'require_geofence'       => $device->require_geofence,
                    'allowed_clock_methods'  => is_string($device->allowed_clock_methods) ? json_decode($device->allowed_clock_methods, true) : ($device->allowed_clock_methods ?: ['face', 'pin']),
                    'kiosk_mode_enabled'     => $device->kiosk_mode ?? true,
                    'is_multi_company'       => $device->is_multi_company,
                ],
            ]);
        }

        return response()->json(['activated' => false, 'message' => 'Waiting for activation...']);
    }

    protected function getDeviceFromToken(Request $request): ?KioskDevice
    {
        $token = $request->bearerToken();
        if (!$token) return null;

        return KioskDevice::where('api_token', $token)->first();
    }
}
