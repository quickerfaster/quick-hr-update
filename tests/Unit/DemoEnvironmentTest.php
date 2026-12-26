<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the database pool UI, demo→signup conversion, and the shared
 * demo environment (Tasks 1–3 of the session-continuation handoff).
 *
 * Does NOT boot Laravel — verifies structure via file existence and
 * content checks, matching the TenantMiddlewareTest approach.
 */
class DemoEnvironmentTest extends TestCase
{
    // =================================================================
    // Task 1: Database Pool UI
    // =================================================================

    #[Test]
    public function database_pool_controller_exists()
    {
        $this->assertFileExists(
            $this->controllerPath('DatabasePoolController.php')
        );
    }

    #[Test]
    public function database_pool_controller_has_index_and_add_methods()
    {
        $content = file_get_contents($this->controllerPath('DatabasePoolController.php'));
        $this->assertStringContainsString('function index', $content);
        $this->assertStringContainsString('function add', $content);
    }

    #[Test]
    public function database_pool_controller_does_not_create_physical_databases()
    {
        // cPanel constraint: the MySQL user lacks CREATE DATABASE privilege.
        // The controller must only register pre-created databases — it must
        // never execute CREATE DATABASE SQL itself.
        $content = file_get_contents($this->controllerPath('DatabasePoolController.php'));
        $this->assertStringNotContainsString('CREATE DATABASE IF NOT EXISTS', $content);
        $this->assertStringNotContainsString('DB::statement', $content);
        $this->assertStringContainsString('does NOT create physical', $content);
    }

    #[Test]
    public function database_pool_view_exists()
    {
        $this->assertFileExists(
            $this->viewPath('admin/database-pool.blade.php')
        );
    }

    #[Test]
    public function database_pool_view_has_low_pool_warning_and_sql_helper()
    {
        $content = file_get_contents($this->viewPath('admin/database-pool.blade.php'));
        $this->assertStringContainsString('Low database pool', $content);
        $this->assertStringContainsString('CREATE DATABASE IF NOT EXISTS', $content);
        $this->assertStringContainsString('Add to Pool', $content);
    }

    #[Test]
    public function database_pool_routes_are_registered_with_permission()
    {
        // The routes live in the library's System routes file (BEFORE the
        // /{module}/{view}/{id?} catch-all), so they aren't swallowed by it.
        $content = file_get_contents($this->librarySystemRoutesPath());
        $this->assertStringContainsString("'/system/database-pool'", $content);
        $this->assertStringContainsString("'/system/database-pool/add'", $content);
        $this->assertStringContainsString('can:manage_database_pool', $content);
    }

    #[Test]
    public function database_pool_model_has_pool_helpers()
    {
        $content = file_get_contents($this->modelPath('DatabasePool.php'));
        $this->assertStringContainsString('function company', $content);
        $this->assertStringContainsString('assignedCount', $content);
        $this->assertStringContainsString('suggestNextNames', $content);
    }

    // =================================================================
    // Task 2: Demo → Signup Conversion
    // =================================================================

    #[Test]
    public function signup_request_has_converted_status_and_convert_method()
    {
        $content = file_get_contents($this->modelPath('SignupRequest.php'));
        $this->assertStringContainsString("STATUS_CONVERTED = 'converted'", $content);
        $this->assertStringContainsString('function convertToSignup', $content);
        $this->assertStringContainsString('ProvisionAccount::dispatch', $content);
    }

    #[Test]
    public function convert_route_is_registered_in_library_system_routes()
    {
        $content = file_get_contents($this->librarySystemRoutesPath());
        $this->assertStringContainsString("'/system/signup-requests/{id}/convert'", $content);
        $this->assertStringContainsString('convertToSignup', $content);
    }

    #[Test]
    public function demo_requests_cannot_be_approved_directly()
    {
        // Approving a demo request would crash (no plan_id → NOT NULL
        // subscriptions.plan_id). The approve route must reject demos and
        // the view must not show an Approve button for them.
        $routes = file_get_contents($this->librarySystemRoutesPath());
        $this->assertStringContainsString('must be converted to an account', $routes);

        $view = file_get_contents($this->viewPath('admin/signup-requests.blade.php'));
        // Demo branch shows Convert; non-demo branch shows Approve.
        $this->assertStringContainsString("status === 'pending' && \$req->source === 'demo'", $view);
        $this->assertStringContainsString('/convert', $view);
    }

