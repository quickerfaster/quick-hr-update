<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Jobs\ProcessAttendanceJob;
use App\Modules\Attendance\Models\ClockEvent;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Hr\Models\Employee;
use App\Modules\Attendance\Services\AttendanceAggregator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class ClockEventController extends Controller
{
    public function __construct(
        private AttendanceAggregator $aggregator
    ) {}

    /**
     * Authenticate the request via Bearer token.
     * First checks Sanctum personal access tokens (phone clock app),
     * then falls back to kiosk device tokens.
     */
    protected function getDeviceFromToken(Request $request): ?KioskDevice
    {
        $token = $request->bearerToken();
        if (!$token) return null;

        // Check if this is a Sanctum personal access token (phone clock app)
        $accessToken = \Laravel\Sanctum\PersonalAccessToken::findToken($token);
        if ($accessToken && $accessToken->tokenable) {
            // Sanctum-authenticated — authorize as a virtual device
            $device = new KioskDevice();
            $device->status = 'active';
            return $device;
        }

        // Kiosk device token fallback
        return KioskDevice::where('api_token', $token)->first();
    }

    /**
     * Convert Android payload timestamp (milliseconds) to a Carbon instance
     * in the device's local timezone.
     *
     * The Android app sends System.currentTimeMillis() (UTC epoch) plus the
     * device's timezone (e.g. "Africa/Lagos"). We convert the UTC timestamp
     * to the device's local time so the stored value matches what the
     * employee sees on their phone — consistent with the web clock-in flow
     * which stores Carbon::now() in the user's resolved timezone.
     *
     * For multi-country SaaS: each employee's clock events are stored in
     * their own local time, which is what admins expect to see ("what time
     * did they clock in locally?").
     */
    private function convertAndroidTimestamp($timestampMs, ?string $timezone = null)
    {
        $carbon = Carbon::createFromTimestampMs($timestampMs);

        if ($timezone) {
            $carbon->setTimezone($timezone);
        }

        return $carbon;
    }

    /**
     * Convert Android event type to internal event type
     */
    private function convertEventType($androidEventType)
    {
        return $androidEventType === 'check-in' ? 'clock_in' : 'clock_out';
    }

    /**
     * Validate a single Android clock event payload
     */
    private function validateAndroidEvent(array $androidEvent)
    {
        $validator = Validator::make($androidEvent, [
            'employee_id' => 'nullable|string',
            'employee_number' => 'required|string|exists:employees,employee_number',
            'event_type' => 'required|in:check-in,check-out',
            'timestamp' => 'required|numeric',
            'device_id' => 'nullable|string',
            'device_name' => 'nullable|string',
            'location_name' => 'nullable|string',
            'timezone' => 'nullable|string',
            'notes' => 'nullable|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        if ($validator->fails()) {
            throw new \Illuminate\Validation\ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * Convert Android event format to internal database format
     */
    private function convertAndroidToInternal(array $validatedEvent)
    {
        // Convert timestamp to the device's local timezone
        $timestamp = $this->convertAndroidTimestamp(
            $validatedEvent['timestamp'],
            $validatedEvent['timezone'] ?? null
        );

        return [
            'employee_number' => $validatedEvent['employee_number'],
            'attendance_type' => $validatedEvent['event_type'],
            'attendance_time' => $timestamp->format('Y-m-d H:i:s'),
            'attendance_date' => $timestamp->format('Y-m-d'),
            'device_id' => $validatedEvent['device_id'] ?? null,
            'device_name' => $validatedEvent['device_name'] ?? null,
            'location_name' => $validatedEvent['location_name'] ?? null,
            'timezone' => $validatedEvent['timezone'] ?? null,
            'notes' => $validatedEvent['notes'] ?? null,
            'latitude' => $validatedEvent['latitude'] ?? null,
            'longitude' => $validatedEvent['longitude'] ?? null,
        ];
    }

    /**
     * Process a single clock event (used by both single and batch)
     */
    private function processClockEvent(array $internalData, Request $request)
    {
        // Resolve integer employee_id from employee_number (bypass CompanyScope —
        // API calls may not have a session company context).
        $employee = Employee::withoutCompanyScope()
            ->where('employee_number', $internalData['employee_number'])
            ->first(['id', 'company_id']);
        if (!$employee) {
            return [
                'status' => 'error',
                'message' => 'Employee not found',
                'employee_number' => $internalData['employee_number'],
            ];
        }
        $employeeId = $employee->id;
        $companyId = $employee->company_id;

        // Coordinates are already in decimal degrees from the Android app
        $lat = $internalData['latitude'] ?? null;
        $lng = $internalData['longitude'] ?? null;

        // Map to internal event type
        $eventType = $this->convertEventType($internalData['attendance_type']);
        $timestamp = $internalData['attendance_time'];

        // GEOFENCE VALIDATION for clock-in events
        if ($eventType === 'clock_in' && $lat !== null && $lng !== null) {
            $validator = app(\App\Modules\Attendance\Services\GeofenceValidator::class);
            $geofenceResult = $validator->validate($employeeId, (float) $lat, (float) $lng);

            if (!$geofenceResult['passed']) {
                return [
                    'status' => 'geofence_blocked',
                    'message' => $geofenceResult['reason'] ?? 'Outside allowed geofence area.',
                    'employee_number' => $internalData['employee_number'],
                ];
            }
        }

        // IDEMPOTENCY CHECK: Prevent duplicate events using integer employee_id
        $existing = ClockEvent::where('employee_id', $employeeId)
            ->where('timestamp', $timestamp)
            ->where('event_type', $eventType)
            ->exists();

        if ($existing) {
            return [
                'status' => 'duplicate',
                'message' => 'Duplicate event ignored',
                'employee_number' => $internalData['employee_number'],
                'timestamp' => $timestamp,
                'event_type' => $eventType
            ];
        }

        // Save raw event with both integer employee_id and string employee_number
        $event = ClockEvent::create([
            'company_id' => $companyId,
            'employee_id' => $employeeId,
            'employee_number' => $internalData['employee_number'],
            'event_type' => $eventType,
            'timestamp' => $timestamp,
            'method' => 'device',
            'device_id' => $internalData['device_id'],
            'device_name' => $internalData['device_name'],
            'location_name' => $internalData['location_name'],
            'timezone' => $internalData['timezone'],
            'latitude' => $lat,
            'longitude' => $lng,
            'ip_address' => $request->ip(),
            'sync_status' => 'synced',
        ]);

        // Dispatch queue job with integer employee_id
        ProcessAttendanceJob::dispatch($employeeId, $internalData['attendance_date']);

        return [
            'status' => 'created',
            'event_id' => $event->id,
            'message' => 'Clock event recorded',
            'employee_number' => $internalData['employee_number'],
            'timestamp' => $timestamp,
            'event_type' => $eventType
        ];
    }

    /**
     * SINGLE EVENT SYNC - Accepts same Android format as batch
     */
    public function store(Request $request)
    {
        $device = $this->getDeviceFromToken($request);
        if (!$device || !$device->isActive()) {
            return response()->json(['success' => false, 'message' => 'Device not authorized.'], 403);
        }

        try {
            // Validate the Android format payload
            $validatedAndroidEvent = $this->validateAndroidEvent($request->all());

            // Convert to internal format
            $internalData = $this->convertAndroidToInternal($validatedAndroidEvent);

            // Process the single event
            $result = $this->processClockEvent($internalData, $request);

            if ($result['status'] === 'duplicate') {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                    'status' => 'duplicate',
                    'data' => [
                        'employee_number' => $result['employee_number'],
                        'timestamp' => $result['timestamp'],
                        'event_type' => $result['event_type']
                    ]
                ], 200);
            }

            if ($result['status'] === 'geofence_blocked') {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                    'status' => 'geofence_blocked',
                ], 403);
            }

            if ($result['status'] === 'error') {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'event_id' => $result['event_id'],
                'data' => [
                    'employee_number' => $result['employee_number'],
                    'timestamp' => $result['timestamp'],
                    'event_type' => $result['event_type']
                ]
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);

        } catch (\Exception $e) {
            \Log::error('Single clock event processing failed', [
                'error' => $e->getMessage(),
                'payload' => $request->all(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to process clock event',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * BATCH EVENT SYNC - Accepts array of Android format events
     */
    public function batchStore(Request $request)
    {
        $device = $this->getDeviceFromToken($request);
        if (!$device || !$device->isActive()) {
            return response()->json(['success' => false, 'message' => 'Device not authorized.'], 403);
        }

        try {
            // Accept both raw array [...] and wrapped {"events": [...]}
            $body = $request->all();
            if (isset($body['events']) && is_array($body['events'])) {
                $androidEvents = $body['events'];
            } elseif (is_array($body) && isset($body[0])) {
                $androidEvents = $body;
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Request must contain an array of events'
                ], 400);
            }
            $results = [
                'total' => count($androidEvents),
                'created' => 0,
                'duplicates' => 0,
                'failed' => 0,
                'events' => []
            ];

            foreach ($androidEvents as $index => $androidEvent) {
                try {
                    // Validate each Android event
                    $validatedAndroidEvent = $this->validateAndroidEvent($androidEvent);

                    // Convert to internal format
                    $internalData = $this->convertAndroidToInternal($validatedAndroidEvent);

                    // Process the event
                    $result = $this->processClockEvent($internalData, $request);

                    $results['events'][$index] = $result;

                    if ($result['status'] === 'created') {
                        $results['created']++;
                    } elseif ($result['status'] === 'duplicate') {
                        $results['duplicates']++;
                    } else {
                        $results['failed']++;
                    }

                } catch (\Illuminate\Validation\ValidationException $e) {
                    $results['events'][$index] = [
                        'status' => 'validation_failed',
                        'message' => 'Validation failed',
                        'errors' => $e->errors(),
                        'event_data' => $androidEvent
                    ];
                    $results['failed']++;


                    \Log::error('Failed to process batch clock event at index ' . $index, [
                        'event' => $androidEvent,
                        'error' => $e->getMessage()
                    ]);

                } catch (\Exception $e) {
                    $results['events'][$index] = [
                        'status' => 'failed',
                        'message' => $e->getMessage(),
                        'event_data' => $androidEvent
                    ];
                    $results['failed']++;

                    \Log::error('Failed to process batch clock event at index ' . $index, [
                        'event' => $androidEvent,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Batch processing completed',
                'summary' => [
                    'total_processed' => $results['total'],
                    'successfully_created' => $results['created'],
                    'duplicates_ignored' => $results['duplicates'],
                    'failed' => $results['failed']
                ],
                'detailed_results' => $results['events']
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Batch clock event processing failed', [
                'error' => $e->getMessage(),
                'payload' => $request->all(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to process batch events',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
