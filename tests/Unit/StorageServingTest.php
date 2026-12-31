<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the public-storage serving fallback used on cPanel/LiteSpeed.
 *
 * The docroot `storage` symlink is the primary path, but LiteSpeed does not
 * follow symlinked trees on this host, so the app must serve
 * storage/app/public files through its own /storage/{path} route. Laravel's
 * built-in local-disk route must stay disabled so it cannot shadow it.
 *
 * Structure/content checks only — no Laravel boot.
 */
class StorageServingTest extends TestCase
{
    #[Test]
    public function local_disk_route_is_disabled()
    {
        $config = $this->read('config/filesystems.php');

        $this->assertStringContainsString("'local' => [", $config);
        $this->assertStringContainsString("'serve' => false", $config);
        $this->assertStringNotContainsString("'serve' => true", $config);
    }

    #[Test]
    public function public_storage_route_serves_the_public_disk()
    {
        $routes = $this->read('routes/web.php');

        $this->assertStringContainsString("Route::get('/storage/{path}'", $routes);
        $this->assertStringContainsString("Storage::disk('public')", $routes);
        $this->assertStringContainsString('response()->file($full)', $routes);
        $this->assertStringContainsString("abort_if(str_contains(\$path, '..'), 404)", $routes);
        $this->assertStringContainsString("->where('path', '.*')", $routes);
        $this->assertStringContainsString("->name('storage.public')", $routes);
    }

    #[Test]
    public function deploy_creates_livewire_temp_and_public_upload_directories()
    {
        $yml = $this->read('.cpanel.yml');

        $this->assertStringContainsString('storage/app/private/livewire-tmp', $yml);
        $this->assertStringContainsString('storage/app/public/uploads/hr.employee_profile', $yml);
        $this->assertStringContainsString('storage/app/public/documents', $yml);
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
