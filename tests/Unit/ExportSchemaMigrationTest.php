<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the exports.company_id migration ordering fix.
 *
 * The original add_company_id migration sorts before create_exports_table
 * (string compare '2026_09_20' < '2026_1'), so its hasTable guard skipped it
 * and the column was never added on tenant DBs.
 */
class ExportSchemaMigrationTest extends TestCase
{
    #[Test]
    public function create_exports_table_includes_company_id()
    {
        $migration = $this->readLibrary('Database/Migrations/2026_1_create_exports_table.php');

        $this->assertStringContainsString("->unsignedBigInteger('company_id')", $migration);
    }

    #[Test]
    public function a_repair_migration_adds_company_id_when_missing()
    {
        $migration = $this->readLibrary('Database/Migrations/2027_01_02_000001_add_company_id_to_exports_table_if_missing.php');

        $this->assertStringContainsString("Schema::hasTable('exports')", $migration);
        $this->assertStringContainsString("Schema::hasColumn('exports', 'company_id')", $migration);
        $this->assertStringContainsString("->unsignedBigInteger('company_id')", $migration);
    }

    #[Test]
    public function tenant_migrations_run_on_deploy_and_on_provisioning()
    {
        $command = $this->read('app/Console/Commands/TenantsSeed.php');
        $this->assertStringContainsString('TenantMigrator::migrate($dbName)', $command);
        $this->assertStringContainsString('use App\Support\TenantMigrator;', $command);

        $job = $this->read('app/Jobs/ProvisionAccount.php');
        $this->assertStringContainsString('TenantMigrator::migrate($databaseName)', $job);

        $this->assertFileExists($this->basePath() . '/app/Support/TenantMigrator.php');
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

    private function readLibrary(string $relativePath): string
    {
        $path = dirname($this->basePath(), 1) . '/ui-library/' . $relativePath;
        $this->assertFileExists($path);

        return file_get_contents($path);
    }
}
