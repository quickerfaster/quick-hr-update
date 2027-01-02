<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the impersonation (Login-as) flow.
 *
 * Structure/content checks only — no Laravel boot.
 */
class ImpersonationTest extends TestCase
{
    #[Test]
    public function tenant_url_is_built_from_the_configured_app_domain()
    {
        $controller = $this->read('app/Http/Controllers/ImpersonationController.php');

        // Must use TENANCY_APP_DOMAIN so staging (staging.widelyhr.com) and
        // production (widelyhr.com) both resolve to the correct tenant host.
        $this->assertStringContainsString("config('tenancy.app_domain')", $controller);
        $this->assertStringContainsString('$company->subdomain}.{$appDomain}/impersonation/{$token}', $controller);
    }

    #[Test]
    public function tenant_url_does_not_derive_the_root_domain_from_app_url()
    {
        $controller = $this->read('app/Http/Controllers/ImpersonationController.php');

        // The old bug: taking the last two labels of APP_URL turned
        // staging.widelyhr.com into widelyhr.com (the production tenant host).
        $this->assertStringNotContainsString('array_slice($parts, -2)', $controller);
    }

    #[Test]
    public function impersonation_start_route_is_post_only()
    {
        $routes = $this->read('routes/web.php');

        $this->assertStringContainsString("Route::post('/system/impersonate/{userId}'", $routes);
        $this->assertStringNotContainsString("Route::get('/system/impersonate/{userId}'", $routes);
    }

    #[Test]
    public function impersonation_banner_is_rendered_by_the_layout()
    {
        // The library layout includes the banner in both content modes
        // (horizontal + sidebar), inside <main> so it does not cover the nav.
        $layout = $this->readLibrary('src/Resources/views/components/layouts/navigation-layout.blade.php');
        $this->assertStringContainsString("@includeIf('components.impersonation-banner')", $layout);

        // The banner must not be sticky (it would cover the fixed top nav).
        $banner = $this->read('resources/views/components/impersonation-banner.blade.php');
        $this->assertStringNotContainsString('position: sticky', $banner);

        // The middleware shares the view variables the banner reads.
        $middleware = $this->read('app/Http/Middleware/ImpersonationBanner.php');
        $this->assertStringContainsString("view()->share('impersonation_active', true)", $middleware);
    }

    #[Test]
    public function impersonation_session_uses_the_central_connection()
    {
        // Created on the central domain, validated on the tenant subdomain
        // (where ResolveTenant switches the default connection) — the model
        // must pin the central connection or findValidToken() 403s.
        $model = $this->read('app/Models/ImpersonationSession.php');
        $this->assertStringContainsString("protected \$connection = 'central';", $model);
    }

    #[Test]
    public function accounts_view_overrides_the_library_placeholder()
    {
        // The library's System catch-all is registered before the app's web
        // routes, so /system/accounts resolves qf-core::system.accounts. The
        // app overrides that view.
        $this->assertFileExists($this->basePath() . '/resources/views/vendor/qf-core/system/accounts.blade.php');
        $this->assertFileExists($this->basePath() . '/resources/views/system/accounts.blade.php');

        $override = $this->read('resources/views/vendor/qf-core/system/accounts.blade.php');
        $this->assertStringContainsString("@include('system.accounts')", $override);

        // The view is self-sufficient: the catch-all only passes $id.
        $view = $this->read('resources/views/system/accounts.blade.php');
        $this->assertStringContainsString('$users = $users ??', $view);
    }

    #[Test]
    public function accounts_page_lists_clients_with_login_as_actions()
    {
        $routes = $this->read('routes/web.php');
        $this->assertStringContainsString("Route::get('/system/accounts'", $routes);
        $this->assertStringContainsString("'accounts'", $routes);

        $controller = $this->read('app/Http/Controllers/ImpersonationController.php');
        $this->assertStringContainsString('public function accounts(Request $request)', $controller);
        $this->assertStringContainsString('PlatformRoles::ROLES', $controller);

        $view = $this->read('resources/views/system/accounts.blade.php');
        $this->assertStringContainsString('/system/impersonate/', $view);
        $this->assertStringContainsString('@csrf', $view);
    }

    #[Test]
    public function only_platform_roles_may_impersonate_and_never_platform_staff()
    {
        $controller = $this->read('app/Http/Controllers/ImpersonationController.php');

        $this->assertStringContainsString("['super_admin', 'platform_admin', 'support_agent']", $controller);
        $this->assertStringContainsString('PlatformRoles::ROLES', $controller);
    }

    private function readLibrary(string $relativePath): string
    {
        $path = dirname($this->basePath(), 1) . '/ui-library/' . $relativePath;
        $this->assertFileExists($path);

        return file_get_contents($path);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function read(string $relativePath): string
    {
        $path = $this->basePath() . '/' . $relativePath;
        $this->assertFileExists($path);

        return file_get_contents($path);
    }
}
