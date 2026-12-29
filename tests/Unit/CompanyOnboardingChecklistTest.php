<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the persistent "Getting Started" checklist:
 *   - config-driven task definitions (config/onboarding.php),
 *   - the company_onboarding_tasks migration (pending/completed/skipped),
 *   - the CompanyOnboardingTask model (central connection),
 *   - the CompanyOnboardingChecklist service (progress/resume/auto-detect),
 *   - the admin-dashboard Livewire widget + view,
 *   - gate (EnsureCompanyOnboarded) and Fortify landing integration,
 *   - OnboardingWizard task synchronisation.
 *
 * Does NOT boot Laravel — verifies structure via file existence and content
 * checks, matching the TenantMiddlewareTest / ClientOnboardingTest approach.
 */
class CompanyOnboardingChecklistTest extends TestCase
{
    // =================================================================
    // Config
    // =================================================================

    #[Test]
    public function onboarding_config_exists()
    {
        $this->assertFileExists($this->basePath() . '/config/onboarding.php');
    }

    #[Test]
    public function onboarding_config_defines_the_expected_tasks()
    {
        $config = require $this->basePath() . '/config/onboarding.php';

        $this->assertArrayHasKey('enabled', $config);
        $this->assertArrayHasKey('tasks', $config);
        $this->assertIsArray($config['tasks']);

        foreach (['company_profile', 'structure', 'people', 'policies', 'first_win'] as $key) {
            $this->assertArrayHasKey($key, $config['tasks'], "Missing onboarding task: {$key}");
            $task = $config['tasks'][$key];
            $this->assertArrayHasKey('title', $task);
            $this->assertArrayHasKey('cta', $task);
            $this->assertArrayHasKey('route', $task);
            $this->assertArrayHasKey('order', $task);
        }
    }

    #[Test]
    public function onboarding_config_tasks_have_ordered_definitions()
    {
        $config = require $this->basePath() . '/config/onboarding.php';
        $tasks = $config['tasks'];

        $orders = array_column($tasks, 'order');
        $sorted = $orders;
        sort($sorted);

        $this->assertSame($sorted, $orders, 'Tasks should be defined in ascending order');
        $this->assertCount(count($orders), array_unique($orders), 'Task order values should be unique');
    }

    // =================================================================
    // Migration & model
    // =================================================================

