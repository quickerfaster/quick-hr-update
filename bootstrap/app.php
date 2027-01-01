<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API routes (clock app, kiosk, device ingestion) are token-authenticated
        // and called by native apps / hardware that cannot supply a CSRF token.
        // They are registered under the `web` group (module Routes/web.php), so
        // exclude them from CSRF verification — otherwise POST /api/auth/login
        // from the clock app fails with 419 "CSRF token mismatch".
        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);

        // ResolveTenant MUST run BEFORE StartSession (i.e. prepended to the
        // web group, not appended). It switches the default DB connection to
        // the tenant database. If it runs after StartSession, the session is
        // read from the central DB but saved to the tenant DB (the connection
        // is switched mid-request), so the session/CSRF token is lost between
        // the login GET and POST → HTTP 419 "Page Expired".
        $middleware->prependToGroup('web', \App\Http\Middleware\ResolveTenant::class);

        $middleware->web(append: [
            // qf.resolve-company-context moved to route groups (after auth)
            // so it can resolve the user's company via CompanyProvider.
            // It must run AFTER auth, not in global web.
            'qf.track-page-view',
            \App\Http\Middleware\ImpersonationBanner::class,
            \App\Http\Middleware\EnsureModuleDashboardAccess::class,
            \App\Modules\Hr\Http\Middleware\RedirectEssUsersFromAdminViews::class,
            \App\Modules\Attendance\Http\Middleware\SetUserTimezone::class,
            // First-login onboarding gate: redirects a new tenant admin to the
            // client onboarding flow until their company setup is complete.
            \App\Http\Middleware\EnsureCompanyOnboarded::class,
            // Tenant subdomains must not serve the central marketing site:
            // GET / → /login (guest) or role home (authenticated).
            \App\Http\Middleware\RedirectTenantHome::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
