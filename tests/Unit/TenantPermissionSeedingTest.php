<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards tenant default seeding: module permission names, notification/email
 * templates and HR role permissions.
 *
 * Structure/content checks only — no Laravel boot.
 */
class TenantPermissionSeedingTest extends TestCase
{
    #[Test]
    public function tenant_seed_command_exists_with_expected_signature()
    {
        $command = $this->read('app/Console/Commands/TenantsSeed.php');

        $this->assertStringContainsString('class TenantsSeed extends Command', $command);
        $this->assertStringContainsString("'tenants:seed", $command);
        $this->assertStringContainsString("'tenants:seed-permissions'", $command);
        $this->assertStringContainsString('--with-roles', $command);
        $this->assertStringContainsString('TenantDefaultsSeeder::seed($withRoles)', $command);
        $this->assertStringContainsString("Config::set('database.connections.mysql.database', \$dbName)", $command);
    }

    #[Test]
    public function deploy_pipeline_seeds_tenant_defaults()
    {
        $cpanel = $this->read('.cpanel.yml');

        $this->assertStringContainsString('artisan tenants:seed --with-roles', $cpanel);
    }

    #[Test]
    public function provisioning_seeds_tenant_defaults_after_the_transaction()
    {
        $job = $this->read('app/Jobs/ProvisionAccount.php');

        // Captures the database name out of the transaction closure.
        $this->assertStringContainsString('function () use ($signup, &$databaseName)', $job);
        // Seeds after the transaction commits.
        $this->assertStringContainsString('$this->seedTenantDefaults($databaseName);', $job);
        $this->assertStringContainsString('protected function seedTenantDefaults(string $databaseName): void', $job);
        $this->assertStringContainsString('TenantDefaultsSeeder::seed(true)', $job);
    }

    #[Test]
    public function provisioning_seeding_is_failure_safe_and_restores_the_connection()
    {
        $job = $this->read('app/Jobs/ProvisionAccount.php');

        $this->assertStringContainsString("Log::warning('Tenant default seeding failed'", $job);
        $this->assertStringContainsString('} finally {', $job);
        $this->assertStringContainsString("config(['database.connections.mysql.database' => \$originalDatabase]);", $job);
    }

    #[Test]
    public function tenant_defaults_seeder_seeds_permissions_templates_and_roles()
    {
        $seeder = $this->read('database/seeders/TenantDefaultsSeeder.php');

        $this->assertStringContainsString('AccessControlPermissionService::seedPermissionNames()', $seeder);
        $this->assertStringContainsString('NotificationTemplateSeeder::class', $seeder);
        $this->assertStringContainsString('*NotificationTemplateSeeder.php', $seeder);
        $this->assertStringContainsString('HrRoleSeeder::class', $seeder);
        // Role assignment only fills empty roles so re-seeds never overwrite
        // per-tenant customisations.
        $this->assertStringContainsString("['onlyEmpty' => true]", $seeder);
    }

    #[Test]
    public function hr_role_seeder_can_preserve_existing_role_permissions()
    {
        $seeder = $this->read('app/Modules/Hr/Database/Seeders/HrRoleSeeder.php');

        $this->assertStringContainsString('public function run(bool $onlyEmpty = false): void', $seeder);
        $this->assertStringContainsString('$onlyEmpty && $role->permissions()->exists()', $seeder);
    }

    #[Test]
    public function production_seeder_also_seeds_notification_templates()
    {
        $seeder = $this->read('database/seeders/ProductionSeeder.php');

        $this->assertStringContainsString('TenantDefaultsSeeder::class', $seeder);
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
