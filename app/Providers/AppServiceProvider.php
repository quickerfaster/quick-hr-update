<?php

namespace App\Providers;

use App\Models\User;
use App\Observers\UserTenantSyncObserver;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use QuickerFaster\UILibrary\Services\AccessControl\AuthorizationService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \QuickerFaster\UILibrary\Contracts\Notifications\TemplateVariableRegistry::class,
            \App\Services\NotificationVariableRegistry::class
        );

        // Prefix all library uploads with tenant/company/employee paths.
        config([
            'ui-library.storage.path_resolver' => \App\Support\TenantStoragePathResolver::class,
        ]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerAdminGateBypass();
        $this->registerEmployeeOwnershipResolver();
        $this->registerUserTenantSyncObserver();
        $this->registerDefaultCompanyFallback();
    }

    /**
     * Safety net for tenant-scoped models: when a record is created without a
     * company_id (e.g. a DataTable form in "All Companies" mode where the
     * Company selector is hidden), fall back to the authenticated user's
     * company and then the session's current company. Prevents NOT NULL
     * failures on tables like loan_types, company_policies, etc.
     */
    protected function registerDefaultCompanyFallback(): void
    {
        \Illuminate\Database\Eloquent\Model::creating(function ($model) {
            if (! in_array(
                \QuickerFaster\UILibrary\Traits\HasCompanyScope::class,
                class_uses_recursive($model),
                true
            )) {
                return;
            }

            if (! empty($model->company_id)) {
                return;
            }

            $companyId = auth()->user()?->company_id
                ?: (int) session(config('ui-library.tenancy.session_key', 'current_company_id'), 0);

            if ($companyId) {
                $model->company_id = (int) $companyId;
            }
        });
    }

    /**
     * Register a Gate::before callback that grants all permissions to
     * admin roles (super_admin, admin, company_admin).
     *
     * This ensures that Laravel's native `can:` middleware and Gate
     * checks respect the same admin bypass used by AuthorizationService
     * throughout the rest of the system. Without this, admin roles
     * would get 403 errors on routes protected by `can:permission`
     * middleware because those permissions aren't explicitly assigned
     * to admin roles in the database.
     */
    protected function registerAdminGateBypass(): void
    {
        Gate::before(function ($user, $ability) {
            if (AuthorizationService::isBypassAllowed($user)) {
                return true;
            }

            return null; // fall through to normal permission checks
        });
    }

    /**
     * Register the callback that resolves a User to their Employee ID.
     *
     * This enables the record-ownership bypass in AuthorizationService::authorizeView(),
     * allowing ESS (Employee Self-Service) users to view their own records
     * (leave requests, payslips, attendance, etc.) without needing the
     * `view_{resource}` Spatie permission.
     */

    /**
     * Register the UserTenantSyncObserver to automatically sync users
     * to their company's tenant database on create/update/delete.
     *
     * This is a safety net for user creation paths that don't go through
     * the invitation flow (manual creation, API, imports). The invitation
     * flow is handled explicitly in LinkInvitationToEmployee.
     */
    protected function registerUserTenantSyncObserver(): void
    {
        User::observe(UserTenantSyncObserver::class);
    }
    protected function registerEmployeeOwnershipResolver(): void
    {
        AuthorizationService::$resolveUserSubjectId = function (\Illuminate\Contracts\Auth\Authenticatable $user): ?int {
            $employeeId = \App\Modules\Hr\Models\Employee::where('user_id', $user->id)->value('id');

            return $employeeId ? (int) $employeeId : null;
        };
    }
}
