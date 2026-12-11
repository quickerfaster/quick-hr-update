<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Modules\Attendance\Models\ClockEvent;
use App\Modules\Attendance\Models\Attendance;
use App\Modules\Attendance\Models\AttendanceSession;
use App\Modules\Hr\Models\Employee;

// ═══════════════════════════════════════════════════════════════
// TEMPORARY DIAGNOSTIC — Remove after debugging attendance issue
// Access: /debug/attendance-pipeline
// ═══════════════════════════════════════════════════════════════
Route::get('/debug/attendance-pipeline', function () {
    $results = [];

    // 1. Queue Status
    $results['pending_jobs'] = DB::table('jobs')->count();
    $results['failed_jobs'] = DB::table('failed_jobs')->count();

    // 2. Clock Events
    $results['total_clock_events'] = ClockEvent::count();
    $results['recent_clock_events'] = ClockEvent::latest()->limit(5)->get(['id', 'employee_id', 'employee_number', 'event_type', 'timestamp', 'created_at'])->toArray();

    // 3. Attendance
    $results['total_attendance'] = Attendance::count();
    $results['recent_attendance'] = Attendance::latest()->limit(5)->get(['id', 'employee_id', 'status', 'date', 'net_hours', 'created_at'])->toArray();

    // 4. Sessions
    $results['total_sessions'] = AttendanceSession::count();

    // 5. Queue Worker Log
    $logPath = storage_path('logs/queue-worker.log');
    $results['worker_log_exists'] = file_exists($logPath);
    if (file_exists($logPath)) {
        $lines = file($logPath);
        $results['worker_log_tail'] = array_slice($lines, -30);
        $logContent = file_get_contents($logPath);
        $results['worker_has_error'] = stripos($logContent, 'error') !== false || stripos($logContent, 'exception') !== false;
    }

    // 6. Laravel Log — relevant errors
    $laravelPath = storage_path('logs/laravel.log');
    if (file_exists($laravelPath)) {
        $logLines = file($laravelPath);
        $relevant = array_filter($logLines, fn($l) =>
            stripos($l, 'ProcessAttendanceJob') !== false ||
            stripos($l, 'Calculator fail') !== false ||
            stripos($l, 'Position not found') !== false ||
            stripos($l, 'recalculateForDay') !== false
        );
        $results['relevant_log_errors'] = array_values(array_slice($relevant, -20));
        $results['log_tail'] = array_slice($logLines, -10);
    }

    // 7. Employee position check
    $sample = Employee::with('employeePosition')->latest()->limit(5)->get();
    $results['employee_sample'] = $sample->map(fn($e) => [
        'id' => $e->id,
        'number' => $e->employee_number,
        'has_position' => $e->employeePosition ? 'YES' : 'NO ⚠️',
        'company_id' => $e->company_id,
    ])->toArray();

    // 8. Clock events → attendance match
    $events = ClockEvent::latest()->limit(10)->get();
    $results['event_attendance_gap'] = $events->map(function ($e) {
        $has = Attendance::where('employee_id', $e->employee_id)
            ->whereDate('date', $e->timestamp->toDateString())->exists();
        return [
            'event_id' => $e->id,
            'emp' => $e->employee_number,
            'type' => $e->event_type,
            'time' => $e->timestamp->toDateTimeString(),
            'has_attendance' => $has ? '✅' : '❌',
        ];
    })->toArray();

    return response()->json($results, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
});

// ═══════════════════════════════════════════════════════════════
// END DIAGNOSTIC
// ═══════════════════════════════════════════════════════════════

Route::get('/', function () {
    return view('landing');
});

// Signup
Route::get('/signup', function () {
    return view('signup');
})->name('signup');

// System — Signup Requests (Super Admin)
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/system/signup-requests', function () {
        $status = request('status', 'pending');
        $requests = \App\Models\SignupRequest::with('plan')
            ->where('status', $status)
            ->latest()
            ->get();
        $pendingCount = \App\Models\SignupRequest::where('status', 'pending')->count();
        return view('admin.signup-requests', compact('requests', 'pendingCount'));
    })->name('system.signup-requests');

    Route::post('/system/signup-requests/{id}/approve', function ($id) {
        $req = \App\Models\SignupRequest::findOrFail($id);
        $req->update(['status' => 'approved']);
        return redirect()->back()->with('success', "{$req->company_name} approved!");
    });

    Route::post('/system/signup-requests/{id}/reject', function ($id) {
        $req = \App\Models\SignupRequest::findOrFail($id);
        $req->update(['status' => 'rejected']);
        return redirect()->back()->with('success', "{$req->company_name} rejected.");
    });
});

// Onboarding (post-signup setup wizard)
Route::get('/onboarding', function () {
    return view('onboarding');
})->name('onboarding');

// Payment Webhooks (no CSRF protection — external service calls these)
Route::post('/webhooks/paystack', [\App\Http\Controllers\PaymentWebhookController::class, 'paystack'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

// Clock App QR Setup — shows QR code encoding the server URL
// so employees can scan to auto-configure the app
Route::get('/clock-app-setup', function () {
    return view('clock-app-setup');
})->name('clock-app.setup');

Route::get('/clear-cache', function () {
    \Illuminate\Support\Facades\Artisan::call('optimize:clear');
    return 'All caches cleared. <a href="/">Go to home</a>';
});
