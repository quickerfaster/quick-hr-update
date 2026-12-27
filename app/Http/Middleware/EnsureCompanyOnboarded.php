<?php

namespace App\Http\Middleware;

use App\Modules\Hr\Models\Company;
use App\Services\Onboarding\CompanyOnboardingChecklist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First-login onboarding gate.
 *
 * A newly provisioned tenant admin (company_admin) whose company has not yet
 * completed first-run setup is sent to the admin dashboard, where the
 * persistent, resumable "Getting Started" checklist is shown. The gate
 * considers the checklist:
 *   - once every task is completed or skipped, the company is marked onboarded;
 *   - once the admin has started the checklist (or opened the guided wizard
 *     at /getting-started), they can navigate freely — the dashboard
 *     checklist keeps tracking progress/resume until setup is complete.
 *
 * Deliberately conservative:
 *   - only authenticated users,
 *   - only full-page GET navigations (never Livewire/AJAX/JSON),
 *   - never the dashboard, onboarding flow, auth screens, or invitation-accept
 *     flow (avoids redirect loops),
 *   - never the shared demo sandbox,
 *   - only the tenant admin role (platform staff are never gated).
 */
class EnsureCompanyOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user
            || ! $request->isMethod('GET')
            || $request->expectsJson()
            || $request->hasHeader('X-Livewire')) {
            return $next($request);
        }

        // Never gate the dashboard (it hosts the checklist), the guided
        // onboarding flow itself, auth screens, or the invitation-accept flow
        // (an authenticated admin may open an invitation link to test it).
        if ($request->routeIs('admin.dashboard', 'onboarding.client', 'logout', 'login', 'invitations.accept')
            || $request->is('admin/dashboard', 'getting-started*', 'login', 'logout', 'register', 'forgot-password*', 'reset-password*', 'invitations/accept*')) {
            return $next($request);
        }

        // The shared demo sandbox is never onboarded.
        if ($this->isSharedDemo($request)) {
            return $next($request);
        }

        // Only tenant admins are gated; platform staff (super_admin) are not.
        if (! method_exists($user, 'hasRole') || ! $user->hasRole('company_admin')) {
            return $next($request);
        }

        $company = $this->resolveCompany($user);

        if (! $company || ! $company->needsOnboarding()) {
            return $next($request);
        }

        $checklist = CompanyOnboardingChecklist::forCompany($company);

        // Every task completed or skipped → the tenant is set up.
        if ($checklist && $checklist->isResolved()) {
            $company->markOnboardingComplete();

            return $next($request);
        }

        // Once the checklist has been started (e.g. the admin has seen the
        // dashboard or opened the guided wizard), let them navigate freely.
        if ($checklist && $checklist->hasStarted()) {
            return $next($request);
        }

        // First landing: route to the dashboard, where the persistent
        // Getting Started checklist is visible.
        return redirect()->route('admin.dashboard');
    }

    /**
     * Whether the request is for the shared demo subdomain.
     */
    protected function isSharedDemo(Request $request): bool
    {
        $demo = config('tenancy.demo_subdomain');

        if (! $demo) {
            return false;
        }

        // Match the first host label so this works for any base domain
        // (e.g. demo.widelyhr.test AND demo.hr-consuming-app.test).
        $label = explode('.', $request->getHost())[0] ?? null;

        return $label === $demo;
    }

    /**
     * Resolve the tenant's primary company from the CENTRAL database.
     *
     * The company registry lives in the main database (ProvisionAccount creates
     * the company there), so we must not rely on the request's tenant
     * connection, which may not contain the company row.
     */
    protected function resolveCompany($user): ?Company
    {
        if (empty($user->company_id)) {
            return null;
        }

        return Company::on('central')->find($user->company_id);
    }
}
