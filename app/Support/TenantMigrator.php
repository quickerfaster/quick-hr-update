<?php

namespace App\Support;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Runs the full migration set (core + library + all module migrations) against
 * a tenant database.
 *
 * Mirrors ProvisionAccount::runMigrations() so existing tenants can be migrated
 * on deploy (e.g. the exports.company_id repair migration) without
 * re-provisioning them.
 */
class TenantMigrator
{
    public static function migrate(string $databaseName): void
    {
        $previousConnection = Config::get('database.connections.client');

        config(['database.connections.client' => [
            'driver' => 'mysql',
            'host' => config('database.connections.mysql.host'),
            'port' => config('database.connections.mysql.port'),
            'database' => $databaseName,
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
        ]]);

        DB::purge('client');

        try {
            /** @var \Illuminate\Database\Migrations\Migrator $migrator */
            $migrator = app('migrator');

            $paths = array_merge(
                $migrator->paths(),
                [database_path('migrations')]
            );

            $migrator->usingConnection('client', function () use ($migrator, $paths) {
                $repository = $migrator->getRepository();

                if (! $repository->repositoryExists()) {
                    $repository->createRepository();
                }

                $migrator->run($paths);
            });
        } finally {
            if ($previousConnection !== null) {
                config(['database.connections.client' => $previousConnection]);
            }

            DB::purge('client');
        }
    }
}
