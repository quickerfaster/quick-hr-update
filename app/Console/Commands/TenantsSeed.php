<?php

namespace App\Console\Commands;

use App\Models\DatabasePool;
use App\Support\TenantMigrator;
use Database\Seeders\TenantDefaultsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seed the defaults every tenant database needs after migrations:
 * module permission names, notification/email templates, and (optionally)
 * the HR role → permission assignments.
 *
 * Tenant provisioning creates roles but never seeded these, which caused:
 *   - 500 on /admin/access-control-management (missing `clock_in` permission)
 *   - missing notification/email templates
 *   - HR roles with no permissions
 *
 * Idempotent; safe to run on every deploy. Role permission assignment
 * (`--with-roles`) is opt-in because HrRoleSeeder uses syncPermissions(),
 * which would overwrite per-tenant customisations.
 *
 * Usage:
 *   php artisan tenants:seed
 *   php artisan tenants:seed --with-roles
 *   php artisan tenants:seed --database=quickerf_staging_client_001
 *   php artisan tenants:seed --available
 */
class TenantsSeed extends Command
{
    protected $signature = 'tenants:seed
                            {--database= : Seed a specific database only}
                            {--available : Include available (unassigned) databases}
                            {--with-roles : Also assign the HR role permissions (destructive sync)}';

    protected $aliases = ['tenants:seed-permissions'];

    protected $description = 'Seed permissions, notification templates and (optionally) role permissions into tenant databases';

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

        $withRoles = (bool) $this->option('with-roles');
        $originalDatabase = Config::get('database.connections.mysql.database');
        $failed = 0;

        $this->info("Seeding tenant defaults on {$databases->count()} database(s)..." . ($withRoles ? ' (with role permissions)' : ''));
        $this->newLine();

        foreach ($databases as $pool) {
            $dbName = $pool->database_name;
            $this->line("  <fg=cyan>{$dbName}</> ...");

            try {
                // Apply pending tenant migrations first (e.g. the
                // exports.company_id repair migration) so the schema is up to
                // date before seeding.
                TenantMigrator::migrate($dbName);

                // Switch the default connection to the tenant database so the
                // Spatie Permission / NotificationTemplate models write there.
                Config::set('database.connections.mysql.database', $dbName);
                DB::purge('mysql');
                DB::reconnect('mysql');

                app(PermissionRegistrar::class)->forgetCachedPermissions();
                TenantDefaultsSeeder::seed($withRoles);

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

        $this->info('Tenant defaults seeded successfully.');
        return self::SUCCESS;
    }
}
