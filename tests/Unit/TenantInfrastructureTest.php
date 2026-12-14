<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the tenant infrastructure gap solutions:
 *   1. HasTenantDatabase trait (queue job tenancy)
 *   2. TenantCache helper (cache isolation)
 *   3. TenantStorage helper (filesystem isolation)
 *   4. TenantsRun command (CLI multi-tenant)
 *   5. SyncUserToTenantDatabase listener (user syncing)
 *
 * Does NOT boot Laravel — verifies file existence and content.
 */
class TenantInfrastructureTest extends TestCase
{
    // =================================================================
    // Gap 1: HasTenantDatabase Trait (Queue Job Tenancy)
    // =================================================================

    #[Test]
    public function has_tenant_database_trait_exists()
    {
        $this->assertFileExists(
            $this->traitPath('HasTenantDatabase.php')
        );
    }

    #[Test]
    public function trait_has_capture_tenant_context_method()
    {
        $content = file_get_contents($this->traitPath('HasTenantDatabase.php'));
        $this->assertStringContainsString('function captureTenantContext', $content);
    }

    #[Test]
    public function trait_has_restore_tenant_context_method()
    {
        $content = file_get_contents($this->traitPath('HasTenantDatabase.php'));
        $this->assertStringContainsString('function restoreTenantContext', $content);
    }

    #[Test]
    public function trait_captures_database_name()
    {
        $content = file_get_contents($this->traitPath('HasTenantDatabase.php'));
        $this->assertStringContainsString("Config::get('database.connections.mysql.database')", $content);
    }

    #[Test]
    public function trait_captures_company_id_from_session()
    {
        $content = file_get_contents($this->traitPath('HasTenantDatabase.php'));
        $this->assertStringContainsString('current_company_id', $content);
    }

    #[Test]
    public function trait_switches_database_on_restore()
    {
        $content = file_get_contents($this->traitPath('HasTenantDatabase.php'));
        $this->assertStringContainsString('DB::purge', $content);
        $this->assertStringContainsString('DB::reconnect', $content);
    }

    #[Test]
    public function trait_sets_session_on_restore()
    {
        $content = file_get_contents($this->traitPath('HasTenantDatabase.php'));
        $this->assertStringContainsString("session()->put(\$sessionKey", $content);
    }

    #[Test]
    public function trait_handles_all_companies_mode()
    {
        $content = file_get_contents($this->traitPath('HasTenantDatabase.php'));
        // Should treat company_id=0 as "no filter"
        $this->assertStringContainsString('$this->tenantCompanyId === 0', $content);
    }

    // =================================================================
    // Gap 2: TenantCache Helper (Cache Isolation)
    // =================================================================

    #[Test]
    public function tenant_cache_helper_exists()
    {
        $this->assertFileExists(
            $this->supportPath('TenantCache.php')
        );
    }

