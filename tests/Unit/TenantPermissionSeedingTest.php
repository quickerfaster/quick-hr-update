<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the tenant permission-seeding fix.
 *
 * Tenant provisioning creates roles but never seeded the module permission
 * names (including per-module `extra` permissions such as `clock_in`), which
 * made the AccessControlManager UI throw PermissionDoesNotExist (500) on
 * /admin/access-control-management.
 *
 * Structure/content checks only — no Laravel boot.
 */
class TenantPermissionSeedingTest extends TestCase
{
    #[Test]
    public function tenant_seed_permissions_command_exists_with_expected_signature()
    {
        $command = $this->read('app/Console/Commands/TenantsSeedPermissions.php');

        $this->assertStringContainsString('class TenantsSeedPermissions extends Command', $command);
        $this->assertStringContainsString("'tenants:seed-permissions", $command);
        $this->assertStringContainsString('AccessControlPermissionService::seedPermissionNames()', $command);
        $this->assertStringContainsString("Config::set('database.connections.mysql.database', \$dbName)", $command);
    }

    #[Test]
    public function deploy_pipeline_seeds_tenant_permissions()
    {
        $cpanel = $this->read('.cpanel.yml');

        $this->assertStringContainsString('artisan tenants:seed-permissions', $cpanel);
    }

    #[Test]
    public function provisioning_seeds_tenant_permissions_after_the_transaction()
    {
        $job = $this->read('app/Jobs/ProvisionAccount.php');

        // Captures the database name out of the transaction closure.
        $this->assertStringContainsString('function () use ($signup, &$databaseName)', $job);
        // Seeds after the transaction commits.
        $this->assertStringContainsString('$this->seedTenantPermissions($databaseName);', $job);
        $this->assertStringContainsString('protected function seedTenantPermissions(string $databaseName): void', $job);
        $this->assertStringContainsString('AccessControlPermissionService::seedPermissionNames()', $job);
    }

    #[Test]
    public function provisioning_seeding_is_failure_safe_and_restores_the_connection()
    {
        $job = $this->read('app/Jobs/ProvisionAccount.php');

        // Never throws — logs and continues.
        $this->assertStringContainsString("Log::warning('Tenant permission seeding failed'", $job);
        // Restores the central connection in a finally block.
        $this->assertStringContainsString('} finally {', $job);
        $this->assertStringContainsString("config(['database.connections.mysql.database' => \$originalDatabase]);", $job);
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
