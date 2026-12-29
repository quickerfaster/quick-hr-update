<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the database_pool table with pre-created tenant databases.
 *
 * Run after creating databases in cPanel/MySQL:
 *   CREATE DATABASE client_001;
 *   CREATE DATABASE client_002;
 *   ...
 *
 * Then seed:
 *   php artisan db:seed --class=DatabasePoolSeeder
 *
 * When TENANCY_DATABASE_PREFIX is configured (e.g. widelyh_), the seeded
 * names carry that prefix (widelyh_client_001, ...). Prefer the
 * /system/database-pool "Add to Pool" form on cPanel.
 */
class DatabasePoolSeeder extends Seeder
{
    public function run(): void
    {
        $prefix = \App\Models\DatabasePool::databasePrefix();

        $databases = [];
        for ($i = 1; $i <= 10; $i++) {
            $databases[] = $prefix . 'client_' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        }

        foreach ($databases as $db) {
            DB::table('database_pool')->insertOrIgnore([
                'database_name' => $db,
                'status' => 'available',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->command->info('Database pool seeded with ' . count($databases) . ' databases.');
    }
}
