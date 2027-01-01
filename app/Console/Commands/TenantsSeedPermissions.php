<?php

namespace App\Console\Commands;

use App\Models\DatabasePool;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use QuickerFaster\UILibrary\Services\AccessControl\AccessControlPermissionService;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seed module permission names into tenant databases.
 *
 * Tenant provisioning creates roles but never seeds the module permission
 * names — including the per-module `extra` permissions such as `clock_in`
 * (Attendance) and `recalculate_attendance`. The AccessControlManager UI
 * calls Role::hasPermissionTo() for every configured permission, which throws
 * Spatie\Permission\Exceptions\PermissionDoesNotExist when the permission row
 * is missing, producing a 500 on /admin/access-control-management.
 *
 * This command seeds the full permission set into every assigned tenant
 * database (idempotent — uses firstOrCreate under the hood).
 *
 * Usage:
 *   php artisan tenants:seed-permissions
 *   php artisan tenants:seed-permissions --database=quickerf_staging_client_001
 *   php artisan tenants:seed-permissions --available
 */
class TenantsSeedPermissions extends Command
{
    protected $signature = 'tenants:seed-permissions
                            {--database= : Seed a specific database only}
                            {--available : Include available (unassigned) databases}';

    protected $description = 'Seed module permission names into tenant databases';

    public function handle(): int
    {
        $query = DatabasePool::query();

        if ($specific = $this->option('database')) {
            $query->where('database_name', $specific);
        } elseif (! $this->option('available')) {
            // Default: only assigned (live) tenant databases.
            $query->where('status', 'assigned');
        }

        $databases = $query->get();

        if ($databases->isEmpty()) {
            $this->warn('No tenant databases found.');
            return self::SUCCESS;
        }

        $originalDatabase = Config::get('database.connections.mysql.database');
        $failed = 0;

        $this->info("Seeding permissions on {$databases->count()} tenant database(s)...");
        $this->newLine();

        foreach ($databases as $pool) {
            $dbName = $pool->database_name;
            $this->line("  <fg=cyan>{$dbName}</> ...");

            try {
                // Switch the default connection to the tenant database so the
                // Spatie Permission model writes there.
                Config::set('database.connections.mysql.database', $dbName);
                DB::purge('mysql');
                DB::reconnect('mysql');

                app(PermissionRegistrar::class)->forgetCachedPermissions();
                AccessControlPermissionService::seedPermissionNames();

                $this->line("  <fg=green>✓</> {$dbName}");
            } catch (\Throwable $e) {
                $this->error("  ✗ {$dbName}: " . $e->getMessage());
                $failed++;
            }
        }

        // Restore the central connection.
        Config::set('database.connections.mysql.database', $originalDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->newLine();

        if ($failed > 0) {
            $this->warn("{$failed} database(s) failed.");
            return self::FAILURE;
        }

        $this->info('Tenant permissions seeded successfully.');
        return self::SUCCESS;
    }
}
