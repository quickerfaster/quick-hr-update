<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Attendance\Http\Controllers\ClockEventController;
use App\Modules\Attendance\Http\Controllers\KioskController;
use App\Modules\Attendance\Http\Controllers\ClockAppController;
use App\Modules\Attendance\Http\Controllers\DeviceIngestionController;

// Clock Event API routes (token authenticated via Bearer token in controller)
Route::post('/api/clock-events', [ClockEventController::class, 'store'])
    ->name('clock-events.store');

Route::post('/api/clock-events/batch', [ClockEventController::class, 'batchStore'])
    ->name('clock-events.store-batch');

// Kiosk API routes (token validated in controller via api_token)
Route::get('/api/kiosk/check-activation', [KioskController::class, 'checkActivation'])
    ->name('kiosk.check-activation');

Route::post('/api/kiosk/activate', [KioskController::class, 'activate'])
    ->name('kiosk.activate');

Route::get('/api/kiosk/employees', [KioskController::class, 'employees'])
    ->name('kiosk.employees');

Route::post('/api/kiosk/heartbeat', [KioskController::class, 'heartbeat'])
    ->name('kiosk.heartbeat');

Route::post('/api/kiosk/pin-verify', [KioskController::class, 'pinVerify'])
    ->name('kiosk.pin-verify');

Route::post('/api/kiosk/set-pin', [KioskController::class, 'setPin'])
    ->name('kiosk.set-pin');

// Third-Party Biometric Device Ingestion (no auth middleware — devices authenticate via api_key)
Route::prefix('api/devices')->group(function () {
    // ZKTeco ADMS / ICLOCK push (handles GET handshake + POST punch data)
    Route::match(['get', 'post'], '/zkteco/iclock/cdata', [DeviceIngestionController::class, 'zktecoIclockCdata']);

    // Hikvision ISAPI HTTP Listening event push
    Route::post('/hikvision/events', [DeviceIngestionController::class, 'hikvisionEvents']);

    // Generic batch ingestion (for local sync agent — Phase 3)
    Route::post('/ingest/batch', [DeviceIngestionController::class, 'batchIngest']);
});

// Clock App API routes (token-authenticated via Sanctum)
Route::post('/api/auth/login', [ClockAppController::class, 'login'])
    ->name('clock-app.login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/api/clock-app/config', [ClockAppController::class, 'config'])
        ->name('clock-app.config');

    Route::get('/api/clock-app/timeline', [ClockAppController::class, 'timeline'])
        ->name('clock-app.timeline');
});

// Device Registration Management (admin)
Route::middleware(['web', 'auth', 'qf.resolve-company-context'])->group(function () {
    Route::get('/attendance/device-registrations', function () {
        return view('attendance::device-registrations');
    })->name('attendance.device-registrations');

    Route::get('/attendance/device-registrations/{id}/unbind', function ($id) {
        \App\Modules\Attendance\Models\DeviceRegistration::destroy($id);
        return redirect()->route('attendance.device-registrations')
            ->with('success', 'Device unbound successfully.');
    })->name('attendance.device-registrations.unbind');

    // Kiosk Device management (uses drawers — index only)
    Route::get('/attendance/kiosk-devices', function () {
        return view('attendance::kiosk-devices');
    })->name('attendance.kiosk-devices');

    Route::get('/attendance/kiosk-devices/{id}/qr', function () {
        return view('attendance::kiosk-qr');
    })->name('attendance.kiosk-devices.qr');

    // Third-Party Biometric Device management
    Route::get('/attendance/third-party-devices', function () {
        return view('attendance::third-party-devices');
    })->name('attendance.third-party-devices');

    // Kiosk & Clock App Reports dashboard
    Route::get('/attendance/dashboard-kiosk-reports', function () {
        return view('attendance::dashboard-kiosk-reports');
    })->name('attendance.dashboard-kiosk-reports');
});

