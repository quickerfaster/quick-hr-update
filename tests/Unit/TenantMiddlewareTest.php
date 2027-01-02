<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the tenant resolution middleware and related provisioning infrastructure.
 *
 * Does NOT boot Laravel — loads configs/files directly and verifies
 * model/middleware structure via file existence and content checks.
 */
class TenantMiddlewareTest extends TestCase
{
    // =================================================================
    // Middleware Existence & Registration
    // =================================================================

    #[Test]
    public function middleware_class_exists()
    {
        $this->assertFileExists(
            $this->middlewarePath('ResolveTenant.php')
        );
    }

    #[Test]
    public function middleware_is_registered_in_bootstrap_app()
    {
        $content = file_get_contents($this->bootstrapPath('app.php'));
        $this->assertStringContainsString(
            'ResolveTenant::class',
            $content,
            'ResolveTenant middleware must be registered in bootstrap/app.php'
        );
    }

    #[Test]
    public function middleware_is_first_in_web_group()
    {
        $content = file_get_contents($this->bootstrapPath('app.php'));

        // ResolveTenant must be registered as the first global web middleware
        $tenantPos = strpos($content, 'ResolveTenant::class');
        $this->assertNotFalse($tenantPos, 'ResolveTenant::class not found in bootstrap/app.php');

        // It MUST be prepended to the web group, so it runs BEFORE StartSession.
        // If appended, the DB connection is switched mid-request: the session is
        // read from the central DB but saved to the tenant DB, losing the CSRF
        // token between the login GET and POST (HTTP 419 "Page Expired").
        $this->assertStringContainsString(
            "prependToGroup('web', \\App\\Http\\Middleware\\ResolveTenant::class)",
            $content,
            'ResolveTenant must be prepended to the web group (before StartSession)'
        );

        // After Phase 2 refactor: qf.resolve-company-context is moved from
        // global web to route groups (after auth). It should NOT appear in
        // the global web middleware stack.
        $companyContextPos = strpos($content, 'qf.resolve-company-context');
        $this->assertTrue(
            $companyContextPos === false
                || strpos($content, 'moved to route groups') !== false,
            'qf.resolve-company-context should NOT be in global web middleware'
        );
    }

