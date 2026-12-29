<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests cPanel shared-hosting database-name support.
 *
 * cPanel forces an account prefix on database names (e.g. widelyh_db-001).
 * The app stores/uses the FULL physical database name everywhere (no runtime
 * prefixing); these tests cover the config/validation/UX support around that:
 *   - tenancy.database_prefix config,
 *   - DatabasePool::databasePrefix() + suggestNextNames() prefixing,
 *   - pool validation allowing hyphens + MySQL's 64-char limit,
 *   - ResetDemoDatabase tolerating missing CREATE DATABASE privilege,
 *   - prefix-aware DatabasePoolSeeder,
 *   - dynamic pool UI placeholder + cPanel note.
 *
 * Does NOT boot Laravel — structure/config checks only.
 */
class CpanelDatabasePrefixTest extends TestCase
{
    #[Test]
    public function tenancy_config_has_database_prefix()
    {
        $content = file_get_contents($this->basePath() . '/config/tenancy.php');

        $this->assertStringContainsString("'database_prefix'", $content);
        $this->assertStringContainsString('TENANCY_DATABASE_PREFIX', $content);
        $this->assertStringContainsString('full', strtolower($content));
    }

    #[Test]
    public function database_pool_has_prefix_helper_and_uses_it_in_suggestions()
    {
        $content = file_get_contents($this->basePath() . '/app/Models/DatabasePool.php');

        $this->assertStringContainsString('function databasePrefix', $content);
        $this->assertStringContainsString("config('tenancy.database_prefix'", $content);
        $this->assertStringContainsString('static::databasePrefix()', $content);
        $this->assertStringContainsString("'client_'", $content);
        // Names already in the pool are compared as full physical names.
        $this->assertStringContainsString('in_array($candidate, $existing, true)', $content);
    }

    #[Test]
    public function pool_validation_allows_hyphens_and_enforces_length()
    {
        $content = file_get_contents($this->basePath() . '/app/Http/Controllers/DatabasePoolController.php');

        // cPanel names may contain hyphens (e.g. widelyh_db-001).
        $this->assertStringContainsString("'/^[a-zA-Z0-9_-]+$/'", $content);
        // MySQL database names are max 64 chars.
        $this->assertStringContainsString('strlen($name) > 64', $content);
        // The old underscore-only regex must be gone.
        $this->assertStringNotContainsString("'/^[a-zA-Z0-9_]+$/'", $content);
    }

    #[Test]
    public function demo_reset_tolerates_missing_create_database_privilege()
    {
        $content = file_get_contents($this->basePath() . '/app/Jobs/ResetDemoDatabase.php');

        $this->assertStringContainsString('function ensureDatabaseExists', $content);
        $this->assertStringContainsString('catch (\\Throwable $e)', $content);
        $this->assertStringContainsString("Log::warning('Could not ensure demo database exists", $content);
        // Still drops/rebuilds the demo DB.
        $this->assertStringContainsString('dropAllTables', $content);
    }

    #[Test]
    public function pool_seeder_is_prefix_aware()
    {
        $content = file_get_contents($this->basePath() . '/database/seeders/DatabasePoolSeeder.php');

        $this->assertStringContainsString('DatabasePool::databasePrefix()', $content);
        $this->assertStringContainsString("'client_'", $content);
        $this->assertStringContainsString('str_pad', $content);
    }

    #[Test]
    public function pool_view_mentions_prefix_hyphens_and_uses_suggested_placeholder()
    {
        $content = file_get_contents($this->basePath() . '/resources/views/admin/database-pool.blade.php');

        $this->assertStringContainsString('widelyh_db-001', $content);
        $this->assertStringContainsString('$suggestedNames[0]', $content);
        $this->assertStringContainsString('CREATE DATABASE IF NOT EXISTS `{{ $name }}`', $content);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }
}
