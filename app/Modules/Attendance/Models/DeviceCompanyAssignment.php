<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Hr\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceCompanyAssignment extends Model
{
    protected $table = 'device_company_assignments';

    protected $fillable = [
        'third_party_device_id',
        'company_id',
        'pin_range_start',
        'pin_range_end',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyDevice::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Check if a given PIN falls within this assignment's range.
     */
    public function isPinInRange(string $pin): bool
    {
        if ($this->pin_range_start === null && $this->pin_range_end === null) {
            return true; // No range restriction
        }

        $pinInt = (int) $pin;
        $start = (int) $this->pin_range_start;
        $end = (int) $this->pin_range_end;

        return $pinInt >= $start && $pinInt <= $end;
    }
}
