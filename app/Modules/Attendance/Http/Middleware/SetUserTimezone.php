<?php

namespace App\Modules\Attendance\Http\Middleware;

use Closure;
use App\Modules\Attendance\Services\UserTimezone;
use Illuminate\Http\Request;

/**
 * SetUserTimezone — applies the authenticated user's effective timezone
 * to the current request so that all date/time rendering (data tables,
 * forms, widgets) displays timestamps in local time.
 *
 * Uses the same three-tier cascade as the ClockInOut component:
 *   1. User preference   → auth()->user()->getSetting('timezone')
 *   2. Company timezone  → employee->company->timezone
 *   3. System default    → config('app.timezone', 'UTC')
 *
 * When user preference settings are added in the future, this middleware
 * requires zero changes — UserTimezone::resolve() will automatically
 * pick up the new preference tier.
 */
class SetUserTimezone
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();

        if ($user) {
            // Resolve employee ID from the user's employee record (if linked)
            $employeeId = null;
            if (method_exists($user, 'employee')) {
                $employeeId = $user->employee?->id;
            }

            $timezone = UserTimezone::resolve($employeeId);

            \Log::info('SetUserTimezone middleware', [
                'user_id' => $user->id,
                'employee_id' => $employeeId,
                'resolved_timezone' => $timezone,
                'app_timezone_before' => config('app.timezone'),
                'url' => $request->path(),
            ]);

            if ($timezone && $timezone !== config('app.timezone')) {
                config(['app.timezone' => $timezone]);
                date_default_timezone_set($timezone);
            }
        }

        return $next($request);
    }
}
