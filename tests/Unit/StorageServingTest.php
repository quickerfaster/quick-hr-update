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

    #[Test]
    public function tenant_storage_path_resolver_is_registered_and_used()
    {
        $provider = $this->read('app/Providers/AppServiceProvider.php');
        $resolver = $this->read('app/Support/TenantStoragePathResolver.php');
        $builder = $this->read('app/Support/TenantStoragePath.php');

        $this->assertStringContainsString("'ui-library.storage.path_resolver'", $provider);
        $this->assertStringContainsString('TenantStoragePathResolver::class', $provider);

        $this->assertStringContainsString('implements StoragePathResolver', $resolver);
        $this->assertStringContainsString('TenantStoragePath::build', $resolver);

        $this->assertStringContainsString('tenants', $builder);
        $this->assertStringContainsString('companies', $builder);
        $this->assertStringContainsString('employees', $builder);

        // App upload sites must use the resolver.
        $this->assertStringContainsString(
            'TenantStoragePathResolver::class',
            $this->read('app/Modules/Hr/Http/Livewire/Onboarding/Steps/Step4Documents.php')
        );
        $this->assertStringContainsString(
            'TenantStoragePathResolver::class',
            $this->read('app/Modules/Loans/Http/Livewire/LoanRequestForm.php')
        );
        $this->assertStringContainsString(
            'TenantStoragePathResolver::class',
            $this->read('app/Modules/Hr/Models/Employee.php')
        );
        $this->assertStringContainsString(
            'TenantStoragePathResolver::class',
            $this->read('app/Modules/Policies/Models/CompanyPolicy.php')
        );
        $this->assertStringContainsString(
            'TenantStoragePathResolver::class',
            $this->read('app/Modules/Leave/Models/LeaveRequest.php')
        );
        $this->assertStringContainsString(
            'TenantStoragePathResolver::class',
            $this->read('app/Modules/Loans/Models/Loan.php')
        );
    }

    #[Test]
    public function library_storage_path_resolver_contract_is_available()
    {
        $this->assertTrue(
            interface_exists(\QuickerFaster\UILibrary\Contracts\StoragePathResolver::class),
            'Library StoragePathResolver contract must be autoloadable'
        );
        $this->assertTrue(
            class_exists(\QuickerFaster\UILibrary\Support\StoragePath::class),
            'Library StoragePath helper must be autoloadable'
        );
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
