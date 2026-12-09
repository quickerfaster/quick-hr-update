<?php

namespace App\Modules\Attendance\Services\Device\Normalizers;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Parses ZKTeco ADMS / ICLOCK protocol payloads.
 *
 * Handles:
 *  - GET handshake (device check-in)
 *  - POST attendance log push (tab-separated plain text)
 *
 * @see Appendix A of the integration plan for wire protocol details.
 */
class ZktecoIclockNormalizer
{
    /** @var array<int, string> ZKTeco status code → internal event type */
    protected array $statusMap = [
        0 => 'clock_in',
        1 => 'clock_out',
        2 => 'break_start',
        3 => 'break_end',
        4 => 'overtime_in',
        5 => 'overtime_out',
    ];

    /** @var array<int, string> ZKTeco verify code → method string */
    protected array $verifyMap = [
        1  => 'fingerprint',
        3  => 'pin',
        4  => 'card',
        15 => 'face',
    ];

    /**
     * Build the handshake response for a GET request.
     */
    public function handshakeResponse(string $deviceSerial): string
    {
        return implode("\n", [
            "GET OPTION FROM: {$deviceSerial}",
            "ATTLOGStamp=None",
            "OPERLOGStamp=9999",
            "ErrorDelay=30",
            "Delay=10",
            "TransTimes=00:00;14:05",
            "TransInterval=1",
            "TransFlag=1111000000",
            "TimeZone=1",
            "Realtime=1",
            "Encrypt=None",
        ]);
    }

    /**
     * Extract the device serial from the request query string.
     */
    public function extractDeviceSerial(Request $request): ?string
    {
        return $request->query('SN');
    }

    /**
     * Check if this is an attendance log push (POST with table=ATTLOG).
     */
    public function isAttendancePush(Request $request): bool
    {
        return $request->isMethod('POST')
            && $request->query('table') === 'ATTLOG';
    }

    /**
     * Parse the tab-separated punch data from the request body.
     *
     * @return NormalizedPunch[]
     */
    public function normalize(Request $request): array
    {
        $deviceSerial = $this->extractDeviceSerial($request);
        $body = $request->getContent();
        $lines = explode("\n", trim($body));

        $punches = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $fields = explode("\t", $line);

            if (count($fields) < 4) {
                continue; // Malformed line — skip
            }

            $pin       = trim($fields[0]);
            $timestamp = trim($fields[1]);
            $status    = (int) trim($fields[2]);
            $verify    = (int) trim($fields[3]);

            // Map to internal types
            $eventType = $this->statusMap[$status] ?? null;
            $method    = $this->verifyMap[$verify] ?? 'biometric';

            if ($eventType === null) {
                continue; // Unknown status code — skip
            }

            try {
                $carbon = Carbon::createFromFormat('Y-m-d H:i:s', $timestamp);
            } catch (\Exception $e) {
                continue; // Invalid timestamp — skip
            }

            $punches[] = new NormalizedPunch(
                deviceSerial: $deviceSerial,
                deviceUserId: $pin,
                timestamp: $carbon,
                eventType: $eventType,
                method: $method,
                rawPayload: $line,
            );
        }

        return $punches;
    }
}
