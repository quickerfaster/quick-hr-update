<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the signup, onboarding, and billing models and configs.
 *
 * Does NOT boot Laravel — loads config files and verifies
 * model/migration structure via file existence checks.
 */
class SignupOnboardingTest extends TestCase
{
    // =================================================================
    // Plan Model & Migration
    // =================================================================

    #[Test]
    public function plan_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_10_000001_create_plans_table.php')
        );
    }

    #[Test]
    public function plan_model_exists()
    {
        $this->assertFileExists(
            $this->modelPath('Plan.php')
        );
    }

    #[Test]
    public function plan_seeder_exists()
    {
        $this->assertFileExists(
            $this->seederPath('PlanSeeder.php')
        );
    }

    #[Test]
    public function plan_seeder_has_three_plans()
    {
        $content = file_get_contents($this->seederPath('PlanSeeder.php'));
        $this->assertStringContainsString('starter', $content);
        $this->assertStringContainsString('professional', $content);
        $this->assertStringContainsString('enterprise', $content);
    }

    #[Test]
    public function plan_seeder_has_per_employee_pricing()
    {
        $content = file_get_contents($this->seederPath('PlanSeeder.php'));
        $this->assertStringContainsString('price_per_employee', $content);
        $this->assertStringContainsString('min_employees', $content);
    }

    #[Test]
    public function plan_seeder_starter_is_500_per_employee()
    {
        $content = file_get_contents($this->seederPath('PlanSeeder.php'));
        $this->assertStringContainsString("'price_per_employee' => 500", $content);
    }

    #[Test]
    public function plan_seeder_professional_is_1000_per_employee()
    {
        $content = file_get_contents($this->seederPath('PlanSeeder.php'));
        $this->assertStringContainsString("'price_per_employee' => 1000", $content);
    }

    #[Test]
    public function per_employee_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_11_000001_add_per_employee_pricing_to_plans.php')
        );
    }

    // =================================================================
    // SignupRequest Model & Migration
    // =================================================================

    #[Test]
    public function signup_request_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_10_000002_create_signup_requests_table.php')
        );
    }

    #[Test]
    public function signup_request_model_exists()
    {
        $this->assertFileExists(
            $this->modelPath('SignupRequest.php')
        );
    }

    #[Test]
    public function signup_request_has_required_fields()
    {
        $content = file_get_contents($this->migrationPath('2026_12_10_000002_create_signup_requests_table.php'));
        $required = ['company_name', 'subdomain', 'company_email', 'admin_name', 'admin_email', 'admin_password', 'status'];
        foreach ($required as $field) {
            $this->assertStringContainsString($field, $content, "Missing field: {$field}");
        }
    }

    // =================================================================
    // Subscription Model & Migration
    // =================================================================

    #[Test]
    public function subscription_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_10_000003_create_subscriptions_table.php')
        );
    }

    #[Test]
    public function subscription_model_exists()
    {
        $this->assertFileExists(
            $this->modelPath('Subscription.php')
        );
    }

    // =================================================================
    // Invoice Model & Migration
    // =================================================================

    #[Test]
    public function invoice_migration_exists()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_10_000004_create_invoices_table.php')
        );
    }

    #[Test]
    public function invoice_model_exists()
    {
        $this->assertFileExists(
            $this->modelPath('Invoice.php')
        );
    }

    #[Test]
    public function invoice_auto_generates_number()
    {
        $content = file_get_contents($this->modelPath('Invoice.php'));
        $this->assertStringContainsString('INV-', $content, 'Invoice should auto-generate INV- number');
    }

    // =================================================================
    // Livewire Components
    // =================================================================

    #[Test]
    public function signup_wizard_component_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/app/Http/Livewire/SignupWizard.php'
        );
    }

    #[Test]
    public function onboarding_wizard_component_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/app/Http/Livewire/OnboardingWizard.php'
        );
    }

    #[Test]
    public function signup_wizard_has_trial_days()
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/app/Http/Livewire/SignupWizard.php');
        $this->assertStringContainsString('trialDays', $content);
        $this->assertStringContainsString('14', $content);
    }

    // =================================================================
    // Blade Views
    // =================================================================

    #[Test]
    public function landing_page_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/resources/views/landing.blade.php'
        );
    }

    #[Test]
    public function signup_wizard_view_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/resources/views/livewire/signup-wizard.blade.php'
        );
    }

    #[Test]
    public function onboarding_wizard_view_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/resources/views/livewire/onboarding-wizard.blade.php'
        );
    }

    #[Test]
    public function guest_layout_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/resources/views/layouts/guest.blade.php'
        );
    }

    // =================================================================
    // Payment Integration
    // =================================================================

    #[Test]
    public function paystack_service_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/app/Services/Payments/PaystackService.php'
        );
    }

    #[Test]
    public function payment_webhook_controller_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/app/Http/Controllers/PaymentWebhookController.php'
        );
    }

    #[Test]
    public function paystack_config_in_services()
    {
        $config = require dirname(__DIR__, 2) . '/config/services.php';
        $this->assertArrayHasKey('paystack', $config);
        $this->assertArrayHasKey('public_key', $config['paystack']);
        $this->assertArrayHasKey('secret_key', $config['paystack']);
    }

    // =================================================================
    // Welcome Notification
    // =================================================================

    #[Test]
    public function welcome_notification_exists()
    {
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/app/Notifications/WelcomeNotification.php'
        );
    }

    // =================================================================
    // Routes
    // =================================================================

    #[Test]
    public function signup_route_exists()
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/routes/web.php');
        $this->assertStringContainsString('/signup', $content);
        $this->assertStringContainsString("view('signup')", $content);
    }

    #[Test]
    public function onboarding_route_exists()
    {
        // The client onboarding flow lives at /getting-started; the /onboarding
        // URI belongs to the HR employee-onboarding wizard (hr.onboarding.wizard).
        $content = file_get_contents(dirname(__DIR__, 2) . '/routes/web.php');
        $this->assertStringContainsString('/getting-started', $content);
        $this->assertStringContainsString("view('onboarding')", $content);
        $this->assertStringContainsString('onboarding.client', $content);
    }

    #[Test]
    public function paystack_webhook_route_exists()
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/routes/web.php');
        $this->assertStringContainsString('/webhooks/paystack', $content);
    }

    // =================================================================
    // Landing Page Content
    // =================================================================

    #[Test]
    public function landing_page_has_pricing_tiers()
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/resources/views/landing.blade.php');
        $this->assertStringContainsString('Starter', $content);
        $this->assertStringContainsString('Professional', $content);
        $this->assertStringContainsString('Enterprise', $content);
    }

    #[Test]
    public function landing_page_has_signup_link()
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/resources/views/landing.blade.php');
        $this->assertStringContainsString('/signup', $content);
    }

    // =================================================================
    // Helpers
    // =================================================================

    private function migrationPath(string $filename): string
    {
        return dirname(__DIR__, 2) . '/database/migrations/' . $filename;
    }

    private function modelPath(string $filename): string
    {
        return dirname(__DIR__, 2) . '/app/Models/' . $filename;
    }

    private function seederPath(string $filename): string
    {
        return dirname(__DIR__, 2) . '/database/seeders/' . $filename;
    }
}
