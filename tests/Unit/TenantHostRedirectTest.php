<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests tenant-host handling for cPanel deployments:
 *   - App\Support\TenantHost (central / subdomain / demo / app-domain / central URL),
 *   - App\Support\UserHome (role → landing path),
 *   - App\Http\Middleware\RedirectTenantHome (tenant "/" → /login or role home;
 *     marketing pages → central domain),
 *   - ResolveTenant host tagging + 404 for unknown app-domain subdomains,
 *   - middleware registration in bootstrap/app.php,
 *   - shared host helper reuse in gate/Fortify/checklist.
 *
 * Does NOT boot Laravel — structure checks only.
 */
class TenantHostRedirectTest extends TestCase
{
    // =================================================================
    // Helpers
    // =================================================================

    #[Test]
    public function tenant_host_helper_exists()
    {
        $this->assertFileExists($this->basePath() . '/app/Support/TenantHost.php');
    }

    #[Test]
    public function tenant_host_helper_classifies_hosts()
    {
        $content = file_get_contents($this->basePath() . '/app/Support/TenantHost.php');

        foreach (['isCentral', 'subdomain', 'isDemo', 'isUnderAppDomain', 'centralUrl'] as $method) {
            $this->assertStringContainsString("function {$method}", $content, "Missing TenantHost method: {$method}");
        }

        $this->assertStringContainsString("config('tenancy.central_domains'", $content);
        $this->assertStringContainsString("config('tenancy.app_domain'", $content);
        $this->assertStringContainsString("config('tenancy.demo_subdomain'", $content);
        $this->assertStringContainsString('localhost', $content);
        // Treats the www variant of the app domain as central too.
        $this->assertStringContainsString("'www.' . \$appDomain", $content);
    }

    #[Test]
    public function user_home_helper_maps_roles_to_paths()
    {
        $path = $this->basePath() . '/app/Support/UserHome.php';
        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('function path', $content);
        $this->assertStringContainsString("/admin/dashboard", $content);
        $this->assertStringContainsString("/hr/my-portal", $content);
        $this->assertStringContainsString("/hr/dashboard", $content);
        $this->assertStringContainsString("/payroll/dashboard", $content);
        $this->assertStringContainsString("hasRole('employee')", $content);
        $this->assertStringContainsString("hasAnyRole(['super_admin', 'company_admin'])", $content);
    }

    // =================================================================
    // Redirect middleware
    // =================================================================

    #[Test]
    public function redirect_middleware_exists_and_is_registered()
    {
        $path = $this->basePath() . '/app/Http/Middleware/RedirectTenantHome.php';
        $this->assertFileExists($path);

        $bootstrap = file_get_contents($this->basePath() . '/bootstrap/app.php');
        $this->assertStringContainsString('RedirectTenantHome::class', $bootstrap);
    }

    #[Test]
    public function redirect_middleware_sends_tenant_root_to_login_or_role_home()
    {
        $content = file_get_contents($this->basePath() . '/app/Http/Middleware/RedirectTenantHome.php');

        $this->assertStringContainsString("tenancy.host_type", $content);
        $this->assertStringContainsString("in_array(\$hostType, ['tenant', 'demo'], true)", $content);
        $this->assertStringContainsString("\$request->is('/')", $content);
        $this->assertStringContainsString("redirect('/login')", $content);
        $this->assertStringContainsString('UserHome::path($user)', $content);
        $this->assertStringContainsString('TenantHost::centralUrl', $content);
        $this->assertStringContainsString("'signup'", $content);
        $this->assertStringContainsString("'demo'", $content);
        // Never interferes with Livewire/AJAX/POST requests.
        $this->assertStringContainsString("hasHeader('X-Livewire')", $content);
        $this->assertStringContainsString("isMethod('GET')", $content);
    }

    // =================================================================
    // ResolveTenant host tagging + unknown subdomain 404
    // =================================================================

    #[Test]
    public function resolve_tenant_tags_tenant_and_demo_hosts()
    {
        $content = file_get_contents($this->basePath() . '/app/Http/Middleware/ResolveTenant.php');

        $this->assertStringContainsString("tenancy.host_type", $content);
        $this->assertStringContainsString("set('tenancy.host_type', 'demo')", $content);
        $this->assertStringContainsString("set('tenancy.host_type', 'tenant')", $content);
    }

    #[Test]
    public function resolve_tenant_404s_unknown_subdomains_under_app_domain()
    {
        $content = file_get_contents($this->basePath() . '/app/Http/Middleware/ResolveTenant.php');

        $this->assertStringContainsString('TenantHost::isUnderAppDomain($host)', $content);
        $this->assertStringContainsString('abort(404)', $content);
        // Still delegates host parsing to the shared helper.
        $this->assertStringContainsString('TenantHost::isCentral($host)', $content);
        $this->assertStringContainsString('TenantHost::subdomain($host)', $content);
    }

    // =================================================================
    // Shared host helper reuse
    // =================================================================

    #[Test]
    public function gate_and_fortify_and_checklist_use_tenant_host_helper()
    {
        $gate = file_get_contents($this->basePath() . '/app/Http/Middleware/EnsureCompanyOnboarded.php');
        $fortify = file_get_contents($this->basePath() . '/app/Providers/FortifyServiceProvider.php');
        $checklist = file_get_contents($this->basePath() . '/app/Http/Livewire/CompanyOnboardingChecklist.php');

        $this->assertStringContainsString('TenantHost::isDemo', $gate);
        $this->assertStringContainsString('TenantHost::isDemo', $fortify);
        $this->assertStringContainsString('TenantHost::isDemo', $checklist);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }
}
