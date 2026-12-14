<?php

namespace App\Console\Commands;

use App\Models\DatabasePool;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Run an Artisan command across all tenant databases.
 *
 * Usage:
 *   php artisan tenants:run migrate --force
 *   php artisan tenants:run cache:clear
 *   php artisan tenants:run --database=client_001 migrate --force
 *
 * This is the equivalent of Stancl's `tenants:run` command, using
 * the DatabasePool model to discover tenant databases.
 */
class TenantsRun extends Command
{
    protected $signature = 'tenants:run
                            {command : The Artisan command to run (e.g., migrate, cache:clear)}
                            {--database= : Run on a specific database only}
                            {--available : Run on available (unassigned) databases}
                            {--dry-run : Show what would be executed without running}';

    protected $description = 'Run an Artisan command across all tenant databases';

    public function handle(): int
    {
        $command = $this->argument('command');
        $specificDb = $this->option('database');
        $includeAvailable = $this->option('available');
        $dryRun = $this->option('dry-run');

        // Build the query
        $query = DatabasePool::query();

        if ($specificDb) {
            $query->where('database_name', $specificDb);
        } elseif (!$includeAvailable) {
            // Default: only run on assigned databases
            $query->where('status', 'assigned');
        }

        $databases = $query->get();

        if ($databases->isEmpty()) {
            $this->warn('No tenant databases found.');
            return self::SUCCESS;
        }

        $this->info("Running '{$command}' on {$databases->count()} tenant database(s)...");
        $this->newLine();

        $originalDatabase = Config::get('database.connections.mysql.database');
        $failed = 0;

        foreach ($databases as $pool) {
            $dbName = $pool->database_name;
            $label = $dbName . ($pool->status === 'available' ? ' (available)' : '');

            if ($dryRun) {
                $this->line("  <fg=gray>[DRY RUN]</> {$label}: php artisan {$command}");
                continue;
            }

            $this->line("  <fg=cyan>{$label}</> ...");

            try {
                // Switch to tenant database
                Config::set('database.connections.mysql.database', $dbName);
                DB::purge('mysql');
                DB::reconnect('mysql');

                // Run the command
                $exitCode = Artisan::call($command, [], $this->getOutput());

                if ($exitCode === 0) {
                    $this->line("  <fg=green>✓</> {$label}");
                } else {
                    $this->line("  <fg=yellow>⚠</> {$label} (exit code: {$exitCode})");
                    $failed++;
                }
            } catch (\Exception $e) {
                $this->error("  ✗ {$label}: " . $e->getMessage());
                $failed++;
            }
        }

        // Restore original database
        Config::set('database.connections.mysql.database', $originalDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $this->newLine();

        if ($failed > 0) {
            $this->warn("{$failed} database(s) had errors.");
            return self::FAILURE;
        }

        $this->info('All tenant commands completed successfully.');
        return self::SUCCESS;
    }
}
