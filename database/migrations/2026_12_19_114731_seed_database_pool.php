<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Idempotently seeds the database_pool table with 10 pre-created
 * tenant database names (local development only).
 *
 * Runs as part of `php artisan migrate` so no CLI access is needed.
 * Safe to run multiple times — uses insertOrIgnore.
 *
 * IMPORTANT: This migration only populates the database_pool TABLE.
 * The physical MySQL databases (client_001 through client_010) must
 * be created separately via cPanel's MySQL Databases interface or
 * by your hosting provider before provisioning will succeed.
 *
 * cPanel deployments set TENANCY_DATABASE_PREFIX (e.g. quickerf_): there
 * the pool databases are created in cPanel and registered through
 * /system/database-pool, so nothing is seeded here automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (trim((string) config('tenancy.database_prefix', '')) !== '') {
            return;
        }

        $databases = [
            'client_001', 'client_002', 'client_003', 'client_004',
            'client_005', 'client_006', 'client_007', 'client_008',
            'client_009', 'client_010',
        ];

        foreach ($databases as $db) {
            DB::table('database_pool')->insertOrIgnore([
                'database_name' => $db,
                'status' => 'available',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Intentionally empty — don't delete pool on rollback
    }
};