Route::middleware(['web', 'auth', 'qf.resolve-company-context'])->group(function () {

    Route::get('/attendance/dashboard', function () {
        return view('attendance::dashboard');
    })->name('attendance.dashboard');

    // My Attendance — Employee Self-Service view
    Route::get('/attendance/my-attendance', function () {
        return view('attendance::attendance.my-attendance');
    })->name('attendance.my-attendance');

    // Overview dashboards
    Route::get('/attendance/dashboard-time-overview', function () {
        return view('attendance::dashboard-time-overview');
    })->name('attendance.dashboard-time-overview');

    Route::get('/attendance/dashboard-policies-overview', function () {
        return view('attendance::dashboard-policies-overview');
    })->name('attendance.dashboard-policies-overview');

    Route::get('/attendance/dashboard-scheduling-overview', function () {
        return view('attendance::dashboard-scheduling-overview');
    })->name('attendance.dashboard-scheduling-overview');

    // Adjust Attendance view
    Route::get('/attendance/adjust-attendance', function () {
        return view('attendance::adjust-attendance');
    })->name('attendance.adjust-attendance');

    // Attendance Work Sessions view
    Route::get('/attendance/attendance-work-sessions', function () {
        return view('attendance::attendance-work-sessions');
    })->name('attendance.attendance-work-sessions');

    // Clock Events view
    Route::get('/attendance/clock-events', function () {
        return view('attendance::clock-events');
    })->name('attendance.clock-events');

    // Routes for AttendancePolicy
    Route::get('attendance-policies/create', function (\Illuminate\Http\Request $request) {
        return view('attendance::attendance-policies.create', [
            'configKey' => 'attendance.attendance_policy',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('attendance-policies.create');

    Route::get('attendance-policies/{id}', function (\Illuminate\Http\Request $request, $id) {
        return view('attendance::attendance-policies.show', [
            'recordId' => (int) $id,
            'configKey' => 'attendance.attendance_policy',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('attendance-policies.show')->where('id', '[0-9]+');

    Route::get('attendance-policies/{id}/edit', function (\Illuminate\Http\Request $request, $id) {
        return view('attendance::attendance-policies.edit', [
            'recordId' => (int) $id,
            'configKey' => 'attendance.attendance_policy',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('attendance-policies.edit')->where('id', '[0-9]+');

    // Routes for Attendance
    Route::get('attendances/create', function (\Illuminate\Http\Request $request) {
        return view('attendance::attendances.create', [
            'configKey' => 'attendance.attendance',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('attendances.create');

    Route::get('attendances/{id}', function (\Illuminate\Http\Request $request, $id) {
        return view('attendance::attendances.show', [
            'recordId' => (int) $id,
            'configKey' => 'attendance.attendance',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('attendances.show')->where('id', '[0-9]+');

    Route::get('attendances/{id}/edit', function (\Illuminate\Http\Request $request, $id) {
        return view('attendance::attendances.edit', [
            'recordId' => (int) $id,
            'configKey' => 'attendance.attendance',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('attendances.edit')->where('id', '[0-9]+');

    // Routes for WorkPattern
    Route::get('work-patterns/create', function (\Illuminate\Http\Request $request) {
        return view('attendance::work-patterns.create', [
            'configKey' => 'attendance.work_pattern',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('work-patterns.create');

    Route::get('work-patterns/{id}', function (\Illuminate\Http\Request $request, $id) {
        return view('attendance::work-patterns.show', [
            'recordId' => (int) $id,
            'configKey' => 'attendance.work_pattern',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('work-patterns.show')->where('id', '[0-9]+');

    Route::get('work-patterns/{id}/edit', function (\Illuminate\Http\Request $request, $id) {
        return view('attendance::work-patterns.edit', [
            'recordId' => (int) $id,
            'configKey' => 'attendance.work_pattern',
            'returnParams' => $request->only(['page', 'perPage', 'search', 'sort', 'activeFilters'])
        ]);
    })->name('work-patterns.edit')->where('id', '[0-9]+');

});
