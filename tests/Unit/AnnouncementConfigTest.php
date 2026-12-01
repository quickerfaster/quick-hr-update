<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests the announcement.php and whats_new.php data config structures.
 */
class AnnouncementConfigTest extends TestCase
{
    private array $announcementConfig;
    private array $whatsNewConfig;

    protected function setUp(): void
    {
        parent::setUp();

        // Resolve library path: try vendor first, then sibling directory
        $libPath = dirname(__DIR__, 2) . '/vendor/quickerfaster/ui-library/src/Core/Admin/Data';
        if (!is_dir($libPath)) {
            $libPath = dirname(__DIR__, 4) . '/Libraries/ui-library/src/Core/Admin/Data';
        }
        $this->announcementConfig = require $libPath . '/announcement.php';
        $this->whatsNewConfig = require $libPath . '/whats_new.php';
    }

    // -----------------------------------------------------------------
    // Announcement Config — Top-Level
    // -----------------------------------------------------------------

    #[Test]
    public function announcement_config_has_model()
    {
        $this->assertArrayHasKey('model', $this->announcementConfig);
        $this->assertStringContainsString('Announcement', $this->announcementConfig['model']);
    }

    #[Test]
    public function announcement_config_has_field_definitions()
    {
        $this->assertArrayHasKey('fieldDefinitions', $this->announcementConfig);
        $this->assertIsArray($this->announcementConfig['fieldDefinitions']);
    }

    #[Test]
    public function announcement_config_has_required_fields()
    {
        $fields = array_keys($this->announcementConfig['fieldDefinitions']);

        $this->assertContains('title', $fields);
        $this->assertContains('content', $fields);
        $this->assertContains('severity', $fields);
        $this->assertContains('is_active', $fields);
        $this->assertContains('starts_at', $fields);
        $this->assertContains('ends_at', $fields);
        $this->assertContains('target_roles', $fields);
        $this->assertContains('target_companies', $fields);
    }

    #[Test]
    public function announcement_config_has_link_url_field()
    {
        $this->assertArrayHasKey('link_url', $this->announcementConfig['fieldDefinitions']);
        $this->assertEquals('string', $this->announcementConfig['fieldDefinitions']['link_url']['field_type']);
        $this->assertTrue($this->announcementConfig['fieldDefinitions']['link_url']['fillable']);
    }

    #[Test]
    public function announcement_config_has_severity_options()
    {
        $severity = $this->announcementConfig['fieldDefinitions']['severity'];

        $this->assertEquals('select', $severity['field_type']);
        $this->assertArrayHasKey('options', $severity);
        $this->assertArrayHasKey('info', $severity['options']);
        $this->assertArrayHasKey('warning', $severity['options']);
        $this->assertArrayHasKey('critical', $severity['options']);
        $this->assertArrayHasKey('success', $severity['options']);
    }

    #[Test]
    public function announcement_config_has_field_groups()
    {
        $this->assertArrayHasKey('fieldGroups', $this->announcementConfig);
        $this->assertArrayHasKey('content', $this->announcementConfig['fieldGroups']);
        $this->assertArrayHasKey('targeting', $this->announcementConfig['fieldGroups']);
    }

    #[Test]
    public function announcement_content_group_includes_link_url()
    {
        $fields = $this->announcementConfig['fieldGroups']['content']['fields'];
        $this->assertContains('link_url', $fields);
    }

    #[Test]
    public function announcement_config_hides_link_url_from_table()
    {
        $hidden = $this->announcementConfig['hiddenFields']['onTable'];
        $this->assertContains('link_url', $hidden);
    }

    #[Test]
    public function announcement_config_has_crud_actions()
    {
        $this->assertArrayHasKey('simpleActions', $this->announcementConfig);
        $this->assertContains('show', $this->announcementConfig['simpleActions']);
        $this->assertContains('edit', $this->announcementConfig['simpleActions']);
        $this->assertContains('delete', $this->announcementConfig['simpleActions']);
    }

    // -----------------------------------------------------------------
    // What's New Config — Top-Level
    // -----------------------------------------------------------------

    #[Test]
    public function whats_new_config_has_model()
    {
        $this->assertArrayHasKey('model', $this->whatsNewConfig);
        $this->assertStringContainsString('WhatsNewItem', $this->whatsNewConfig['model']);
    }

    #[Test]
    public function whats_new_config_has_required_fields()
    {
        $fields = array_keys($this->whatsNewConfig['fieldDefinitions']);

        $this->assertContains('version', $fields);
        $this->assertContains('title', $fields);
        $this->assertContains('description', $fields);
        $this->assertContains('icon', $fields);
        $this->assertContains('order', $fields);
        $this->assertContains('is_active', $fields);
    }

    #[Test]
    public function whats_new_config_has_link_url_field()
    {
        $this->assertArrayHasKey('link_url', $this->whatsNewConfig['fieldDefinitions']);
        $this->assertTrue($this->whatsNewConfig['fieldDefinitions']['link_url']['fillable']);
    }

    #[Test]
    public function whats_new_config_has_company_id_field()
    {
        $this->assertArrayHasKey('company_id', $this->whatsNewConfig['fieldDefinitions']);
        $this->assertEquals('select', $this->whatsNewConfig['fieldDefinitions']['company_id']['field_type']);
    }

    #[Test]
    public function whats_new_config_hides_link_url_and_company_id_from_table()
    {
        $hidden = $this->whatsNewConfig['hiddenFields']['onTable'];
        $this->assertContains('link_url', $hidden);
        $this->assertContains('company_id', $hidden);
    }

    #[Test]
    public function whats_new_content_group_includes_link_url()
    {
        $fields = $this->whatsNewConfig['fieldGroups']['content']['fields'];
        $this->assertContains('link_url', $fields);
        $this->assertContains('company_id', $fields);
    }
}
