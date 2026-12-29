<?php

namespace App\Http\Middleware;

use App\Support\TenantHost;
use App\Support\UserHome;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the marketing site on the central domain.
 *
 * Every subdomain points at the same Laravel document root, so without this
 * middleware tenant hosts serve the central landing page at "/". On a tenant
 * (or shared demo) subdomain:
 *
 *   - GET /                → guests to /login; authenticated users to their
 *                            role home (/admin/dashboard, /hr/my-portal, ...)
 *   - GET /signup, /demo   → guests to the central-domain equivalent;
 *                            authenticated users to their role home
 *
 * Everything else (auth screens, module routes, Livewire/AJAX requests) passes
 * through untouched. ResolveTenant tags tenant/demo hosts on the request
 * (`tenancy.host_type`); central hosts and local dev hostnames are left alone.
 */
class RedirectTenantHome
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET')
            || $request->expectsJson()
            || $request->hasHeader('X-Livewire')) {
            return $next($request);
        }

        $hostType = $request->attributes->get('tenancy.host_type');

        if (! in_array($hostType, ['tenant', 'demo'], true)) {
            return $next($request);
        }

        $user = $request->user();

        // Root of a tenant/demo host → login (guest) or role home.
        if ($request->is('/')) {
            return $user
                ? redirect(UserHome::path($user))
                : redirect('/login');
        }

        // Marketing-only pages live on the central domain.
        if ($request->is('signup', 'signup/*', 'demo', 'demo/*')) {
            return $user
                ? redirect(UserHome::path($user))
                : redirect()->away(TenantHost::centralUrl($request->path()));
        }

        return $next($request);
    }
}
