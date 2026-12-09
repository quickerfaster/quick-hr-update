<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Hr\Models\Company;
use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ThirdPartyDevice extends Model
{
    use SoftDeletes;

    protected $table = 'third_party_devices';

    protected $fillable = [
        'device_type',
        'device_serial',
        'device_model',
        'device_name',
        'protocol',
        'api_key',
        'location_id',
        'status',
        'firmware_version',
        'last_seen_at',
        'config',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'config' => 'json',
    ];

    protected static function booted(): void
    {
        static::creating(function (ThirdPartyDevice $device) {
            if (empty($device->api_key)) {
                $device->api_key = 'dp_sk_' . Str::random(48);
            }
        });
    }

    /**
     * Companies assigned to this device (within the same database).
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'device_company_assignments')
            ->withPivot(['pin_range_start', 'pin_range_end', 'is_active'])
            ->withTimestamps();
    }

    /**
     * Employee-to-device-PIN mappings.
     */
    public function employeeMappings(): HasMany
    {
        return $this->hasMany(ThirdPartyDeviceEmployeeMapping::class);
    }

    /**
     * Clock events recorded by this device.
     */
    public function clockEvents(): HasMany
    {
        return $this->hasMany(ClockEvent::class, 'device_id', 'device_serial');
    }

    /**
     * Unassigned punches from this device.
     */
    public function unassignedPunches(): HasMany
    {
        return $this->hasMany(UnassignedPunch::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * Regenerate the device API key.
     */
    public function regenerateApiKey(): string
    {
        $key = 'dp_sk_' . Str::random(48);
        $this->update(['api_key' => $key]);
        return $key;
    }

    /**
     * Record a heartbeat (updates last_seen_at).
     */
    public function heartbeat(?string $firmwareVersion = null): void
    {
        $this->update([
            'last_seen_at' => now(),
            'firmware_version' => $firmwareVersion ?? $this->firmware_version,
        ]);
    }
}
