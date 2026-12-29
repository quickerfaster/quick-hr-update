<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the client (tenant) first-login onboarding flow:
 *   - the companies.onboarding_completed migration,
 *   - the Company model helpers,
 *   - the EnsureCompanyOnboarded gate,
 *   - the /getting-started route (distinct from the HR /onboarding wizard),
 *   - the functional OnboardingWizard,
 *   - the welcome-email onboarding CTA.
 *
 * Does NOT boot Laravel — verifies structure via file existence and content
 * checks, matching the TenantMiddlewareTest / DemoEnvironmentTest approach.
 */
class ClientOnboardingTest extends TestCase
{
    // =================================================================
    // Migration & model
    // =================================================================

    #[Test]
    public function onboarding_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_26_000001_add_onboarding_to_companies_table.php')
        );
    }

    #[Test]
    public function onboarding_migration_adds_columns()
    {
        $content = file_get_contents(
            $this->migrationPath('2026_12_26_000001_add_onboarding_to_companies_table.php')
        );
        $this->assertStringContainsString('onboarding_completed', $content);
        $this->assertStringContainsString('onboarding_completed_at', $content);
        $this->assertStringContainsString("Schema::hasColumn('companies'", $content);
    }

    #[Test]
    public function company_model_has_onboarding_helpers()
    {
        $content = file_get_contents($this->modelPath('Company.php'));
        $this->assertStringContainsString('function needsOnboarding', $content);
        $this->assertStringContainsString('function markOnboardingComplete', $content);
        $this->assertStringContainsString("'onboarding_completed'", $content);
    }

    // =================================================================
    // First-login gate
    // =================================================================

    #[Test]
    public function onboarding_gate_middleware_exists()
    {
        $this->assertFileExists(
            $this->basePath() . '/app/Http/Middleware/EnsureCompanyOnboarded.php'
        );
    }

    #[Test]
    public function onboarding_gate_targets_tenant_admins_and_excludes_demo()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Http/Middleware/EnsureCompanyOnboarded.php'
        );
        $this->assertStringContainsString("hasRole('company_admin')", $content);
        // Shared demo detection goes through the TenantHost helper.
        $this->assertStringContainsString('TenantHost::isDemo', $content);
        // Resolves the company from the central registry.
        $this->assertStringContainsString("Company::on('central')", $content);
        // The gate now lands admins on the dashboard (checklist visible) and
        // keeps the guided wizard route (/getting-started) accessible.
        $this->assertStringContainsString("route('admin.dashboard')", $content);
        $this->assertStringContainsString("'onboarding.client'", $content);
    }

    #[Test]
    public function onboarding_gate_is_registered_in_web_group()
    {
        $content = file_get_contents($this->basePath() . '/bootstrap/app.php');
        $this->assertStringContainsString('EnsureCompanyOnboarded', $content);
    }

    #[Test]
    public function login_redirect_sends_new_admins_to_onboarding()
    {
        $content = file_get_contents($this->basePath() . '/app/Providers/FortifyServiceProvider.php');
        $this->assertStringContainsString('adminLanding', $content);
        $this->assertStringContainsString('needsOnboarding', $content);
        // New tenant admins land on the dashboard, where the persistent
        // Getting Started checklist is shown (resumable until complete).
        $this->assertStringContainsString('/admin/dashboard', $content);
        $this->assertStringContainsString('CompanyOnboardingChecklist', $content);
    }

    // =================================================================
    // Routes
    // =================================================================

    #[Test]
    public function client_onboarding_route_is_distinct_from_hr_wizard()
    {
        $content = file_get_contents($this->basePath() . '/routes/web.php');
        $this->assertStringContainsString("'/getting-started'", $content);
        $this->assertStringContainsString("view('onboarding')", $content);
        $this->assertStringContainsString("->name('onboarding.client')", $content);
        // The client flow must NOT claim the /onboarding URI.
        $this->assertStringNotContainsString("Route::get('/onboarding'", $content);
    }

    // =================================================================
    // Wizard
    // =================================================================

    #[Test]
    public function onboarding_wizard_persists_each_step()
    {
        $content = file_get_contents($this->basePath() . '/app/Http/Livewire/OnboardingWizard.php');
        $this->assertStringContainsString('function saveProfile', $content);
        $this->assertStringContainsString('function saveStructure', $content);
        $this->assertStringContainsString('function sendInvites', $content);
        $this->assertStringContainsString('function finish', $content);
        $this->assertStringContainsString('markOnboardingComplete', $content);
        $this->assertStringContainsString('Department::withoutCompanyScope()', $content);
        $this->assertStringContainsString('Location::withoutCompanyScope()', $content);
    }

    #[Test]
    public function onboarding_wizard_view_has_all_steps()
    {
        $content = file_get_contents($this->basePath() . '/resources/views/livewire/onboarding-wizard.blade.php');
        $this->assertStringContainsString('wire:click="saveProfile"', $content);
        $this->assertStringContainsString('wire:click="saveStructure"', $content);
        $this->assertStringContainsString('wire:click="sendInvites"', $content);
        $this->assertStringContainsString('wire:click="finish"', $content);
    }

    // =================================================================
    // Welcome email
    // =================================================================

    #[Test]
    public function welcome_email_mentions_first_login_setup()
    {
        $content = file_get_contents($this->basePath() . '/app/Notifications/WelcomeNotification.php');
        $this->assertStringContainsString('first login', $content);
    }

    // =================================================================
    // Helpers
    // =================================================================

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function modelPath(string $filename): string
    {
        return $this->basePath() . '/app/Modules/Hr/Models/' . $filename;
    }

    private function migrationPath(string $filename): string
    {
        return $this->basePath() . '/database/migrations/' . $filename;
    }
}
