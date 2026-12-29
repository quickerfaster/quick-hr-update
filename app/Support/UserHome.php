<?php

namespace App\Support;

/**
 * Role-based landing path for an authenticated user.
 *
 * Mirrors the login redirect map in FortifyServiceProvider::adminLanding() so
 * tenant-host redirects land each user on the right home.
 */
class UserHome
{
    public static function path($user): string
    {
        if (! $user || ! method_exists($user, 'hasRole')) {
            return '/login';
        }

        // ESS employees → My Portal
        if ($user->hasRole('employee') && ! $user->hasAnyRole(['super_admin', 'company_admin'])) {
            return '/hr/my-portal';
        }

        // Admins → Admin dashboard
        if ($user->hasAnyRole(['super_admin', 'company_admin'])) {
            return '/admin/dashboard';
        }

        // Payroll officers → Payroll dashboard (only when the module is enabled)
        if ($user->hasRole('payroll_officer') && config('ui-library.modules.payroll.enabled', false)) {
            return '/payroll/dashboard';
        }

        // HR managers → HR dashboard
        if ($user->hasRole('hr_manager')) {
            return '/hr/dashboard';
        }

        return '/hr/my-portal';
    }
}