    #[Test]
    public function onboarding_tasks_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_27_000001_create_company_onboarding_tasks_table.php')
        );
    }

    #[Test]
    public function onboarding_tasks_migration_defines_required_columns()
    {
        $content = file_get_contents(
            $this->migrationPath('2026_12_27_000001_create_company_onboarding_tasks_table.php')
        );

        $this->assertStringContainsString("Schema::hasTable('company_onboarding_tasks')", $content);
        $this->assertStringContainsString('company_id', $content);
        $this->assertStringContainsString('task_key', $content);
        $this->assertStringContainsString('status', $content);
        $this->assertStringContainsString('completed_at', $content);
        $this->assertStringContainsString('skipped_at', $content);
        $this->assertStringContainsString("unique(['company_id', 'task_key'])", $content);
    }

    #[Test]
    public function onboarding_task_model_exists_and_uses_central_connection()
    {
        $this->assertFileExists($this->basePath() . '/app/Models/CompanyOnboardingTask.php');
        $content = file_get_contents($this->basePath() . '/app/Models/CompanyOnboardingTask.php');

        $this->assertStringContainsString("protected \$connection = 'central'", $content);
        $this->assertStringContainsString("STATUS_PENDING = 'pending'", $content);
        $this->assertStringContainsString("STATUS_COMPLETED = 'completed'", $content);
        $this->assertStringContainsString("STATUS_SKIPPED = 'skipped'", $content);
    }

    #[Test]
    public function onboarding_task_model_has_status_helpers()
    {
        $content = file_get_contents($this->basePath() . '/app/Models/CompanyOnboardingTask.php');

        foreach (['isPending', 'isCompleted', 'isSkipped', 'markCompleted', 'markSkipped', 'reopen'] as $method) {
            $this->assertStringContainsString("function {$method}", $content, "Missing method: {$method}");
        }
    }

    // =================================================================
    // Service
    // =================================================================

    #[Test]
    public function checklist_service_exists()
    {
        $this->assertFileExists(
            $this->basePath() . '/app/Services/Onboarding/CompanyOnboardingChecklist.php'
        );
    }

    #[Test]
    public function checklist_service_supports_progress_resume_and_resolution()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Services/Onboarding/CompanyOnboardingChecklist.php'
        );

        foreach ([
            'function start', 'function sync', 'function tasks', 'function progress',
            'function isResolved', 'function hasStarted', 'function complete',
            'function skip', 'function reopen', 'function detect',
        ] as $method) {
            $this->assertStringContainsString($method, $content, "Missing service method: {$method}");
        }

        // Per-company persistence + central company lookup.
        $this->assertStringContainsString("config('onboarding.tasks'", $content);
        $this->assertStringContainsString("Company::on('central')", $content);
        $this->assertStringContainsString('CompanyOnboardingTask', $content);
        $this->assertStringContainsString('markOnboardingComplete', $content);
    }

    #[Test]
    public function checklist_service_detects_progress_from_tenant_data()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Services/Onboarding/CompanyOnboardingChecklist.php'
        );

        $this->assertStringContainsString('Department::withoutCompanyScope()', $content);
        $this->assertStringContainsString('Location::withoutCompanyScope()', $content);
        $this->assertStringContainsString('Employee::withoutCompanyScope()', $content);
        $this->assertStringContainsString('Invitation::withoutCompanyScope()', $content);
        $this->assertStringContainsString('CompanyPolicy::withoutCompanyScope()', $content);
    }

    #[Test]
    public function checklist_service_tolerates_detection_failures()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Services/Onboarding/CompanyOnboardingChecklist.php'
        );

        $this->assertStringContainsString('catch (\\Throwable $e)', $content);
        $this->assertStringContainsString('report($e)', $content);
    }

    // =================================================================
    // Livewire widget
    // =================================================================

    #[Test]
    public function checklist_livewire_component_exists()
    {
        $this->assertFileExists(
            $this->basePath() . '/app/Http/Livewire/CompanyOnboardingChecklist.php'
        );
    }

    #[Test]
    public function checklist_component_is_restricted_to_tenant_admins()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Http/Livewire/CompanyOnboardingChecklist.php'
        );

        $this->assertStringContainsString("hasRole('company_admin')", $content);
        // Shared demo detection goes through the TenantHost helper.
        $this->assertStringContainsString('TenantHost::isDemo', $content);
        $this->assertStringContainsString('CompanyOnboardingChecklist', $content);
        $this->assertStringContainsString('function complete', $content);
        $this->assertStringContainsString('function skip', $content);
        $this->assertStringContainsString('function reopen', $content);
        // Auto-detection runs only on initial mount; user actions reload
        // state without re-detecting so Undo/Resume are not undone instantly.
        $this->assertStringContainsString('sync: true', $content);
        $this->assertStringContainsString('sync: false', $content);
    }

    #[Test]
    public function checklist_view_has_progress_and_task_actions()
    {
        $content = file_get_contents(
            $this->basePath() . '/resources/views/livewire/company-onboarding-checklist.blade.php'
        );

        $this->assertStringContainsString('Getting Started', $content);
        $this->assertStringContainsString("wire:click=\"complete(", $content);
        $this->assertStringContainsString("wire:click=\"skip(", $content);
        $this->assertStringContainsString("wire:click=\"reopen(", $content);
        $this->assertStringContainsString("route('onboarding.client')", $content);
        $this->assertStringContainsString("progress-bar", $content);
        // Undo is only offered for manual tasks; auto-detected completions
        // get an "Auto-detected" label instead.
        $this->assertStringContainsString("! \$task['auto']", $content);
        $this->assertStringContainsString('Auto-detected', $content);
    }

    #[Test]
    public function checklist_widget_is_rendered_on_admin_dashboard()
    {
        // Published qf-core views resolve from resources/views/vendor/qf-core
        // as the namespace root, so the admin.dashboard override lives at
        // admin/dashboard.blade.php (not admin/admin/dashboard.blade.php).
        $path = $this->basePath() . '/resources/views/vendor/qf-core/admin/dashboard.blade.php';

        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('<livewire:company-onboarding-checklist', $content);
        $this->assertStringContainsString('config-key="admin.dashboards.dashboard"', $content);
    }

    // =================================================================
    // Gate & login integration
    // =================================================================

    #[Test]
    public function onboarding_gate_considers_the_checklist()
    {
        $content = file_get_contents($this->basePath() . '/app/Http/Middleware/EnsureCompanyOnboarded.php');

        $this->assertStringContainsString('CompanyOnboardingChecklist::forCompany($company)', $content);
        $this->assertStringContainsString('isResolved()', $content);
        $this->assertStringContainsString('hasStarted()', $content);
        // First landing goes to the dashboard, where the checklist lives.
        $this->assertStringContainsString("route('admin.dashboard')", $content);
        // Dashboard and guided wizard are never blocked (no redirect loops).
        $this->assertStringContainsString('admin.dashboard', $content);
        $this->assertStringContainsString('onboarding.client', $content);
    }

    #[Test]
    public function fortify_landing_is_checklist_aware()
    {
        $content = file_get_contents($this->basePath() . '/app/Providers/FortifyServiceProvider.php');

        $this->assertStringContainsString('CompanyOnboardingChecklist::forCompany($company)', $content);
        $this->assertStringContainsString('isResolved()', $content);
        $this->assertStringContainsString('markOnboardingComplete', $content);
    }

    // =================================================================
    // Wizard integration
    // =================================================================

    #[Test]
    public function onboarding_wizard_updates_checklist_task_statuses()
    {
        $content = file_get_contents($this->basePath() . '/app/Http/Livewire/OnboardingWizard.php');

        $this->assertStringContainsString('CompanyOnboardingChecklist', $content);
        $this->assertStringContainsString("complete('company_profile')", $content);
        $this->assertStringContainsString("complete('structure')", $content);
        $this->assertStringContainsString("skip('structure')", $content);
        $this->assertStringContainsString("complete('people')", $content);
        $this->assertStringContainsString("skip('people')", $content);
    }

    // =================================================================
    // Helpers
    // =================================================================

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function migrationPath(string $filename): string
    {
        return $this->basePath() . '/database/migrations/' . $filename;
    }
}
