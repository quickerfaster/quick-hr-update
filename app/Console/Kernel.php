<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('leave:accrue')->monthlyOn(1, '01:00');
        $schedule->command('policies:send-reminders')->dailyAt('08:00');

        // Roll over recurring holidays to the next year on December 1st
        $schedule->command('holiday:rollover')->yearlyOn(12, 1, '00:00');

        // Check database pool levels daily at 9 AM — alerts if < 5 available
        $schedule->job(new \App\Jobs\CheckDatabasePool)->dailyAt('09:00');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
