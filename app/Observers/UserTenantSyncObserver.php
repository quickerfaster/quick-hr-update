<?php

namespace App\Observers;

use App\Listeners\SyncUserToTenantDatabase;
use App\Models\User;
use App\Support\PlatformRoles;
use Illuminate\Support\Facades\Log;

/**
 * Automatically syncs users to their company's tenant database when
 * they are created or when their company assignment changes.
 *
 * This is a safety net that catches manual user creation (admin panel,
 * API, etc.) that doesn't go through the invitation flow. The invitation
 * flow is handled explicitly in LinkInvitationToEmployee.
 *
 * Registered in AppServiceProvider::boot().
 */
class UserTenantSyncObserver
{
    /**
     * Handle the User "created" event.
     *
     * Syncs newly created users to their company's tenant database.
     * The ProvisionAccount job already handles the initial admin user,
     * but this catches users created through other paths (manual
     * creation, API, imports, etc.).
     */
    public function created(User $user): void
    {
        // Platform staff never sync to tenant databases
        if ($this->isPlatformStaff($user)) {
            return;
        }

        if (empty($user->company_id)) {
            return;
        }

        Log::debug('UserTenantSyncObserver: Syncing new user to tenant DB', [
            'user_id' => $user->id,
            'company_id' => $user->company_id,
        ]);

        SyncUserToTenantDatabase::sync($user, (int) $user->company_id);
    }

    /**
     * Handle the User "updated" event.
     *
     * When a user's company_id changes, sync to the new tenant database
     * and remove from the old one.
     */
    public function updated(User $user): void
    {
        if (!$user->wasChanged('company_id')) {
            return;
        }

        $oldCompanyId = $user->getOriginal('company_id');
        $newCompanyId = $user->company_id;

        Log::debug('UserTenantSyncObserver: Company assignment changed', [
            'user_id' => $user->id,
            'old_company_id' => $oldCompanyId,
            'new_company_id' => $newCompanyId,
        ]);

        // Remove from old tenant database
        if ($oldCompanyId) {
            SyncUserToTenantDatabase::remove($user, (int) $oldCompanyId);
        }

        // Sync to new tenant database
        if ($newCompanyId) {
            SyncUserToTenantDatabase::sync($user, (int) $newCompanyId);
        }
    }

    /**
     * Handle the User "deleted" event.
     *
     * Removes the user from the tenant database when they are deleted.
     */
    public function deleted(User $user): void
    {
        // Platform staff never sync to tenant databases
        if ($this->isPlatformStaff($user)) {
            return;
        }

        if (empty($user->company_id)) {
            return;
        }

        Log::debug('UserTenantSyncObserver: Removing deleted user from tenant DB', [
            'user_id' => $user->id,
            'company_id' => $user->company_id,
        ]);

        SyncUserToTenantDatabase::remove($user, (int) $user->company_id);
    }

    /**
     * Check if the user has any platform staff role.
     */
    protected function isPlatformStaff(User $user): bool
    {
        return $user->hasAnyRole(PlatformRoles::ROLES);
    }
}
