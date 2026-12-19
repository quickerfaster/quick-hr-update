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
        $middleware->web(append: [
            \App\Http\Middleware\ResolveTenant::class,
            // qf.resolve-company-context moved to route groups (after auth)
            // so it can resolve the user's company via CompanyProvider.
            // It must run AFTER auth, not in global web.
            'qf.track-page-view',
            \App\Http\Middleware\ImpersonationBanner::class,
            \App\Http\Middleware\EnsureModuleDashboardAccess::class,
            \App\Modules\Hr\Http\Middleware\RedirectEssUsersFromAdminViews::class,
            \App\Modules\Attendance\Http\Middleware\SetUserTimezone::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
