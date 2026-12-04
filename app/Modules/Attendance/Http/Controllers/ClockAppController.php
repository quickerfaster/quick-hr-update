<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ClockAppController extends Controller
{
    /**
     * Return company clock-in policies for the personal phone app.
     *
     * GET /api/clock-app/config
     */
    public function config(Request $request)
    {
        // In production, these would come from company settings.
        // For now, return sensible defaults.
        return response()->json([
            'gps_required'            => true,
            'geofence_enabled'        => false,
            'geofence_radius_meters'  => 100,
            'allowed_clock_methods'   => ['face', 'pin'],
            'clock_window_minutes'    => 30,
            'min_app_version'         => '1.0.0',
            'break_tracking_enabled'  => false,
            'photo_capture_enabled'   => false,
            'session_timeout_hours'   => 12,
        ]);
    }
}
