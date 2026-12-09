<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnassignedPunch extends Model
{
    protected $table = 'unassigned_punches';

    protected $fillable = [
        'third_party_device_id',
        'device_user_pin',
        'employee_number',
        'event_type',
        'timestamp',
        'method',
        'latitude',
        'longitude',
        'raw_payload',
        'status',
        'assigned_employee_id',
        'assigned_at',
    ];

    protected $casts = [
        'timestamp' => 'datetime',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'assigned_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyDevice::class);
    }

    public function assignedEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_employee_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isAssigned(): bool
    {
        return $this->status === 'assigned';
    }

    /**
     * Mark this punch as assigned to an employee.
     */
    public function assignTo(Employee $employee): void
    {
        $this->update([
            'status' => 'assigned',
            'assigned_employee_id' => $employee->id,
            'assigned_at' => now(),
        ]);
    }
}
