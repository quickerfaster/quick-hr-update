<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Attendance\Models\ClockEvent;
use App\Modules\Hr\Models\Employee;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ClockAppController extends Controller
{
    /**
     * Authenticate an employee via email + password.
     * Enforces hard device-binding: one employee per device.
     *
     * POST /api/auth/login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'     => 'required|email',
            'password'  => 'required|string',
            'device_id' => 'nullable|string|max:255',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Find associated employee record
        $employee = Employee::where('email', $user->email)
            ->orWhere('user_id', $user->id)
            ->first();

        if (! $employee) {
            throw ValidationException::withMessages([
                'email' => ['No employee profile found for this account.'],
            ]);
        }

        // --- Hard device binding / buddy-punching prevention ---
        $deviceId = $request->input('device_id');

        if ($deviceId) {
            $existingRegistration = DB::table('device_registrations')
                ->where('device_id', $deviceId)
                ->first();

            if ($existingRegistration) {
                // Device already registered to a DIFFERENT employee → hard reject
                if ($existingRegistration->employee_id != $employee->id) {
                    return response()->json([
                        'error'   => 'device_bound',
                        'message' => 'This device is already registered to another employee. Each employee must use their own device. Contact HR to reset device binding.',
                    ], 403);
                }

                // Same employee → update login time
                DB::table('device_registrations')
                    ->where('device_id', $deviceId)
                    ->update([
                        'employee_number' => $employee->employee_number,
                        'last_login_at'   => now(),
                        'updated_at'      => now(),
                    ]);
            } else {
                // New device → bind it to this employee
                DB::table('device_registrations')->insert([
                    'device_id'       => $deviceId,
                    'employee_id'     => $employee->id,
                    'employee_number' => $employee->employee_number,
                    'last_login_at'   => now(),
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);
            }
        }

        $token = $user->createToken('clock-app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'employee' => [
                'id'              => $employee?->id,
                'employee_number' => $employee?->employee_number ?? '',
                'first_name'      => $employee?->first_name ?? $user->name,
                'last_name'       => $employee?->last_name ?? '',
                'display_name'    => $employee?->display_name ?? $user->name,
                'email'           => $user->email,
                'profile_picture_url' => $employee?->profile_picture_url ?? null,
            ],
        ]);
    }

    /**
     * Return company clock-in policies for the personal phone app.
     *
     * GET /api/clock-app/config
     */
    public function config(Request $request)
    {
        // In production, these would come from company settings.
        // For now, return sensible defaults.
        return response()->json([
            'gps_required'            => true,
            'geofence_enabled'        => false,
            'geofence_radius_meters'  => 100,
            'allowed_clock_methods'   => ['face', 'pin'],
            'clock_window_minutes'    => 30,
            'min_app_version'         => '1.0.0',
            'break_tracking_enabled'  => false,
            'photo_capture_enabled'   => false,
            'session_timeout_hours'   => 12,
        ]);
    }

    /**
     * Return a timeline of clock events for the authenticated employee.
     *
     * Single day:  GET /api/clock-app/timeline?date=2026-12-03
     * Date range:  GET /api/clock-app/timeline?from=2026-12-01&to=2026-12-15
     * Limited:     GET /api/clock-app/timeline?date=2026-12-03&limit=5
     *
     * The `limit` param caps the number of events returned (newest first),
     * used by the Clock screen to show only the last N events.
     */
    public function timeline(Request $request)
    {
        $date  = $request->get('date');
        $from  = $request->get('from');
        $to    = $request->get('to');
        $limit = (int) $request->get('limit', 0);

        // Default to today when neither date nor range is supplied
        if (! $date && ! $from && ! $to) {
            $date = now()->toDateString();
        }

        $employee = $this->resolveEmployee($request);

        if (! $employee) {
            return response()->json([
                'date'   => $date ?? $from,
                'events' => [],
                'total_hours' => '0.0',
                'status' => 'absent',
            ]);
        }

        $query = ClockEvent::where('employee_number', $employee->employee_number);

        if ($from && $to) {
            // Inclusive date range (whole days)
            $query->whereBetween('timestamp', [
                Carbon::parse($from)->startOfDay(),
                Carbon::parse($to)->endOfDay(),
            ]);
        } elseif ($date) {
            $query->whereDate('timestamp', $date);
        }

        $query->orderBy('timestamp', 'desc');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $events = $query->get()
            ->map(fn ($e) => [
                'event_type' => $e->event_type,
                'timestamp'  => $this->formatTimestampForApp($e),
                'method'     => $e->method ?? 'pin',
            ]);

        // Calculate total hours (simplified — pairs clock-in/out events).
        // Events are newest-first, so reverse for chronological pairing.
        $totalMinutes = 0;
        $clockIn = null;
        foreach ($events->reverse() as $event) {
            if ($event['event_type'] === 'check-in' || $event['event_type'] === 'clock_in') {
                $clockIn = strtotime($event['timestamp']);
            } elseif (($event['event_type'] === 'check-out' || $event['event_type'] === 'clock_out') && $clockIn) {
                $totalMinutes += (strtotime($event['timestamp']) - $clockIn) / 60;
                $clockIn = null;
            }
        }

        $status = $events->count() > 0 ? 'present' : 'absent';

        return response()->json([
            'date'        => $date ?? $from,
            'from'        => $from,
            'to'          => $to,
            'events'      => $events->values(),
            'total_hours' => number_format($totalMinutes / 60, 2),
            'status'      => $status,
        ]);
    }

    /**
     * Resolve the employee from the authenticated user.
     */
    private function resolveEmployee(Request $request): ?Employee
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        return Employee::where('email', $user->email)
            ->orWhere('user_id', $user->id)
            ->first();
    }

    /**
     * Format a ClockEvent timestamp for the Android app.
     *
     * The Eloquent datetime cast creates a Carbon in the app timezone (UTC
     * for API requests), but the stored value is in the device's local
     * timezone. Using setTimezone() would convert the underlying UTC moment
     * (adding an hour for Africa/Lagos). Instead, we read the raw database
     * value and create a Carbon with the correct timezone from the start,
     * so toISOString() emits the right offset.
     */
    private function formatTimestampForApp(ClockEvent $e): ?string
    {
        if (!$e->timestamp) {
            return null;
        }

        $raw = $e->getRawOriginal('timestamp');
        $timezone = $e->timezone ?? 'UTC';

        // getRawOriginal returns a Carbon if already cast, or the raw string.
        // Normalise to a string, then create with the correct timezone.
        if ($raw instanceof \Carbon\Carbon) {
            $raw = $raw->format('Y-m-d H:i:s');
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', $raw, $timezone)
            ->toISOString();
    }
}
