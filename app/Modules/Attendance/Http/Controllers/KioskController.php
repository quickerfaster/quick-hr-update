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

        if ($device->activation_code_used) {
            return response()->json([
                'success' => false,
                'message' => 'This activation code has already been used.',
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

        // Generate a simple API token
        $token = Str::random(60);
        $device->update(['api_token' => hash('sha256', $token)]);

        return response()->json([
            'success'      => true,
            'token'        => $token,
            'expires_at'   => now()->addYear()->toIso8601String(),
            'company_id'   => $device->company_id,
            'company_name' => $device->company_id ? optional(\App\Modules\Hr\Models\Company::find($device->company_id))->name : null,
            'config'       => [
                'sync_interval_minutes'  => 15,
                'face_match_threshold'   => 0.65,
                'require_geofence'       => $device->require_geofence,
                'allowed_clock_methods'  => $device->allowed_clock_methods ?? ['face'],
                'kiosk_mode_enabled'     => true,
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

        $employees = Employee::where('company_id', $device->company_id)
            ->where('is_active', true)
            ->get()
            ->map(fn ($e) => [
                'id'                 => $e->id,
                'employee_number'    => $e->employee_number,
                'first_name'         => $e->first_name,
                'last_name'          => $e->last_name,
                'display_name'       => $e->display_name ?? trim($e->first_name . ' ' . $e->last_name),
                'department'         => $e->department?->name,
                'profile_picture_url'=> $e->profile_picture_url,
                'is_active'          => $e->is_active,
                'pin'                => $e->kiosk_pin, // hashed PIN for PIN fallback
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
            'require_geofence'      => $device->require_geofence,
            'allowed_clock_methods' => $device->allowed_clock_methods ?? ['face'],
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
            'pin'             => 'required|string|size:4',
        ]);

        $employee = Employee::where('company_id', $device->company_id)
            ->where('employee_number', $validated['employee_number'])
            ->where('is_active', true)
            ->first();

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
     * Resolve the kiosk device from the Bearer token.
     */
    protected function getDeviceFromToken(Request $request): ?KioskDevice
    {
        $token = $request->bearerToken();
        if (!$token) return null;

        return KioskDevice::where('api_token', hash('sha256', $token))->first();
    }
}