    #[Test]
    public function provisioning_guards_against_null_plan_id()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        // Subscription creation must be conditional on a plan being present.
        $this->assertStringContainsString('if ($signup->plan_id)', $content);
    }

    #[Test]
    public function converted_signup_starts_as_processing()
    {
        // The converted signup is provisioned immediately, so it must be
        // created 'processing' (not 'pending') — otherwise it shows an
        // actionable Approve button while already being built.
        $content = file_get_contents($this->modelPath('SignupRequest.php'));
        $this->assertStringContainsString("'status' => self::STATUS_PROCESSING", $content);
    }

    #[Test]
    public function converted_signups_show_a_converted_source_badge()
    {
        $view = file_get_contents($this->viewPath('admin/signup-requests.blade.php'));
        $this->assertStringContainsString('$req->converted_from_id', $view);
    }

    #[Test]
    public function signup_request_has_processing_status()
    {
        $content = file_get_contents($this->modelPath('SignupRequest.php'));
        $this->assertStringContainsString("STATUS_PROCESSING = 'processing'", $content);
        $this->assertStringContainsString('function isProcessing', $content);
    }

    #[Test]
    public function approve_and_convert_atomically_claim_the_request()
    {
        // Both routes must atomically flip pending → processing so a rapid
        // double-click cannot dispatch the job twice.
        $content = file_get_contents($this->librarySystemRoutesPath());
        $this->assertStringContainsString("->where('status', 'pending')", $content);
        $this->assertStringContainsString("->update(['status' => 'processing'])", $content);
        $this->assertStringContainsString('already being processed', $content);
    }

    #[Test]
    public function provision_account_is_unique_and_idempotent()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        $this->assertStringContainsString('ShouldBeUnique', $content);
        $this->assertStringContainsString('function uniqueId', $content);
        $this->assertStringContainsString('request already finalised', $content);
    }

    #[Test]
    public function signup_requests_view_has_convert_button_and_converted_tab()
    {
        $content = file_get_contents($this->viewPath('admin/signup-requests.blade.php'));
        $this->assertStringContainsString('/convert', $content);
        $this->assertStringContainsString('Converted', $content);
        $this->assertStringContainsString('plan_id', $content);
    }

    #[Test]
    public function lead_notification_links_to_system_routes()
    {
        $content = file_get_contents($this->notificationPath('LeadNotification.php'));
        $this->assertStringContainsString('/system/signup-requests?source=', $content);
        $this->assertStringNotContainsString('/admin/signup-requests', $content);
    }

    #[Test]
    public function app_notifications_do_not_use_laravels_database_channel()
    {
        // The library owns the `notifications` table (bigint id + custom
        // columns) for its own NotificationService. Laravel's built-in
        // `database` channel forces a UUID id and breaks that table
        // (SQLSTATE 01000: Data truncated for column 'id'). App
        // notifications must be mail-only.
        foreach (['LeadNotification.php', 'RefundApprovalRequest.php'] as $file) {
            $content = file_get_contents($this->notificationPath($file));
            $this->assertStringContainsString("return ['mail'];", $content, "{$file} must be mail-only");
            $this->assertStringNotContainsString("'database'", $content, "{$file} must not use Laravel's database channel");
        }
    }

    #[Test]
    public function lead_notification_config_has_roles_and_emails()
    {
        $content = file_get_contents($this->configPath('tenancy.php'));
        $this->assertStringContainsString("'lead_notification_roles'", $content);
        $this->assertStringContainsString("'lead_notification_emails'", $content);
        $this->assertStringContainsString('TENANCY_LEAD_NOTIFICATION_EMAILS', $content);
    }

    #[Test]
    public function lead_notifier_supports_roles_and_raw_emails()
    {
        $content = file_get_contents($this->basePath() . '/app/Services/LeadNotifier.php');
        $this->assertStringContainsString('lead_notification_roles', $content);
        $this->assertStringContainsString('lead_notification_emails', $content);
        $this->assertStringContainsString("Notification::route('mail'", $content);
    }

    #[Test]
    public function trial_signup_and_demo_notify_leads()
    {
        $wizard = file_get_contents($this->basePath() . '/app/Http/Livewire/SignupWizard.php');
        $this->assertStringContainsString('LeadNotifier', $wizard);

        $demo = file_get_contents($this->basePath() . '/app/Http/Livewire/DemoRequestForm.php');
        $this->assertStringContainsString('LeadNotifier', $demo);
    }

    // =================================================================
    // Task 3: Shared Demo Environment
    // =================================================================

    #[Test]
    public function tenancy_config_has_demo_keys()
    {
        $content = file_get_contents($this->configPath('tenancy.php'));
        $this->assertStringContainsString("'demo_subdomain'", $content);
        $this->assertStringContainsString("'demo_database'", $content);
    }

    #[Test]
    public function leads_are_bound_to_the_central_database()
    {
        // A demo/signup submitted on a tenant subdomain must still land in the
        // main DB — ResolveTenant switches the default connection otherwise.
        $signup = file_get_contents($this->modelPath('SignupRequest.php'));
        $this->assertStringContainsString("\$connection = 'central'", $signup);

        $plan = file_get_contents($this->modelPath('Plan.php'));
        $this->assertStringContainsString("\$connection = 'central'", $plan);

        $notifier = file_get_contents($this->basePath() . '/app/Services/LeadNotifier.php');
        $this->assertStringContainsString("User::on('central')", $notifier);

        $db = file_get_contents($this->configPath('database.php'));
        $this->assertStringContainsString("'central' =>", $db);
    }

    #[Test]
    public function demo_access_can_be_sent_manually()
    {
        // Shared demo credentials are delivered by a Sales-triggered action,
        // NOT on the public form.
        $this->assertFileExists($this->controllerPath('DemoAccessController.php'));
        $this->assertFileExists($this->notificationPath('DemoAccessNotification.php'));

        $routes = file_get_contents($this->librarySystemRoutesPath());
        $this->assertStringContainsString("'/system/signup-requests/{id}/send-demo-access'", $routes);

        $view = file_get_contents($this->viewPath('admin/signup-requests.blade.php'));
        $this->assertStringContainsString('send-demo-access', $view);

        $config = file_get_contents($this->configPath('tenancy.php'));
        $this->assertStringContainsString("'demo_access_email'", $config);
        $this->assertStringContainsString("'demo_access_password'", $config);
    }

    #[Test]
    public function demo_access_is_blocked_after_conversion()
    {
        // Once converted the client has their own account, so the shared
        // demo sandbox login must not be sent again.
        $controller = file_get_contents($this->controllerPath('DemoAccessController.php'));
        $this->assertStringContainsString('isConverted', $controller);

        $view = file_get_contents($this->viewPath('admin/signup-requests.blade.php'));
        $this->assertStringContainsString("\$req->status !== 'converted'", $view);
    }

    #[Test]
    public function lead_workflow_is_documented_and_surfaced_in_app()
    {
        // User-facing guide
        $this->assertFileExists($this->basePath() . '/docs/user/sales/README.md');

        // In-app "How this works" panel on the signup-requests page
        $view = file_get_contents($this->viewPath('admin/signup-requests.blade.php'));
        $this->assertStringContainsString('How this works', $view);
        $this->assertStringContainsString('Send Demo Access', $view);
    }

    #[Test]
    public function resolve_tenant_routes_demo_subdomain_via_config()
    {
        $content = file_get_contents($this->middlewarePath('ResolveTenant.php'));
        $this->assertStringContainsString("config('tenancy.demo_subdomain')", $content);
        $this->assertStringContainsString("config('tenancy.demo_database')", $content);
    }

    #[Test]
    public function reset_demo_database_job_exists()
    {
        $this->assertFileExists($this->jobPath('ResetDemoDatabase.php'));
    }

    #[Test]
    public function reset_demo_database_job_drops_migrates_and_seeds()
    {
        $content = file_get_contents($this->jobPath('ResetDemoDatabase.php'));
        $this->assertStringContainsString('dropAllTables', $content);
        $this->assertStringContainsString('ensureDatabaseExists', $content);
        $this->assertStringContainsString('DemoDataSeeder', $content);
    }

    #[Test]
    public function demo_data_seeder_exists_with_demo_credentials()
    {
        $content = file_get_contents($this->seederPath('DemoDataSeeder.php'));
        $this->assertStringContainsString('demo@widelyhr.com', $content);
        $this->assertStringContainsString("Hash::make('demo123')", $content);
        $this->assertStringContainsString('company_admin', $content);
    }

    #[Test]
    public function demo_seeder_supports_multi_company_group()
    {
        // A parent + subsidiaries + a second, company-scoped demo login, so
        // the company switcher and per-company isolation can be demonstrated.
        $seeder = file_get_contents($this->seederPath('DemoDataSeeder.php'));
        $this->assertStringContainsString('seedSubsidiaries', $seeder);
        $this->assertStringContainsString('createScopedDemoManager', $seeder);
        $this->assertStringContainsString('demo.manager@widelyhr.com', $seeder);
        $this->assertStringContainsString('hr_manager', $seeder);

        $config = file_get_contents($this->configPath('tenancy.php'));
        $this->assertStringContainsString("'demo_multi_company'", $config);
    }

    #[Test]
    public function demo_reset_is_scheduled_weekly()
    {
        $content = file_get_contents($this->routesPath('console.php'));
        $this->assertStringContainsString('ResetDemoDatabase', $content);
        $this->assertStringContainsString('->weekly()', $content);
        $this->assertStringContainsString('->sundays()', $content);
    }

    #[Test]
    public function demo_reset_on_demand_command_exists()
    {
        $path = $this->basePath() . '/app/Console/Commands/ResetDemoCommand.php';
        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertStringContainsString('demo:reset', $content);
        $this->assertStringContainsString('ResetDemoDatabase', $content);
    }

    #[Test]
    public function demo_reset_has_a_web_trigger_for_cli_less_hosts()
    {
        // Shared cPanel often has no CLI — expose the reset via a web route.
        $this->assertFileExists($this->controllerPath('DemoResetController.php'));

        $routes = file_get_contents($this->librarySystemRoutesPath());
        $this->assertStringContainsString("'/system/demo/reset'", $routes);
        $this->assertStringContainsString('DemoResetController', $routes);

        $view = file_get_contents($this->viewPath('admin/database-pool.blade.php'));
        $this->assertStringContainsString('/system/demo/reset', $view);
    }

    // =================================================================
    // Onboarding emails (trial vs demo-converted)
    // =================================================================

    #[Test]
    public function signup_request_tracks_demo_conversion()
    {
        $content = file_get_contents($this->modelPath('SignupRequest.php'));
        $this->assertStringContainsString("'converted_from_id'", $content);
        $this->assertStringContainsString('function wasConvertedFromDemo', $content);
        $this->assertStringContainsString('function convertedFrom', $content);
    }

    #[Test]
    public function migration_adds_converted_from_id()
    {
        $this->assertFileExists(
            $this->migrationPath('2026_12_20_000001_add_converted_from_id_to_signup_requests_table.php')
        );
    }

    #[Test]
    public function welcome_notification_is_source_aware()
    {
        $content = file_get_contents($this->notificationPath('WelcomeNotification.php'));
        $this->assertStringContainsString('adminProvisioned', $content);
        $this->assertStringContainsString('setPasswordUrl', $content);
        // Two distinct flavours
        $this->assertStringContainsString('set your password', strtolower($content));
        $this->assertStringContainsString('password you chose', $content);
    }

    #[Test]
    public function provision_account_creates_tenant_password_link_for_converted()
    {
        $content = file_get_contents($this->jobPath('ProvisionAccount.php'));
        $this->assertStringContainsString('createTenantPasswordResetLink', $content);
        $this->assertStringContainsString('wasConvertedFromDemo', $content);
        $this->assertStringContainsString('password_reset_tokens', $content);
    }

    // =================================================================
    // Helpers
    // =================================================================

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function controllerPath(string $filename): string
    {
        return $this->basePath() . '/app/Http/Controllers/' . $filename;
    }

    private function modelPath(string $filename): string
    {
        return $this->basePath() . '/app/Models/' . $filename;
    }

    private function jobPath(string $filename): string
    {
        return $this->basePath() . '/app/Jobs/' . $filename;
    }

    private function middlewarePath(string $filename): string
    {
        return $this->basePath() . '/app/Http/Middleware/' . $filename;
    }

    private function notificationPath(string $filename): string
    {
        return $this->basePath() . '/app/Notifications/' . $filename;
    }

    private function viewPath(string $filename): string
    {
        return $this->basePath() . '/resources/views/' . $filename;
    }

    private function routesPath(string $filename): string
    {
        return $this->basePath() . '/routes/' . $filename;
    }

    private function configPath(string $filename): string
    {
        return $this->basePath() . '/config/' . $filename;
    }

    private function seederPath(string $filename): string
    {
        return $this->basePath() . '/database/seeders/' . $filename;
    }

    private function migrationPath(string $filename): string
    {
        return $this->basePath() . '/database/migrations/' . $filename;
    }

    /**
     * The UI Library is installed via a Composer path repository, so it is
     * always available under vendor/ (symlinked or mirrored). Resolve it
     * there first, then fall back to a sibling checkout for either the
     * Windows layout (C:\Projects\Laravel\ui-library) or the legacy macOS
     * layout (…/Projects/Libraries/ui-library).
     */
    private function librarySystemRoutesPath(): string
    {
        $candidates = [
            $this->basePath() . '/vendor/quicker-faster/ui-library/src/Core/System/Routes/web.php',
            dirname(__DIR__, 3) . '/ui-library/src/Core/System/Routes/web.php',
            dirname(__DIR__, 4) . '/Libraries/ui-library/src/Core/System/Routes/web.php',
        ];

        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return $candidates[0];
    }
}
