<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ThirdPartyDeviceEmployeeMapping extends Model
{
    protected $table = 'third_party_device_employee_mappings';

    protected $fillable = [
        'third_party_device_id',
        'employee_id',
        'device_user_id',
        'device_card_number',
        'is_active',
        'last_synced_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyDevice::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Find an employee by device serial and device user ID (PIN).
     */
    public static function resolveEmployee(string $deviceSerial, string $deviceUserId): ?Employee
    {
        $device = ThirdPartyDevice::where('device_serial', $deviceSerial)->first();
        if (!$device) {
            return null;
        }

        $mapping = static::where('third_party_device_id', $device->id)
            ->where('device_user_id', $deviceUserId)
            ->where('is_active', true)
            ->first();

        return $mapping?->employee;
    }
}