    #[Test]
    public function middleware_has_handle_method()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString('function handle', $content);
    }

    #[Test]
    public function middleware_has_is_central_domain_method()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString('isCentralDomain', $content);
    }

    #[Test]
    public function middleware_has_extract_subdomain_method()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString('extractSubdomain', $content);
    }

    #[Test]
    public function middleware_has_switch_database_method()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString('switchDatabase', $content);
    }

    #[Test]
    public function middleware_uses_db_facade_for_purge_and_reconnect()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString('DB::purge', $content);
        $this->assertStringContainsString('DB::reconnect', $content);
    }

    #[Test]
    public function middleware_uses_config_facade_to_set_database()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString(
            "Config::set('database.connections.mysql.database'",
            $content
        );
    }

    #[Test]
    public function middleware_no_longer_resolves_company_context()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // Phase 2: resolveCompanyContext was removed. Company context is now
        // handled by qf.resolve-company-context running after auth.
        $this->assertStringNotContainsString('resolveCompanyContext', $content);
        $this->assertStringNotContainsString('userBelongsToCompany', $content);
    }

    #[Test]
    public function middleware_no_longer_sets_session_company_id()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // Phase 2: session-based company context is set by the library
        // middleware, not by ResolveTenant.
        $this->assertStringNotContainsString("session()->put(\$sessionKey", $content);
    }

    #[Test]
    public function middleware_no_longer_has_security_checks()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // Phase 2: Database isolation IS the security boundary. A user from
        // client_001 can't access client_002 because their record doesn't
        // exist in that database → auth fails naturally. No explicit 403 needed.
        $this->assertStringNotContainsString('abort(403', $content);
        $this->assertStringNotContainsString("hasRole('super_admin')", $content);
    }

    #[Test]
    public function middleware_only_handles_database_switching()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // Phase 2: ResolveTenant's ONLY responsibility is database routing.
        // It must still switch databases but must NOT set company context.
        $this->assertStringContainsString('switchDatabase', $content);
        $this->assertStringContainsString(
            'ONLY responsibility of ResolveTenant',
            $content
        );
    }

    #[Test]
    public function company_context_middleware_is_in_route_groups()
    {
        // Phase 2: qf.resolve-company-context must be in route groups
        // (after auth), not in global web middleware.
        $routeFiles = glob($this->modulePath('*/Routes/web.php'));

        $this->assertNotEmpty($routeFiles, 'No module route files found');

        $foundInRoutes = false;
        foreach ($routeFiles as $file) {
            $content = file_get_contents($file);
            if (strpos($content, 'qf.resolve-company-context') !== false) {
                $foundInRoutes = true;
                // Verify it appears after 'auth' in the middleware array
                $this->assertStringContainsString(
                    "auth', 'qf.resolve-company-context'",
                    $content,
                    basename(dirname(dirname($file))) . " route should have qf.resolve-company-context after auth"
                );
            }
        }

        $this->assertTrue($foundInRoutes, 'qf.resolve-company-context must be present in at least one route file');
    }

    // =================================================================
    // Company Model — Required Columns
    // =================================================================

    #[Test]
    public function company_model_has_subdomain_in_fillable()
    {
        // Check the Organization base model (which HR Company extends)
        $content = file_get_contents($this->organizationModelPath('Company.php'));
        $this->assertStringContainsString("'subdomain'", $content);
    }

    #[Test]
    public function company_model_has_database_name_in_fillable()
    {
        $content = file_get_contents($this->organizationModelPath('Company.php'));
        $this->assertStringContainsString("'database_name'", $content);
    }

    #[Test]
    public function hr_company_model_extends_organization_company()
    {
        $content = file_get_contents($this->hrModelPath('Company.php'));
        $this->assertStringContainsString(
            'App\Modules\Organization\Models\Company',
            $content
        );
    }

    // =================================================================
    // ProvisionAccount Job
    // =================================================================

    #[Test]
    public function provision_account_job_exists()
    {
        $this->assertFileExists(
            $this->jobPath('ProvisionAccount.php')
        );
    }

    #[Test]
    public function provision_account_job_sets_database_name()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        $this->assertStringContainsString("'database_name'", $content);
        $this->assertStringContainsString('$databaseName', $content);
    }

    #[Test]
    public function provision_account_job_replicates_user_to_tenant_db()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        // Must write the user into the tenant (client) database for auth to
        // work. The write is idempotent (upsert by email) so retries don't
        // fail on the unique index.
        $this->assertStringContainsString("DB::connection('client')", $content);
        $this->assertStringContainsString("table('users')->insert", $content);
        $this->assertStringContainsString(
            'User replicated to tenant database',
            $content
        );
    }

    #[Test]
    public function provision_account_job_uses_database_pool()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        $this->assertStringContainsString('DatabasePool::getNextAvailable', $content);
    }

    #[Test]
    public function provision_account_job_runs_migrations_on_client_db()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        $this->assertStringContainsString('runMigrations', $content);

        // The migration work itself lives in the shared TenantMigrator so the
        // deploy-time `tenants:seed` command can reuse it for existing tenants.
        $this->assertStringContainsString('TenantMigrator::migrate', $content);

        $migrator = file_get_contents($this->basePath() . '/app/Support/TenantMigrator.php');
        $this->assertStringContainsString("app('migrator')", $migrator);
        $this->assertStringContainsString("usingConnection('client'", $migrator);
    }

    #[Test]
    public function provision_account_job_checks_pool_level()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        $this->assertStringContainsString('DatabasePool::availableCount', $content);
    }

    // =================================================================
    // DatabasePool Model
    // =================================================================

    #[Test]
    public function database_pool_model_exists()
    {
        $this->assertFileExists(
            $this->modelPath('DatabasePool.php')
        );
    }

    #[Test]
    public function database_pool_has_get_next_available_method()
    {
        $content = file_get_contents($this->modelPath('DatabasePool.php'));
        $this->assertStringContainsString('function getNextAvailable', $content);
    }

    #[Test]
    public function database_pool_has_available_count_method()
    {
        $content = file_get_contents($this->modelPath('DatabasePool.php'));
        $this->assertStringContainsString('function availableCount', $content);
    }

    #[Test]
    public function database_pool_has_is_available_method()
    {
        $content = file_get_contents($this->modelPath('DatabasePool.php'));
        $this->assertStringContainsString('function isAvailable', $content);
    }

    #[Test]
    public function database_pool_has_required_fillable_fields()
    {
        $content = file_get_contents($this->modelPath('DatabasePool.php'));
        $this->assertStringContainsString("'database_name'", $content);
        $this->assertStringContainsString("'status'", $content);
        $this->assertStringContainsString("'company_id'", $content);
        $this->assertStringContainsString("'assigned_at'", $content);
    }

    // =================================================================
    // Database Pool Migration
    // =================================================================

    #[Test]
    public function database_pool_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_11_000002_create_database_pool_table.php')
        );
    }

    // =================================================================
    // API CSRF exclusion (clock app / kiosk / device ingestion)
    // =================================================================

    #[Test]
    public function api_routes_are_excluded_from_csrf_verification()
    {
        $content = file_get_contents($this->bootstrapPath('app.php'));

        $this->assertStringContainsString('validateCsrfTokens', $content);
        $this->assertStringContainsString("'api/*'", $content);
    }

    // =================================================================
    // Module routes must load with the `web` middleware group
    // =================================================================

    #[Test]
    public function module_providers_load_routes_with_the_web_middleware_group()
    {
        $providers = [
            'app/Modules/Attendance/Providers/AttendanceServiceProvider.php',
            'app/Modules/Hr/Providers/HrsServiceProvider.php',
            'app/Modules/Leave/Providers/LeaveServiceProvider.php',
            'app/Modules/Loans/Providers/LoansServiceProvider.php',
            'app/Modules/Policies/Providers/PoliciesServiceProvider.php',
            'app/Modules/Holiday/Providers/HolidayServiceProvider.php',
            'app/Modules/Payroll/Providers/PayrollServiceProvider.php',
            'app/Modules/Organization/Providers/OrganizationServiceProvider.php',
        ];

        foreach ($providers as $provider) {
            $content = file_get_contents($this->basePath() . '/' . $provider);

            // Routes must be registered inside the `web` group so ResolveTenant
            // (tenant DB switch), sessions and CSRF apply. loadRoutesFrom()
            // registers them with NO middleware and overwrote the library's
            // `web` registration, leaving /api/* without ResolveTenant.
            $this->assertStringContainsString(
                "\\Route::middleware('web')->group(__DIR__ . '/../Routes/web.php')",
                $content,
                "{$provider} must load its routes with the web middleware group"
            );
            $this->assertStringNotContainsString(
                "loadRoutesFrom(__DIR__ . '/../Routes/web.php')",
                $content,
                "{$provider} must not use loadRoutesFrom() for web routes"
            );
        }
    }

    // =================================================================
    // Helpers
    // =================================================================

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function middlewarePath(string $filename): string
    {
        return $this->basePath() . '/app/Http/Middleware/' . $filename;
    }

    private function bootstrapPath(string $filename): string
    {
        return $this->basePath() . '/bootstrap/' . $filename;
    }

    private function modelPath(string $filename): string
    {
        return $this->basePath() . '/app/Models/' . $filename;
    }

    private function jobPath(string $filename): string
    {
        return $this->basePath() . '/app/Jobs/' . $filename;
    }

    private function migrationPath(string $filename): string
    {
        return $this->basePath() . '/database/migrations/' . $filename;
    }

    private function organizationModelPath(string $filename): string
    {
        return $this->basePath() . '/app/Modules/Organization/Models/' . $filename;
    }

    private function hrModelPath(string $filename): string
    {
        return $this->basePath() . '/app/Modules/Hr/Models/' . $filename;
    }

    private function modulePath(string $glob): string
    {
        return $this->basePath() . '/app/Modules/' . $glob;
    }
}
