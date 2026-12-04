<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Attendance\Http\Controllers\ClockEventController;
use App\Modules\Attendance\Http\Controllers\KioskController;
use App\Modules\Attendance\Http\Controllers\ClockAppController;

Route::middleware([
    'web',
    'auth',
])->group(function () {

    // Clock Event API routes (for Android sync)
    Route::post('/api/clock-events', [ClockEventController::class, 'store'])
        ->name('clock-events.store');

    Route::post('/api/clock-events/batch', [ClockEventController::class, 'storeBatch'])
        ->name('clock-events.store-batch');

});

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

// Clock App API routes
Route::get('/api/clock-app/config', [ClockAppController::class, 'config'])
    ->name('clock-app.config');

Route::middleware(['web', 'auth'])->group(function () {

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
