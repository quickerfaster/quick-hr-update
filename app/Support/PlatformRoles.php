<?php

namespace App\Support;

/**
 * Platform staff roles that operate above all client databases.
 *
 * These roles exist ONLY in the main (central) database and must never
 * be synced to tenant databases. The UserTenantSyncObserver and
 * SyncUserToTenantDatabase listener skip users with any of these roles.
 */
class PlatformRoles
{
    /**
     * Role names that identify platform-level staff.
     */
    public const ROLES = [
        'super_admin',
        'platform_admin',
        'billing_admin',
        'support_agent',
    ];
}