    #[Test]
    public function tenant_cache_has_prefix_method()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString('function prefix', $content);
    }

    #[Test]
    public function tenant_cache_prefix_includes_database_name()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString("Config::get('database.connections.mysql.database')", $content);
    }

    #[Test]
    public function tenant_cache_has_get_method()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString('function get', $content);
    }

    #[Test]
    public function tenant_cache_has_put_method()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString('function put', $content);
    }

    #[Test]
    public function tenant_cache_has_remember_method()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString('function remember', $content);
    }

    #[Test]
    public function tenant_cache_has_forget_method()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString('function forget', $content);
    }

    #[Test]
    public function tenant_cache_has_has_method()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString('function has', $content);
    }

    #[Test]
    public function tenant_cache_has_flush_method()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString('function flush', $content);
    }

    #[Test]
    public function tenant_cache_falls_back_to_central()
    {
        $content = file_get_contents($this->supportPath('TenantCache.php'));
        $this->assertStringContainsString("'central'", $content);
    }

    // =================================================================
    // Gap 3: TenantStorage Helper (Filesystem Isolation)
    // =================================================================

    #[Test]
    public function tenant_storage_helper_exists()
    {
        $this->assertFileExists(
            $this->supportPath('TenantStorage.php')
        );
    }

    #[Test]
    public function tenant_storage_has_prefix_method()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString('function prefix', $content);
    }

    #[Test]
    public function tenant_storage_has_put_method()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString('function put', $content);
    }

    #[Test]
    public function tenant_storage_has_get_method()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString('function get', $content);
    }

    #[Test]
    public function tenant_storage_has_exists_method()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString('function exists', $content);
    }

    #[Test]
    public function tenant_storage_has_delete_method()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString('function delete', $content);
    }

    #[Test]
    public function tenant_storage_has_url_method()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString('function url', $content);
    }

    #[Test]
    public function tenant_storage_uses_tenants_directory()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString("'tenants/'", $content);
    }

    #[Test]
    public function tenant_storage_falls_back_to_central()
    {
        $content = file_get_contents($this->supportPath('TenantStorage.php'));
        $this->assertStringContainsString("'central'", $content);
    }

    // =================================================================
    // Gap 4: TenantsRun Command (CLI Multi-Tenant)
    // =================================================================

    #[Test]
    public function tenants_run_command_exists()
    {
        $this->assertFileExists(
            $this->commandPath('TenantsRun.php')
        );
    }

    #[Test]
    public function tenants_run_has_correct_signature()
    {
        $content = file_get_contents($this->commandPath('TenantsRun.php'));
        $this->assertStringContainsString('tenants:run', $content);
    }

    #[Test]
    public function tenants_run_supports_specific_database_option()
    {
        $content = file_get_contents($this->commandPath('TenantsRun.php'));
        $this->assertStringContainsString('--database=', $content);
    }

    #[Test]
    public function tenants_run_supports_dry_run_option()
    {
        $content = file_get_contents($this->commandPath('TenantsRun.php'));
        $this->assertStringContainsString('--dry-run', $content);
    }

    #[Test]
    public function tenants_run_uses_database_pool_model()
    {
        $content = file_get_contents($this->commandPath('TenantsRun.php'));
        $this->assertStringContainsString('DatabasePool', $content);
    }

    #[Test]
    public function tenants_run_restores_original_database()
    {
        $content = file_get_contents($this->commandPath('TenantsRun.php'));
        $this->assertStringContainsString('$originalDatabase', $content);
    }

    #[Test]
    public function tenants_run_switches_database_per_tenant()
    {
        $content = file_get_contents($this->commandPath('TenantsRun.php'));
        $this->assertStringContainsString("Config::set('database.connections.mysql.database'", $content);
        $this->assertStringContainsString('DB::purge', $content);
    }

    // =================================================================
    // Gap 5: SyncUserToTenantDatabase Listener (User Syncing)
    // =================================================================

    #[Test]
    public function sync_user_listener_exists()
    {
        $this->assertFileExists(
            $this->listenerPath('SyncUserToTenantDatabase.php')
        );
    }

    #[Test]
    public function sync_user_has_sync_method()
    {
        $content = file_get_contents($this->listenerPath('SyncUserToTenantDatabase.php'));
        $this->assertStringContainsString('function sync', $content);
    }

    #[Test]
    public function sync_user_has_remove_method()
    {
        $content = file_get_contents($this->listenerPath('SyncUserToTenantDatabase.php'));
        $this->assertStringContainsString('function remove', $content);
    }

    #[Test]
    public function sync_user_uses_upsert()
    {
        $content = file_get_contents($this->listenerPath('SyncUserToTenantDatabase.php'));
        $this->assertStringContainsString('updateOrInsert', $content);
    }

    #[Test]
    public function sync_user_looks_up_company_database_name()
    {
        $content = file_get_contents($this->listenerPath('SyncUserToTenantDatabase.php'));
        $this->assertStringContainsString('database_name', $content);
    }

    #[Test]
    public function sync_user_handles_missing_company_gracefully()
    {
        $content = file_get_contents($this->listenerPath('SyncUserToTenantDatabase.php'));
        $this->assertStringContainsString('No tenant database for company', $content);
    }

    #[Test]
    public function sync_user_uses_dedicated_connection()
    {
        $content = file_get_contents($this->listenerPath('SyncUserToTenantDatabase.php'));
        $this->assertStringContainsString("'tenant_sync'", $content);
    }

    // =================================================================
    // Integration: Cache calls migrated to TenantCache
    // =================================================================

    #[Test]
    public function attendance_calculator_uses_tenant_cache()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Attendance/Services/AttendanceCalculator.php'
        );
        $this->assertStringContainsString('TenantCache::remember', $content);
    }

    #[Test]
    public function device_ingestion_service_uses_tenant_cache()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Attendance/Services/DeviceIngestionService.php'
        );
        $this->assertStringContainsString('TenantCache::has', $content);
        $this->assertStringContainsString('TenantCache::put', $content);
    }

    #[Test]
    public function payroll_wizard_preview_uses_tenant_cache_prefix()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Payroll/Http/Livewire/Payroll/PayrollWizardPreview.php'
        );
        $this->assertStringContainsString('TenantCache::prefix', $content);
    }

    // =================================================================
    // Verification: Auth tables exist in tenant DB migrations
    // =================================================================

    #[Test]
    public function password_reset_tokens_migration_exists()
    {
        $content = file_get_contents(
            $this->basePath() . '/database/migrations/0001_01_01_000000_create_users_table.php'
        );
        $this->assertStringContainsString('password_reset_tokens', $content);
    }

    #[Test]
    public function users_migration_has_email_verified_at()
    {
        $content = file_get_contents(
            $this->basePath() . '/database/migrations/0001_01_01_000000_create_users_table.php'
        );
        // Standard Laravel users table includes email_verified_at and remember_token
        $this->assertStringContainsString('email_verified_at', $content);
    }

    // =================================================================
    // Integration: Queue Jobs use HasTenantDatabase trait
    // =================================================================

    #[Test]
    public function process_payroll_run_job_uses_tenant_trait()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Payroll/Jobs/Payrolls/ProcessPayrollRun.php'
        );
        $this->assertStringContainsString('use HasTenantDatabase', $content);
        $this->assertStringContainsString('captureTenantContext', $content);
        $this->assertStringContainsString('restoreTenantContext', $content);
    }

    #[Test]
    public function process_employee_batch_job_uses_tenant_trait()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Payroll/Jobs/Payrolls/ProcessEmployeeBatch.php'
        );
        $this->assertStringContainsString('use HasTenantDatabase', $content);
        $this->assertStringContainsString('captureTenantContext', $content);
        $this->assertStringContainsString('restoreTenantContext', $content);
    }

    #[Test]
    public function finalize_payroll_run_job_uses_tenant_trait()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Payroll/Jobs/Payrolls/FinalizePayrollRun.php'
        );
        $this->assertStringContainsString('use HasTenantDatabase', $content);
        $this->assertStringContainsString('captureTenantContext', $content);
        $this->assertStringContainsString('restoreTenantContext', $content);
    }

    #[Test]
    public function process_attendance_job_uses_tenant_trait()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Attendance/Jobs/ProcessAttendanceJob.php'
        );
        $this->assertStringContainsString('use HasTenantDatabase', $content);
        $this->assertStringContainsString('captureTenantContext', $content);
        $this->assertStringContainsString('restoreTenantContext', $content);
    }

    #[Test]
    public function process_monthly_accrual_job_uses_tenant_trait()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Leave/Jobs/ProcessMonthlyAccrual.php'
        );
        $this->assertStringContainsString('use HasTenantDatabase', $content);
        $this->assertStringContainsString('captureTenantContext', $content);
        $this->assertStringContainsString('restoreTenantContext', $content);
    }

    #[Test]
    public function generate_payroll_pdf_job_uses_tenant_trait()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Payroll/Jobs/Payrolls/GeneratePayrollRunSummaryPdf.php'
        );
        $this->assertStringContainsString('use HasTenantDatabase', $content);
        $this->assertStringContainsString('captureTenantContext', $content);
        $this->assertStringContainsString('restoreTenantContext', $content);
    }

    // =================================================================
    // Integration: LinkInvitationToEmployee calls SyncUserToTenantDatabase
    // =================================================================

    #[Test]
    public function link_invitation_listener_calls_sync_user()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Hr/Listeners/LinkInvitationToEmployee.php'
        );
        $this->assertStringContainsString('SyncUserToTenantDatabase::sync', $content);
    }

    #[Test]
    public function link_invitation_listener_has_company_id_fallback_chain()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Hr/Listeners/LinkInvitationToEmployee.php'
        );
        $this->assertStringContainsString('$user->company_id', $content);
        $this->assertStringContainsString('$invitation->company_id', $content);
    }

    #[Test]
    public function link_invitation_listener_logs_warning_when_no_company_id()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Hr/Listeners/LinkInvitationToEmployee.php'
        );
        $this->assertStringContainsString('Cannot sync user', $content);
    }

    // =================================================================
    // Integration: UserTenantSyncObserver
    // =================================================================

    #[Test]
    public function user_tenant_sync_observer_exists()
    {
        $this->assertFileExists(
            $this->basePath() . '/app/Observers/UserTenantSyncObserver.php'
        );
    }

    #[Test]
    public function user_observer_has_created_method()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Observers/UserTenantSyncObserver.php'
        );
        $this->assertStringContainsString('function created', $content);
    }

    #[Test]
    public function user_observer_has_updated_method()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Observers/UserTenantSyncObserver.php'
        );
        $this->assertStringContainsString('function updated', $content);
    }

    #[Test]
    public function user_observer_has_deleted_method()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Observers/UserTenantSyncObserver.php'
        );
        $this->assertStringContainsString('function deleted', $content);
    }

    #[Test]
    public function user_observer_detects_company_id_changes()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Observers/UserTenantSyncObserver.php'
        );
        $this->assertStringContainsString('wasChanged', $content);
    }

    #[Test]
    public function user_observer_removes_from_old_tenant_on_reassignment()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Observers/UserTenantSyncObserver.php'
        );
        $this->assertStringContainsString('SyncUserToTenantDatabase::remove', $content);
    }

    #[Test]
    public function user_observer_is_registered_in_app_service_provider()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Providers/AppServiceProvider.php'
        );
        $this->assertStringContainsString('UserTenantSyncObserver', $content);
        $this->assertStringContainsString('User::observe', $content);
    }

    // =================================================================
    // Helpers
    // =================================================================

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function traitPath(string $filename): string
    {
        return $this->basePath() . '/app/Traits/' . $filename;
    }

    private function supportPath(string $filename): string
    {
        return $this->basePath() . '/app/Support/' . $filename;
    }

    private function commandPath(string $filename): string
    {
        return $this->basePath() . '/app/Console/Commands/' . $filename;
    }

    private function listenerPath(string $filename): string
    {
        return $this->basePath() . '/app/Listeners/' . $filename;
    }
}
