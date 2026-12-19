<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use App\Models\User;

/**
 * Idempotently seeds platform staff roles and permissions.
 *
 * Runs as part of `php artisan migrate` so no CLI access is needed
 * on staging/production. Safe to run multiple times (idempotent).
 *
 * Also migrates any existing 'admin' users to 'company_admin' and
 * deletes the deprecated 'admin' role.
 */
return new class extends Migration
{
    /**
     * Run the migration.
     */
    public function up(): void
    {
        // Reset cached roles/permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // ── 1. Seed platform permissions ──────────────────────────
        $platformPermissions = [
            'manage_signup_requests',
            'manage_demo_requests',
            'manage_plans',
            'manage_subscriptions',
            'manage_invoices',
            'manage_client_accounts',
            'manage_devices',
            'manage_platform_settings',
            'manage_database_pool',
            'view_platform_analytics',
            'initiate_refunds',
            'approve_refunds',
            'view_signup_requests',
            'view_demo_requests',
            'view_subscriptions',
            'view_client_accounts',
        ];

        foreach ($platformPermissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        // ── 2. Create/update platform staff roles ─────────────────
        $platformAdmin = Role::firstOrCreate(['name' => 'platform_admin', 'guard_name' => 'web']);
        $platformAdmin->syncPermissions([
            'manage_signup_requests',
            'manage_demo_requests',
            'manage_plans',
            'manage_subscriptions',
            'manage_invoices',
            'manage_client_accounts',
            'manage_devices',
            'view_platform_analytics',
            'initiate_refunds',
        ]);

        $billingAdmin = Role::firstOrCreate(['name' => 'billing_admin', 'guard_name' => 'web']);
        $billingAdmin->syncPermissions([
            'manage_subscriptions',
            'manage_invoices',
            'initiate_refunds',
            'view_platform_analytics',
        ]);

        $supportAgent = Role::firstOrCreate(['name' => 'support_agent', 'guard_name' => 'web']);
        $supportAgent->syncPermissions([
            'view_signup_requests',
            'view_demo_requests',
            'view_subscriptions',
            'view_client_accounts',
            'view_platform_analytics',
        ]);

        // ── 3. Ensure super_admin has all permissions ─────────────
        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $superAdmin->givePermissionTo(Permission::all());

        // ── 4. Migrate admin users to company_admin (defensive) ─────
        // The admin role may not exist (already deleted in main DB,
        // never created in tenant DB). Use firstOrCreate instead of
        // findByName to avoid throwing an exception.
        $adminRole = Role::where('name', 'admin')->where('guard_name', 'web')->first();

        if ($adminRole) {
            $adminUsers = User::role('admin')->get();

            foreach ($adminUsers as $user) {
                $user->removeRole('admin');
                $user->assignRole('company_admin');
            }

            $adminRole->delete();
        }
    }

    /**
     * Reverse the migration (no-op — we don't drop roles/permissions).
     */
    public function down(): void
    {
        // Intentionally empty — roles/permissions are not removed on rollback
    }
};
