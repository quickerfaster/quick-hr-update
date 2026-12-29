<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for the Company Policy form in multi-company mode.
 *
 * A company_admin defaults to "All Companies" mode (session
 * current_company_id = 0), so DataTableForm does not auto-inject company_id.
 * Every other module's data config declares company_id as a field (and in a
 * field group) so the form shows a Company selector in that mode; the
 * Policies config must do the same, and the model keeps a safe fallback.
 *
 * Does NOT boot Laravel — structure/config checks only.
 */
class CompanyPolicyFormTest extends TestCase
{
    #[Test]
    public function policy_config_declares_company_id_field()
    {
        $config = $this->policyConfig();

        $this->assertArrayHasKey('company_id', $config['fieldDefinitions']);
        $field = $config['fieldDefinitions']['company_id'];

        $this->assertSame('select', $field['field_type']);
        $this->assertSame('belongsTo', $field['relationship']['type'] ?? null);
        $this->assertSame('company_id', $field['relationship']['foreign_key'] ?? null);
        $this->assertStringContainsString('required', $field['validation']);
    }

    #[Test]
    public function policy_config_placements_company_id_in_a_field_group()
    {
        $config = $this->policyConfig();

        $found = false;

        foreach ($config['fieldGroups'] as $group) {
            if (in_array('company_id', $group['fields'] ?? [], true)) {
                $found = true;
                break;
            }
        }

        $this->assertTrue(
            $found,
            'company_id must belong to a fieldGroup so it renders in All Companies mode'
        );
    }

    #[Test]
    public function policy_model_has_company_id_creating_fallback()
    {
        $content = file_get_contents(
            $this->basePath() . '/app/Modules/Policies/Models/CompanyPolicy.php'
        );

        $this->assertStringContainsString('protected static function booted', $content);
        $this->assertStringContainsString('static::creating', $content);
        $this->assertStringContainsString('resolveDefaultCompanyId', $content);
        $this->assertStringContainsString('auth()->user()', $content);
        $this->assertStringContainsString('current_company_id', $content);
        $this->assertStringContainsString("'company_id'", $content);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function policyConfig(): array
    {
        return require $this->basePath() . '/app/Modules/Policies/Data/company_policy.php';
    }
}
