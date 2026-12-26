<?php

namespace App\Http\Middleware;

use App\Modules\Hr\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First-login onboarding gate.
 *
 * A newly provisioned tenant admin (company_admin) whose company has not yet
 * completed first-run setup is redirected to the client onboarding flow
 * (/getting-started) instead of landing on the admin dashboard.
 *
 * Deliberately conservative:
 *   - only authenticated users,
 *   - only full-page GET navigations (never Livewire/AJAX/JSON),
 *   - never the onboarding flow itself (avoids a redirect loop),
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

        // Never gate the onboarding flow itself, auth screens, or the
        // invitation-accept flow (an authenticated admin may open an
        // invitation link to test it).
        if ($request->routeIs('onboarding.client', 'logout', 'login', 'invitations.accept')
            || $request->is('getting-started*', 'login', 'logout', 'register', 'forgot-password*', 'reset-password*', 'invitations/accept*')) {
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

        if ($company && $company->needsOnboarding()) {
            return redirect()->route('onboarding.client');
        }

        return $next($request);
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
