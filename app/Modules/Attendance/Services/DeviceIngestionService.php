<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Jobs\ProcessAttendanceJob;
use App\Modules\Attendance\Models\ClockEvent;
use App\Modules\Attendance\Models\ThirdPartyDevice;
use App\Modules\Attendance\Models\ThirdPartyDeviceEmployeeMapping;
use App\Modules\Attendance\Models\UnassignedPunch;
use App\Modules\Attendance\Services\Device\Normalizers\NormalizedPunch;
use App\Modules\Hr\Models\Employee;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Core ingestion service for third-party biometric device punches.
 *
 * Accepts a NormalizedPunch from any protocol normalizer, resolves
 * device → employee mapping, handles idempotency, creates ClockEvent
 * records, and dispatches attendance recalculation.
 *
 * Unmapped PINs are quarantined in the unassigned_punches table
 * rather than being dropped.
 */
class DeviceIngestionService
{
    /**
     * Ingest a single normalized punch.
     *
     * @return array{status: string, message: string, event_id?: int}
     */
    public function ingest(NormalizedPunch $punch): array
    {
        // 1. Resolve device
        $device = ThirdPartyDevice::where('device_serial', $punch->deviceSerial)->first();
        if (!$device) {
            Log::warning('DeviceIngestion: unknown device', [
                'device_serial' => $punch->deviceSerial,
            ]);
            return ['status' => 'error', 'message' => 'Unknown device serial.'];
        }

        if (!$device->isActive()) {
            return ['status' => 'error', 'message' => 'Device is not active.'];
        }

        // 2. Idempotency check (60-second dedup cache)
        $dedupKey = 'device_punch:' . $punch->dedupKey();
        if (\App\Support\TenantCache::has($dedupKey)) {
            return ['status' => 'duplicate', 'message' => 'Duplicate punch ignored.'];
        }

        // 3. Resolve employee from device PIN mapping
        $employee = ThirdPartyDeviceEmployeeMapping::resolveEmployee(
            $punch->deviceSerial,
            $punch->deviceUserId
        );

        if (!$employee) {
            // Quarantine — store as unassigned punch
            $this->quarantine($device, $punch);
            \App\Support\TenantCache::put($dedupKey, true, 60);
            return ['status' => 'unassigned', 'message' => 'PIN not mapped to any employee. Stored in unassigned queue.'];
        }

        // 4. DB-level idempotency (unique constraint on clock_events)
        $existing = ClockEvent::where('employee_id', $employee->id)
            ->where('event_type', $punch->eventType)
            ->where('timestamp', $punch->timestamp)
            ->exists();

        if ($existing) {
            \App\Support\TenantCache::put($dedupKey, true, 60);
            return ['status' => 'duplicate', 'message' => 'Duplicate event (DB).'];
        }

        // 5. Create ClockEvent
        $event = ClockEvent::create([
            'company_id'      => $employee->company_id,
            'employee_id'     => $employee->id,
            'employee_number' => $employee->employee_number,
            'event_type'      => $punch->eventType,
            'timestamp'       => $punch->timestamp,
            'method'          => 'biometric',
            'device_id'       => $punch->deviceSerial,
            'device_name'     => $device->device_name ?? $device->device_model,
            'latitude'        => $punch->latitude,
            'longitude'       => $punch->longitude,
            'ip_address'      => request()->ip(),
            'sync_status'     => 'synced',
        ]);

        // 6. Dispatch attendance recalculation
        ProcessAttendanceJob::dispatch($employee->id, $punch->timestamp->toDateString());

        // 7. Update device heartbeat
        $device->heartbeat();

        \App\Support\TenantCache::put($dedupKey, true, 60);

        Log::info('DeviceIngestion: punch recorded', [
            'device_serial' => $punch->deviceSerial,
            'employee_id'   => $employee->id,
            'event_type'    => $punch->eventType,
            'event_id'      => $event->id,
        ]);

        return [
            'status'   => 'created',
            'message'  => 'Clock event recorded.',
            'event_id' => $event->id,
        ];
    }

    /**
     * Ingest a batch of normalized punches.
     *
     * @param NormalizedPunch[] $punches
     * @return array{processed: int, duplicates: int, unassigned: int, errors: int}
     */
    public function ingestBatch(array $punches): array
    {
        $counts = ['processed' => 0, 'duplicates' => 0, 'unassigned' => 0, 'errors' => 0];

        foreach ($punches as $punch) {
            $result = $this->ingest($punch);
            switch ($result['status']) {
                case 'created':
                    $counts['processed']++;
                    break;
                case 'duplicate':
                    $counts['duplicates']++;
                    break;
                case 'unassigned':
                    $counts['unassigned']++;
                    break;
                default:
                    $counts['errors']++;
                    break;
            }
        }

        return $counts;
    }

    /**
     * Quarantine an unmapped punch for later assignment.
     */
    protected function quarantine(ThirdPartyDevice $device, NormalizedPunch $punch): void
    {
        UnassignedPunch::create([
            'third_party_device_id' => $device->id,
            'device_user_pin'       => $punch->deviceUserId,
            'event_type'            => $punch->eventType,
            'timestamp'             => $punch->timestamp,
            'method'                => $punch->method,
            'latitude'              => $punch->latitude,
            'longitude'             => $punch->longitude,
            'raw_payload'           => $punch->rawPayload,
            'status'                => 'pending',
        ]);

        Log::info('DeviceIngestion: punch quarantined', [
            'device_serial' => $punch->deviceSerial,
            'device_user_pin' => $punch->deviceUserId,
        ]);
    }

    /**
     * Reconcile unassigned punches after a new employee mapping is created.
     *
     * Call this after creating/updating a ThirdPartyDeviceEmployeeMapping.
     */
    public function reconcileUnassigned(ThirdPartyDevice $device, string $deviceUserId, Employee $employee): int
    {
        $unassigned = UnassignedPunch::where('third_party_device_id', $device->id)
            ->where('device_user_pin', $deviceUserId)
            ->where('status', 'pending')
            ->get();

        $count = 0;

        foreach ($unassigned as $punch) {
            // Re-check idempotency
            $existing = ClockEvent::where('employee_id', $employee->id)
                ->where('event_type', $punch->event_type)
                ->where('timestamp', $punch->timestamp)
                ->exists();

            if ($existing) {
                $punch->update(['status' => 'ignored']);
                continue;
            }

            ClockEvent::create([
                'company_id'      => $employee->company_id,
                'employee_id'     => $employee->id,
                'employee_number' => $employee->employee_number,
                'event_type'      => $punch->event_type,
                'timestamp'       => $punch->timestamp,
                'method'          => $punch->method,
                'device_id'       => $device->device_serial,
                'device_name'     => $device->device_name ?? $device->device_model,
                'latitude'        => $punch->latitude,
                'longitude'       => $punch->longitude,
                'sync_status'     => 'synced',
            ]);

            ProcessAttendanceJob::dispatch($employee->id, $punch->timestamp->toDateString());

            $punch->assignTo($employee);
            $count++;
        }

        return $count;
    }
}
