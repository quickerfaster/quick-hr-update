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

        // ResolveTenant should appear before qf.resolve-company-context
        $tenantPos = strpos($content, 'ResolveTenant::class');
        $companyContextPos = strpos($content, 'qf.resolve-company-context');

        $this->assertNotFalse($tenantPos, 'ResolveTenant::class not found in bootstrap/app.php');
        $this->assertNotFalse($companyContextPos, 'qf.resolve-company-context not found in bootstrap/app.php');
        $this->assertLessThan(
            $companyContextPos,
            $tenantPos,
            'ResolveTenant must be registered BEFORE qf.resolve-company-context'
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
    public function middleware_has_resolve_company_context_method()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString('resolveCompanyContext', $content);
    }

    #[Test]
    public function middleware_sets_session_company_id()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString("session()->put(\$sessionKey", $content);
        $this->assertStringContainsString('current_company_id', $content);
    }

    #[Test]
    public function middleware_respects_existing_session_company_id()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // Should check session()->has() before overwriting
        $this->assertStringContainsString("session()->has(\$sessionKey)", $content);
    }

    #[Test]
    public function middleware_uses_same_session_key_as_library()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // Must use the same config key as ResolveCompanyContext in the library
        $this->assertStringContainsString(
            "config('ui-library.tenancy.session_key', 'current_company_id')",
            $content
        );
    }

    #[Test]
    public function middleware_has_user_belongs_to_company_check()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString('userBelongsToCompany', $content);
    }

    #[Test]
    public function middleware_checks_user_company_before_switching_database()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // The userBelongsToCompany check must appear BEFORE switchDatabase
        $userCheckPos = strpos($content, 'userBelongsToCompany');
        $switchDbPos = strpos($content, 'switchDatabase');

        $this->assertNotFalse($userCheckPos, 'userBelongsToCompany method call not found');
        $this->assertNotFalse($switchDbPos, 'switchDatabase method call not found');
        $this->assertLessThan(
            $switchDbPos,
            $userCheckPos,
            'userBelongsToCompany check must happen BEFORE switchDatabase'
        );
    }

    #[Test]
    public function middleware_allows_unauthenticated_users()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        // Should allow guests (login page, etc.)
        $this->assertStringContainsString('!$user', $content);
        $this->assertStringContainsString('return true', $content);
    }

    #[Test]
    public function middleware_allows_super_admins()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString("hasRole('super_admin')", $content);
    }

    #[Test]
    public function middleware_aborts_403_for_wrong_company()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString("abort(403", $content);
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
        // Must insert user into the tenant (client) database for auth to work
        $this->assertStringContainsString(
            "DB::connection('client')->table('users')->insert",
            $content
        );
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
        $this->assertStringContainsString("Artisan::call('migrate'", $content);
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
}
