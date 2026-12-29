<?php

/**
 * Clears cached model/DataTable configs (ModelConfigRepository) from every
 * tenant database.
 *
 * Why this is needed: CACHE_STORE=database, and ResolveTenant switches the
 * default connection to the tenant DB on tenant subdomains — so the cache
 * (including ModelConfigRepository's 24h-cached Data/*.php configs) lives in
 * client_XXX.cache. `php artisan optimize:clear` in CLI only clears the
 * central DB cache. After changing a module's Data/*.php config, run:
 *
 *   php scripts/clear-tenant-model-config-cache.php
 *
 * (or visit /clear-cache on the tenant subdomain, which runs optimize:clear
 * with the tenant connection active).
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$main = config('database.connections.mysql');
$targets = [];

try {
    foreach (DB::connection('central')->table('companies')->whereNotNull('database_name')->pluck('database_name') as $db) {
        $targets[] = $db;
    }
} catch (\Throwable $e) {
    echo "Could not read companies: {$e->getMessage()}\n";
}

$targets[] = $main['database'];
if ($demo = config('tenancy.demo_database')) {
    $targets[] = $demo;
}

$targets = array_values(array_unique(array_filter($targets)));

foreach ($targets as $index => $dbName) {
    $conn = $main;
    $conn['database'] = $dbName;
    config(["database.connections.clear_cache_{$index}" => $conn]);

    try {
        $db = DB::connection("clear_cache_{$index}");

        if (! $db->getSchemaBuilder()->hasTable('cache')) {
            echo "{$dbName}: no cache table, skipped\n";
            continue;
        }

        $deleted = $db->table('cache')->where('key', 'like', '%model_config%')->delete();
        echo "{$dbName}: cleared {$deleted} cached model config row(s)\n";
    } catch (\Throwable $e) {
        echo "{$dbName}: {$e->getMessage()}\n";
    }
}
