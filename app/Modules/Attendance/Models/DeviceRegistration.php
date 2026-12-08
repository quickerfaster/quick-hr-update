<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceRegistration extends Model
{
    protected $table = 'device_registrations';

    protected $fillable = [
        'device_id',
        'employee_id',
        'employee_number',
        'last_login_at',
        'is_active',
    ];

    protected $casts = [
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
