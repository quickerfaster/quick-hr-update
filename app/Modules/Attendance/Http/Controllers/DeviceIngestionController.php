<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\ThirdPartyDevice;
use App\Modules\Attendance\Services\DeviceIngestionService;
use App\Modules\Attendance\Services\Device\Normalizers\HikvisionIsapiNormalizer;
use App\Modules\Attendance\Services\Device\Normalizers\ZktecoIclockNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Handles direct device-to-SaaS HTTP push from ZKTeco ADMS and
 * Hikvision ISAPI HTTP Listening devices.
 *
 * No auth middleware — devices authenticate via api_key in the
 * request (query param or header). Rate limiting is applied per
 * device serial.
 */
class DeviceIngestionController extends Controller
{
    public function __construct(
        private DeviceIngestionService $ingestionService,
        private ZktecoIclockNormalizer $zktecoNormalizer,
        private HikvisionIsapiNormalizer $hikvisionNormalizer,
    ) {}

    // =================================================================
    // ZKTeco ADMS / ICLOCK
    // =================================================================

    /**
     * ZKTeco ICLOCK endpoint — handles both GET (handshake) and POST (punch data).
     *
     * GET  /api/devices/zkteco/iclock/cdata
     * POST /api/devices/zkteco/iclock/cdata
     */
    public function zktecoIclockCdata(Request $request): Response
    {
        $deviceSerial = $this->zktecoNormalizer->extractDeviceSerial($request);

        if (!$deviceSerial) {
            return response('ERROR: Missing SN parameter', 400)
                ->header('Content-Type', 'text/plain');
        }

        // Authenticate device
        $device = $this->authenticateZkteco($request, $deviceSerial);
        if (!$device) {
            return response('ERROR: Unauthorized device', 403)
                ->header('Content-Type', 'text/plain');
        }

        // GET: Handshake
        if ($request->isMethod('GET')) {
            $response = $this->zktecoNormalizer->handshakeResponse($deviceSerial);
            return response($response, 200)
                ->header('Content-Type', 'text/plain');
        }

        // POST: Attendance log push
        if ($this->zktecoNormalizer->isAttendancePush($request)) {
            $punches = $this->zktecoNormalizer->normalize($request);
            $counts = $this->ingestionService->ingestBatch($punches);

            Log::info('ZKTeco ingestion complete', array_merge($counts, [
                'device_serial' => $deviceSerial,
            ]));

            // ZKTeco expects plain text "OK" — JSON causes infinite retries
            return response('OK', 200)
                ->header('Content-Type', 'text/plain');
        }

        // Unknown table type — acknowledge to avoid retries
        return response('OK', 200)
            ->header('Content-Type', 'text/plain');
    }

    // =================================================================
    // Hikvision ISAPI HTTP Listening
    // =================================================================

    /**
     * Hikvision ISAPI event push endpoint.
     *
     * POST /api/devices/hikvision/events
     */
    public function hikvisionEvents(Request $request): Response
    {
        $payload = $this->hikvisionNormalizer->extractPayload($request);

        if ($payload === null) {
            return response()->json(['status' => 'error', 'message' => 'Unable to parse payload.'], 400);
        }

        $deviceSerial = $this->hikvisionNormalizer->extractDeviceSerial($request, $payload);

        if (!$deviceSerial) {
            return response()->json(['status' => 'error', 'message' => 'Missing device serial.'], 400);
        }

        // Authenticate device
        $device = $this->authenticateHikvision($request, $deviceSerial);
        if (!$device) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized device.'], 403);
        }

        $punch = $this->hikvisionNormalizer->normalize($request);

        if ($punch === null) {
            // Not an attendance event (heartbeat, tamper, etc.) — acknowledge silently
            return response()->json(['status' => 'ok', 'message' => 'Non-attendance event ignored.']);
        }

        $result = $this->ingestionService->ingest($punch);

        return response()->json([
            'status'  => $result['status'],
            'message' => $result['message'],
        ]);
    }

    // =================================================================
    // Generic Batch (for local sync agent — Phase 3)
    // =================================================================

    /**
     * Generic batch ingestion endpoint for the local sync agent.
     *
     * POST /api/devices/ingest/batch
     */
    public function batchIngest(Request $request): Response
    {
        $validated = $request->validate([
            'api_key'       => 'required|string',
            'device_serial' => 'required|string',
            'punches'       => 'required|array',
            'punches.*.device_user_id' => 'required|string',
            'punches.*.timestamp'      => 'required|date',
            'punches.*.event_type'     => 'required|string',
            'punches.*.method'         => 'nullable|string',
        ]);

        $device = ThirdPartyDevice::where('device_serial', $validated['device_serial'])
            ->where('api_key', $validated['api_key'])
            ->first();

        if (!$device || !$device->isActive()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or inactive device.'], 403);
        }

        $punches = [];
        foreach ($validated['punches'] as $p) {
            $punches[] = new \App\Modules\Attendance\Services\Device\Normalizers\NormalizedPunch(
                deviceSerial: $validated['device_serial'],
                deviceUserId: $p['device_user_id'],
                timestamp: \Carbon\Carbon::parse($p['timestamp']),
                eventType: $p['event_type'],
                method: $p['method'] ?? 'biometric',
                latitude: $p['latitude'] ?? null,
                longitude: $p['longitude'] ?? null,
            );
        }

        $counts = $this->ingestionService->ingestBatch($punches);

        return response()->json([
            'status' => 'ok',
            'counts' => $counts,
        ]);
    }

    // =================================================================
    // Authentication helpers
    // =================================================================

    /**
     * Authenticate a ZKTeco device by its serial and api_key.
     *
     * ZKTeco devices may send the key as a query param or header.
     */
    protected function authenticateZkteco(Request $request, string $deviceSerial): ?ThirdPartyDevice
    {
        $apiKey = $request->query('api_key')
            ?? $request->header('X-Device-Key')
            ?? $request->bearerToken();

        if (!$apiKey) {
            return null;
        }

        return ThirdPartyDevice::where('device_serial', $deviceSerial)
            ->where('api_key', $apiKey)
            ->first();
    }

    /**
     * Authenticate a Hikvision device by its serial and api_key.
     */
    protected function authenticateHikvision(Request $request, string $deviceSerial): ?ThirdPartyDevice
    {
        $apiKey = $request->query('api_key')
            ?? $request->header('X-Device-Key')
            ?? $request->bearerToken();

        if (!$apiKey) {
            return null;
        }

        return ThirdPartyDevice::where('device_serial', $deviceSerial)
            ->where('api_key', $apiKey)
            ->first();
    }
}
