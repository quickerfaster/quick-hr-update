<?php

namespace App\Listeners;

use App\Models\DatabasePool;
use App\Support\PlatformRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Syncs a user record to the tenant database when they are created or
 * their company assignment changes.
 *
 * This ensures authentication works after ResolveTenant switches the
 * default database connection. Without this, SessionGuard::retrieveById()
 * queries the tenant DB and finds no user → auth fails.
 *
 * Triggered by:
 *   - User creation (registration, invitation acceptance)
 *   - Company assignment changes
 *   - InvitationAccepted event
 *
 * The ProvisionAccount job already handles the initial admin user
 * replication. This listener handles subsequent users (invited employees,
 * manually created users, etc.).
 *
 * Platform staff roles (super_admin, platform_admin, billing_admin,
 * support_agent) are NEVER synced to tenant databases — they operate
 * above all clients and exist only in the main database.
 */
class SyncUserToTenantDatabase
{
    /**
     * Sync a user to their company's tenant database.
     *
     * @param  object  $user     The user model instance
     * @param  int     $companyId The company the user belongs to
     */
    public static function sync(object $user, int $companyId): void
    {
        // Platform staff never sync to tenant databases
        if (self::isPlatformStaff($user)) {
            return;
        }

        // Find the company's database name
        $company = \App\Modules\Hr\Models\Company::find($companyId);

        if (!$company || empty($company->database_name)) {
            Log::debug('SyncUserToTenant: No tenant database for company', [
                'user_id' => $user->id,
                'company_id' => $companyId,
            ]);
            return;
        }

        $databaseName = $company->database_name;

        // Configure the tenant connection.
        // Uses config() instead of env() for reliability in queued jobs
        // and to respect runtime configuration overrides.
        config(['database.connections.tenant_sync' => [
            'driver' => 'mysql',
            'host' => config('database.connections.mysql.host'),
            'port' => config('database.connections.mysql.port'),
            'database' => $databaseName,
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
        ]]);

        DB::purge('tenant_sync');

        try {
            // Upsert the user into the tenant database
            DB::connection('tenant_sync')->table('users')->updateOrInsert(
                ['id' => $user->id],
                [
                    'name' => $user->name,
                    'email' => $user->email,
                    'password' => $user->password,
                    'company_id' => $companyId,
                    'updated_at' => now(),
                    'created_at' => $user->created_at ?? now(),
                ]
            );

            Log::info('User synced to tenant database', [
                'user_id' => $user->id,
                'company_id' => $companyId,
                'database' => $databaseName,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to sync user to tenant database', [
                'user_id' => $user->id,
                'company_id' => $companyId,
                'database' => $databaseName,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Remove a user from a tenant database (e.g., when company assignment
     * changes or user is deleted).
     */
    public static function remove(object $user, int $companyId): void
    {
        if (self::isPlatformStaff($user)) {
            return;
        }

        $company = \App\Modules\Hr\Models\Company::find($companyId);

        if (!$company || empty($company->database_name)) {
            return;
        }

        config(['database.connections.tenant_sync' => [
            'driver' => 'mysql',
            'host' => config('database.connections.mysql.host'),
            'port' => config('database.connections.mysql.port'),
            'database' => $company->database_name,
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
        ]]);

        DB::purge('tenant_sync');

        try {
            DB::connection('tenant_sync')->table('users')->where('id', $user->id)->delete();

            Log::info('User removed from tenant database', [
                'user_id' => $user->id,
                'company_id' => $companyId,
                'database' => $company->database_name,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to remove user from tenant database', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Check if a user has any platform staff role.
     */
    protected static function isPlatformStaff(object $user): bool
    {
        return method_exists($user, 'hasAnyRole')
            && $user->hasAnyRole(PlatformRoles::ROLES);
    }
}
