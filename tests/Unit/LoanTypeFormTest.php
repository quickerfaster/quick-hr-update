<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the Loan Type form's Company selector and the global tenant-scoped
 * company_id fallback (All Companies mode).
 *
 * Structure/content checks only — no Laravel boot.
 */
class LoanTypeFormTest extends TestCase
{
    #[Test]
    public function loan_type_config_declares_a_company_selector()
    {
        $config = $this->read('app/Modules/Loans/Data/loan_type.php');

        $this->assertStringContainsString("'company_id' => [", $config);
        $this->assertStringContainsString("'field_type' => 'select'", $config);
        $this->assertStringContainsString("'label' => 'Company'", $config);
        $this->assertStringContainsString("'validation' => 'required|integer|exists:companies,id'", $config);
        $this->assertStringContainsString("'foreign_key' => 'company_id'", $config);
    }

    #[Test]
    public function loan_type_config_places_company_id_in_a_field_group()
    {
        $config = $this->read('app/Modules/Loans/Data/loan_type.php');

        $this->assertStringContainsString("'loan_type_company' => [", $config);
        $this->assertStringContainsString("'0' => 'company_id'", $config);
    }

    #[Test]
    public function app_provider_registers_default_company_fallback_for_tenant_models()
    {
        $provider = $this->read('app/Providers/AppServiceProvider.php');

        $this->assertStringContainsString('registerDefaultCompanyFallback', $provider);
        $this->assertStringContainsString('HasCompanyScope::class', $provider);
        $this->assertStringContainsString('Model::creating', $provider);
        $this->assertStringContainsString("session(config('ui-library.tenancy.session_key', 'current_company_id')", $provider);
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
