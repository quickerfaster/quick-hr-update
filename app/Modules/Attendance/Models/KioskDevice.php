<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Model;

class KioskDevice extends Model
{
    protected $table = 'kiosk_devices';

    protected $fillable = [
        'activation_code', 'activation_code_used', 'api_token', 'company_id', 'location_id',
        'is_multi_company',
        'device_id', 'device_name', 'device_model', 'status',
        'require_geofence', 'geofence_latitude', 'geofence_longitude',
        'geofence_radius_meters', 'allowed_clock_methods',
        'face_match_threshold', 'sync_interval_minutes', 'kiosk_mode',
        'config_version',
        'last_seen_at', 'app_version', 'battery_pct', 'storage_free_mb',
    ];

    protected $casts = [
        'activation_code_used' => 'boolean',
        'is_multi_company' => 'boolean',
        'require_geofence' => 'boolean',
        'allowed_clock_methods' => 'json',
        'face_match_threshold' => 'float',
        'sync_interval_minutes' => 'integer',
        'kiosk_mode' => 'boolean',
        'config_version' => 'integer',
        'last_seen_at' => 'datetime',
        'battery_pct' => 'integer',
        'storage_free_mb' => 'integer',
    ];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }
}
