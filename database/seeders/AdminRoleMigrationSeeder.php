<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Migrates existing 'admin' users to 'company_admin' and removes the
 * deprecated 'admin' role.
 *
 * Run after the library RoleSeeder to ensure company_admin exists.
 */
class AdminRoleMigrationSeeder extends Seeder
{
    public function run(): void
    {
        $adminRole = Role::findByName('admin', 'web');

        if (!$adminRole) {
            $this->command?->info('admin role not found — nothing to migrate.');
            return;
        }

        $adminUsers = User::role('admin')->get();

        foreach ($adminUsers as $user) {
            $user->removeRole('admin');
            $user->assignRole('company_admin');
        }

        $count = $adminUsers->count();
        $this->command?->info("Migrated {$count} admin user(s) to company_admin.");

        // Delete the deprecated admin role
        $adminRole->delete();
        $this->command?->info('admin role deleted.');
    }
}
