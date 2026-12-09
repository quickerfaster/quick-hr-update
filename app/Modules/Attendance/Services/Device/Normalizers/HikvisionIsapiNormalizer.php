<?php

namespace App\Modules\Attendance\Services\Device\Normalizers;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Parses Hikvision ISAPI HTTP Listening event payloads.
 *
 * Handles multipart/form-data (primary) and application/json (fallback).
 * Filters out non-attendance events (heartbeat, tamper, door sensor).
 *
 * @see Appendix B of the integration plan for wire protocol details.
 */
class HikvisionIsapiNormalizer
{
    /** @var array<int, string> Valid subEventType → method mapping */
    protected array $validSubTypes = [
        75 => 'face',
        38 => 'fingerprint',
        1  => 'card',
        25 => 'pin',
    ];

    /** @var array<string, string|null> attendanceStatus → internal event type */
    protected array $attendanceMap = [
        'checkIn'      => 'clock_in',
        'checkOut'     => 'clock_out',
        'breakOut'     => 'break_start',
        'breakIn'      => 'break_end',
        'overtimeIn'   => 'overtime_in',
        'overtimeOut'  => 'overtime_out',
        'undefined'    => null, // User didn't press a function key — ignore
    ];

    /**
     * Extract the device serial from the request.
     *
     * Checks ?sn= query param first (safest), then falls back to
     * deviceID in the JSON payload.
     */
    public function extractDeviceSerial(Request $request, array $payload): ?string
    {
        return $request->query('sn')
            ?? $payload['deviceID']
            ?? $payload['AccessControllerEvent']['deviceID']
            ?? null;
    }

    /**
     * Parse the Hikvision event payload from the request.
     *
     * Supports multipart/form-data (AccessControllerEvent part) and
     * raw application/json body.
     */
    public function extractPayload(Request $request): ?array
    {
        // Primary: multipart/form-data with AccessControllerEvent part
        if ($request->has('AccessControllerEvent')) {
            $part = $request->input('AccessControllerEvent');
            if (is_string($part)) {
                return json_decode($part, true);
            }
            return $part;
        }

        // Fallback: raw JSON body (older firmware)
        $body = json_decode($request->getContent(), true);
        if (is_array($body)) {
            return $body;
        }

        return null;
    }

    /**
     * Normalize a Hikvision event into a NormalizedPunch, or return null
     * if the event should be ignored (heartbeat, tamper, failed scan, etc.).
     */
    public function normalize(Request $request): ?NormalizedPunch
    {
        $payload = $this->extractPayload($request);
        if ($payload === null) {
            return null;
        }

        $deviceSerial = $this->extractDeviceSerial($request, $payload);
        if ($deviceSerial === null) {
            return null;
        }

        $event = $payload['AccessControllerEvent'] ?? [];

        // --- Event Filtering ---

        // Must be Access Control Event (majorEventType === 5)
        $majorEventType = $event['majorEventType'] ?? null;
        if ($majorEventType !== 5) {
            return null; // heartbeat, tamper, door sensor — ignore
        }

        // Must be a valid authentication success
        $subEventType = $event['subEventType'] ?? null;
        if (!isset($this->validSubTypes[$subEventType])) {
            return null; // failed scan or unknown event — ignore
        }

        // Must have an employee number
        $employeeNo = $event['employeeNoString'] ?? null;
        if (empty($employeeNo)) {
            return null; // no employee identified — ignore
        }

        // --- Field Extraction ---

        $attendanceStatus = $event['attendanceStatus'] ?? 'undefined';
        $eventType = $this->attendanceMap[$attendanceStatus] ?? null;
        if ($eventType === null) {
            return null; // undefined or unknown status — ignore
        }

        $method = $this->validSubTypes[$subEventType];

        $dateTime = $payload['dateTime'] ?? now()->toIso8601String();
        try {
            $timestamp = Carbon::parse($dateTime);
        } catch (\Exception $e) {
            return null;
        }

        return new NormalizedPunch(
            deviceSerial: $deviceSerial,
            deviceUserId: $employeeNo,
            timestamp: $timestamp,
            eventType: $eventType,
            method: $method,
            rawPayload: json_encode($payload),
        );
    }
}
