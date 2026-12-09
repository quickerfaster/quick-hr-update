<?php

namespace App\Modules\Attendance\Services\Device\Normalizers;

use Carbon\Carbon;

/**
 * DTO representing a single attendance punch normalized from any device protocol.
 */
class NormalizedPunch
{
    public function __construct(
        public readonly string $deviceSerial,
        public readonly string $deviceUserId,
        public readonly Carbon $timestamp,
        public readonly string $eventType,     // clock_in, clock_out, break_start, break_end, overtime_in, overtime_out
        public readonly string $method,         // fingerprint, face, card, pin
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
        public readonly ?string $rawPayload = null,
    ) {}

    /**
     * Build a deduplication key for idempotency checks.
     */
    public function dedupKey(): string
    {
        return implode(':', [
            $this->deviceSerial,
            $this->deviceUserId,
            $this->timestamp->format('Y-m-d H:i:s'),
            $this->eventType,
        ]);
    }

    public function toArray(): array
    {
        return [
            'device_serial'  => $this->deviceSerial,
            'device_user_id' => $this->deviceUserId,
            'timestamp'      => $this->timestamp->toIso8601String(),
            'event_type'     => $this->eventType,
            'method'         => $this->method,
            'latitude'       => $this->latitude,
            'longitude'      => $this->longitude,
        ];
    }
}
