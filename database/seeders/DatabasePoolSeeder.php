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
 */
class DatabasePoolSeeder extends Seeder
{
    public function run(): void
    {
        $databases = [
            'client_001',
            'client_002',
            'client_003',
            'client_004',
            'client_005',
            'client_006',
            'client_007',
            'client_008',
            'client_009',
            'client_010',
        ];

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
