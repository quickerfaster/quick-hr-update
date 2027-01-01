<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use QuickerFaster\UILibrary\Core\Admin\Database\Seeders\AccessControlPermissionSeeder;
use QuickerFaster\UILibrary\Core\Admin\Database\Seeders\RoleSeeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Safe, idempotent seeder for the CENTRAL (platform) database on cPanel.
 *
 * Unlike DatabaseSeeder this never creates default local accounts, never
 * runs module demo/test data seeders, and only ensures:
 *   - access-control permission names (AccessControlPermissionSeeder),
 *   - core + platform roles and their permissions (RoleSeeder),
 *   - one platform super_admin account whose credentials come from env:
 *       PRODUCTION_ADMIN_NAME / PRODUCTION_ADMIN_EMAIL / PRODUCTION_ADMIN_PASSWORD
 *
 * Run by .cpanel.yml after migrations:
 *   php artisan db:seed --class=ProductionSeeder --force
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        // Seed model permission names first so the super_admin role (created
        // below) receives the full permission set.
        $this->call(AccessControlPermissionSeeder::class);
        $this->call(RoleSeeder::class);

        // Seed notification/email message templates (library built-ins +
        // discovered + per-module template seeders). Without this the central
        // database has no templates, so template-driven notifications fail.
        $this->call(\Database\Seeders\TenantDefaultsSeeder::class);

        $email = trim((string) env('PRODUCTION_ADMIN_EMAIL', env('SUPER_ADMIN_EMAIL', '')));
        $password = (string) env('PRODUCTION_ADMIN_PASSWORD', env('SUPER_ADMIN_PASSWORD', ''));
        $name = trim((string) env('PRODUCTION_ADMIN_NAME', 'Super Admin'));

        if ($email === '' || $password === '') {
            $this->command?->warn(
                'ProductionSeeder: PRODUCTION_ADMIN_EMAIL / PRODUCTION_ADMIN_PASSWORD not set — skipping super_admin account creation.'
            );

            return;
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name !== '' ? $name : 'Super Admin',
                'password' => Hash::make($password),
            ]
        );

        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if (! $user->hasRole('super_admin')) {
            $user->assignRole('super_admin');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info("ProductionSeeder: super_admin account ready ({$email}).");
    }
}
