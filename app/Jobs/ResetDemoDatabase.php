<?php

namespace App\Jobs;

use Database\Seeders\DemoDataSeeder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Resets the shared demo database (client_demo) to a clean, pre-seeded
 * state. Scheduled weekly (see routes/console.php).
 *
 * Steps:
 *   1. Drop all tables in the demo database
 *   2. Re-run all migrations (same discovery approach as ProvisionAccount)
 *   3. Re-seed realistic demo data via DemoDataSeeder
 *
 * The demo database is a permanent fixture — it is NOT in the
 * database_pool table, so a signup can never consume it.
 */
class ResetDemoDatabase implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(): void
    {
        $database = config('tenancy.demo_database', 'client_demo');

        // Demo disabled for this deployment (e.g. staging with no demo DB):
        // never fall back to a default database name that might exist.
        if (! config('tenancy.demo_subdomain') || ! $database) {
            Log::info('Demo reset skipped — demo environment is disabled for this deployment');

            return;
        }

        Log::info('Resetting demo database', ['database' => $database]);

        // 0. Ensure the physical database exists (idempotent).
        //    On cPanel the MySQL user may lack CREATE DATABASE privilege —
        //    in that case the admin creates client_demo once in cPanel,
        //    exactly like the pool databases.
        $this->ensureDatabaseExists($database);

        $this->configureClientConnection($database);

        // 1. Drop all tables (fresh slate)
        Schema::connection('client')->dropAllTables();

        // 2. Re-run migrations on the demo database
        $this->runMigrations();

        // 3. Re-seed demo data
        (new DemoDataSeeder())->run();

        Log::info('Demo database reset complete', ['database' => $database]);
    }

    /**
     * Create the demo database if it does not exist.
     *
     * On cPanel the MySQL user usually lacks the CREATE DATABASE privilege,
     * so a failure here is logged and ignored — the admin creates the demo
     * database once in cPanel and the reset continues against it.
     */
    protected function ensureDatabaseExists(string $database): void
    {
        try {
            DB::statement(
                "CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
            );
        } catch (\Throwable $e) {
            Log::warning('Could not ensure demo database exists (continuing — it may already exist)', [
                'database' => $database,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Point the 'client' connection at the demo database.
     */
    protected function configureClientConnection(string $database): void
    {
        config(['database.connections.client' => [
            'driver' => 'mysql',
            'host' => config('database.connections.mysql.host'),
            'port' => config('database.connections.mysql.port'),
            'database' => $database,
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
        ]]);

        DB::purge('client');
    }

    /**
     * Run all registered migrations on the demo database.
     *
     * Mirrors ProvisionAccount::runMigrations() — uses the Migrator
     * directly so ALL registered migration paths (core + modules) are
     * discovered and run on the client connection.
     */
    protected function runMigrations(): void
    {
        /** @var \Illuminate\Database\Migrations\Migrator $migrator */
        $migrator = app('migrator');

        $paths = array_merge(
            $migrator->paths(),
            [database_path('migrations')],
        );

        $migrator->usingConnection('client', function () use ($migrator, $paths) {
            $repository = $migrator->getRepository();
            if (!$repository->repositoryExists()) {
                $repository->createRepository();
            }

            $migrator->run($paths);
        });

        Log::info('Demo database migrations completed', [
            'paths_count' => count($paths),
        ]);
    }
}
