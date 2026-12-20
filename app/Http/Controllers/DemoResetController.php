<?php

namespace App\Http\Controllers;

use App\Jobs\ResetDemoDatabase;
use Illuminate\Http\Request;

/**
 * Web-accessible trigger for the shared demo database reset.
 *
 * Exists because shared cPanel hosting often has no CLI — the equivalent
 * `php artisan demo:reset` command can't be run there. Gated by the
 * `manage_platform_settings` permission (super_admin + platform_admin).
 *
 * Dispatches the reset to the queue (the same job the weekly schedule
 * runs). A queue worker must be running — on cPanel that's the cron
 * worker that also handles account provisioning.
 */
class DemoResetController
{
    public function reset(Request $request)
    {
        ResetDemoDatabase::dispatch();

        return redirect()->back()->with('success',
            'Demo database reset queued. It will run on the next queue worker cycle '
            . '(a few seconds if the worker is running; otherwise check the cron worker).');
    }
}
