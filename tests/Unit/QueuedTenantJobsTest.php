<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the tenant-aware queued export/import jobs and the DataTable Import
 * menu visibility.
 *
 * Structure/content checks only — no Laravel boot.
 */
class QueuedTenantJobsTest extends TestCase
{
    #[Test]
    public function tenant_aware_job_trait_exists_and_switches_connection()
    {
        $trait = $this->readLibrary('src/Jobs/Concerns/TenantAwareJob.php');

        $this->assertStringContainsString('trait TenantAwareJob', $trait);
        $this->assertStringContainsString('protected function captureTenantDatabase(): void', $trait);
        $this->assertStringContainsString('protected function switchToTenantDatabase(): void', $trait);
        $this->assertStringContainsString('public function middleware(): array', $trait);
        $this->assertStringContainsString("Config::set('database.connections.mysql.database'", $trait);
    }

    #[Test]
    public function switch_tenant_middleware_restores_the_previous_connection()
    {
        $middleware = $this->readLibrary('src/Jobs/Middleware/SwitchTenantDatabase.php');

        $this->assertStringContainsString('class SwitchTenantDatabase', $middleware);
        $this->assertStringContainsString('try {', $middleware);
        $this->assertStringContainsString('} finally {', $middleware);
        $this->assertStringContainsString("\$next(\$job)", $middleware);
    }

    #[Test]
    public function export_and_import_jobs_are_tenant_aware()
    {
        $jobs = [
            'src/Jobs/GenerateExport.php',
            'src/Jobs/ExportChunk.php',
            'src/Jobs/FinalizeExportZip.php',
            'src/Jobs/ProcessImport.php',
            'src/Jobs/ProcessImportChunk.php',
        ];

        foreach ($jobs as $job) {
            $content = $this->readLibrary($job);

            $this->assertStringContainsString('use QuickerFaster\UILibrary\Jobs\Concerns\TenantAwareJob;', $content, $job);
            $this->assertStringContainsString('TenantAwareJob;', $content, $job);
            $this->assertStringContainsString('$this->captureTenantDatabase();', $content, $job);
            $this->assertStringContainsString('$this->switchToTenantDatabase();', $content, $job);
        }
    }

    #[Test]
    public function app_queues_exports_and_imports()
    {
        $config = $this->read('config/ui-library.php');

        $this->assertStringContainsString(
            "env('UI_LIBRARY_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync'))",
            $config
        );
    }

    #[Test]
    public function admin_user_config_exposes_the_import_menu()
    {
        $userConfig = $this->readLibrary('src/Core/Admin/Data/user.php');

        $this->assertStringContainsString("'import' => [", $userConfig);
        $this->assertStringContainsString("'0' => 'csv'", $userConfig);
    }

    #[Test]
    public function queue_retry_after_exceeds_the_longest_job_timeout()
    {
        // $tries = 1 on every export/import job, so a job that is re-delivered
        // while still running fails immediately. DB_QUEUE_RETRY_AFTER must
        // therefore stay above the longest job timeout.
        $longestTimeout = 0;

        foreach ([
            'src/Jobs/GenerateExport.php',
            'src/Jobs/ExportChunk.php',
            'src/Jobs/FinalizeExportZip.php',
            'src/Jobs/ProcessImport.php',
            'src/Jobs/ProcessImportChunk.php',
        ] as $job) {
            $content = $this->readLibrary($job);

            if (preg_match('/public \$timeout = (\d+);/', $content, $m)) {
                $longestTimeout = max($longestTimeout, (int) $m[1]);
            }
        }

        $this->assertSame(300, $longestTimeout, 'Longest export/import job timeout changed — re-check DB_QUEUE_RETRY_AFTER.');

        foreach ([
            '.env.example',
            'deploy/env.staging.example',
            'deploy/env.production.example',
        ] as $envFile) {
            $env = $this->read($envFile);

            $this->assertStringContainsString('DB_QUEUE_CONNECTION=central', $env, $envFile);
            $this->assertMatchesRegularExpression('/DB_QUEUE_RETRY_AFTER=(\d+)/', $env, $envFile);
            preg_match('/DB_QUEUE_RETRY_AFTER=(\d+)/', $env, $matches);

            $this->assertGreaterThan(
                $longestTimeout,
                (int) $matches[1],
                "{$envFile}: DB_QUEUE_RETRY_AFTER must exceed the {$longestTimeout}s job timeout."
            );
        }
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
