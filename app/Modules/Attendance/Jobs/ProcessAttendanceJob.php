<?php

namespace App\Modules\Attendance\Jobs;

use App\Traits\HasTenantDatabase;
use App\Modules\Hr\Models\Employee;
use App\Modules\Attendance\Services\AttendanceAggregator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessAttendanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use HasTenantDatabase;

    public $tries = 3;
    public $backoff = [60, 300, 600]; // 1 min, 5 min, 10 min

    public function __construct(
        protected int $employeeId,
        protected string $date
    ) {
        $this->captureTenantContext();
    }

    public function handle(AttendanceAggregator $aggregator): void
    {
        $this->restoreTenantContext();
        $employee = Employee::withoutCompanyScope()
            ->with(['employeePosition' => function ($q) {
                $q->withoutGlobalScope(\QuickerFaster\UILibrary\Scopes\CompanyScope::class);
            }])
            ->find($this->employeeId);
        if (!$employee) {
            \Log::error("ProcessAttendanceJob: Employee {$this->employeeId} not found");
            return;
        }
        $aggregator->recalculateForDay($employee->employee_number, $this->date);
    }

    public function failed(\Throwable $exception): void
    {
        \Log::error('ProcessAttendanceJob failed', [
            'employee_id' => $this->employeeId,
            'date' => $this->date,
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString(),
        ]);
    }
}
