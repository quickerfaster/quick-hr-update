<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the tenant prefix for private-disk working files (imports/exports).
 *
 * Structure/content checks only — no Laravel boot.
 */
class PrivateStoragePrefixTest extends TestCase
{
    #[Test]
    public function library_storage_path_exposes_private_prefix_helpers()
    {
        $storagePath = $this->readLibrary('src/Support/StoragePath.php');

        $this->assertStringContainsString('public static function privatePrefix(): string', $storagePath);
        $this->assertStringContainsString('public static function privatePath(string $relative): string', $storagePath);
        // Backward compatible: resolver may or may not expose privatePrefix().
        $this->assertStringContainsString("method_exists(\$instance, 'privatePrefix')", $storagePath);
    }

    #[Test]
    public function app_resolver_returns_a_tenant_private_prefix()
    {
        $resolver = $this->readApp('app/Support/TenantStoragePathResolver.php');

        $this->assertStringContainsString('public function privatePrefix(): string', $resolver);
        $this->assertStringContainsString("'tenants/' . TenantStoragePath::sanitize(\$database) . '/private'", $resolver);
    }

    #[Test]
    public function library_import_export_paths_are_tenant_prefixed()
    {
        $files = [
            'src/Jobs/ProcessImportChunk.php',
            'src/Jobs/GenerateExport.php',
            'src/Jobs/ExportChunk.php',
            'src/Jobs/FinalizeExportZip.php',
            'src/Http/Livewire/Imports/RecentImports.php',
            'src/Http/Livewire/Exports/RecentExports.php',
            'src/Http/Controllers/Exports/ExportController.php',
            'src/Http/Livewire/DataTables/ImportForm.php',
        ];

        foreach ($files as $file) {
            $content = $this->readLibrary($file);

            $this->assertStringContainsString(
                'StoragePath::privatePath(',
                $content,
                "{$file} should build private import/export paths through StoragePath::privatePath()"
            );
            // No raw imports/ or exports/ path literals left in the jobs/controllers.
            $this->assertStringNotContainsString('= "imports/', $content, $file);
            $this->assertStringNotContainsString('= "exports/', $content, $file);
            $this->assertStringNotContainsString("= 'exports/", $content, $file);
        }
    }

    private function appBase(): string
    {
        return dirname(__DIR__, 2);
    }

    private function libraryBase(): string
    {
        return dirname($this->appBase(), 1) . '/ui-library';
    }

    private function readApp(string $relativePath): string
    {
        return $this->read($this->appBase() . '/' . $relativePath);
    }

    private function readLibrary(string $relativePath): string
    {
        return $this->read($this->libraryBase() . '/' . $relativePath);
    }

    private function read(string $path): string
    {
        $this->assertFileExists($path);

        return file_get_contents($path);
    }
}
