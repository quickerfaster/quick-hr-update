<?php

namespace App\Console\Commands;

use App\Jobs\ResetDemoDatabase;
use Illuminate\Console\Command;

/**
 * Reset the shared demo database (client_demo) on demand.
 *
 * The same reset also runs weekly via the scheduler (routes/console.php).
 * Use this to freshen the demo just before a prospect call without waiting
 * for the scheduled run.
 *
 *   php artisan demo:reset            # queue the reset (needs a worker)
 *   php artisan demo:reset --sync     # run it now, in the foreground
 */
class ResetDemoCommand extends Command
{
    protected $signature = 'demo:reset {--sync : Run synchronously instead of queueing}';

    protected $description = 'Reset the shared demo database (client_demo) to a clean, seeded state';

    public function handle(): int
    {
        $database = config('tenancy.demo_database', 'client_demo');
        $this->info("Resetting demo database [{$database}]...");

        if ($this->option('sync')) {
            (new ResetDemoDatabase())->handle();
            $this->info('Demo database reset complete.');

            return self::SUCCESS;
        }

        ResetDemoDatabase::dispatch();
        $this->info('Demo reset queued. Ensure a queue worker is running.');

        return self::SUCCESS;
    }
}
