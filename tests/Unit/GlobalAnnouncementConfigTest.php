<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests the global_announcement.php data config (System Module).
 */
class GlobalAnnouncementConfigTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        parent::setUp();

        // Resolve library path: try vendor first, then sibling directory
        $path = dirname(__DIR__, 2) . '/vendor/quickerfaster/ui-library/src/Core/System/Data/global_announcement.php';
        if (!file_exists($path)) {
            $path = dirname(__DIR__, 4) . '/Libraries/ui-library/src/Core/System/Data/global_announcement.php';
        }
        $this->config = require $path;
    }

    #[Test]
    public function config_has_model()
    {
        $this->assertArrayHasKey('model', $this->config);
        $this->assertStringContainsString('GlobalAnnouncement', $this->config['model']);
    }

    #[Test]
    public function config_has_required_fields()
    {
        $fields = array_keys($this->config['fieldDefinitions']);

        $this->assertContains('title', $fields);
        $this->assertContains('content', $fields);
        $this->assertContains('severity', $fields);
        $this->assertContains('is_active', $fields);
        $this->assertContains('is_mandatory', $fields);
        $this->assertContains('target_client_ids', $fields);
        $this->assertContains('starts_at', $fields);
        $this->assertContains('ends_at', $fields);
    }

    #[Test]
    public function config_has_link_url_field()
    {
        $this->assertArrayHasKey('link_url', $this->config['fieldDefinitions']);
        $this->assertTrue($this->config['fieldDefinitions']['link_url']['fillable']);
    }

    #[Test]
    public function config_has_is_mandatory_field()
    {
        $this->assertArrayHasKey('is_mandatory', $this->config['fieldDefinitions']);
        $this->assertEquals('boolcheckbox', $this->config['fieldDefinitions']['is_mandatory']['field_type']);
    }

    #[Test]
    public function config_has_target_client_ids_field()
    {
        $this->assertArrayHasKey('target_client_ids', $this->config['fieldDefinitions']);
        $this->assertEquals('textarea', $this->config['fieldDefinitions']['target_client_ids']['field_type']);
    }

    #[Test]
    public function config_has_field_groups()
    {
        $this->assertArrayHasKey('fieldGroups', $this->config);
        $this->assertArrayHasKey('content', $this->config['fieldGroups']);
        $this->assertArrayHasKey('targeting', $this->config['fieldGroups']);
    }

    #[Test]
    public function content_group_includes_is_mandatory()
    {
        $fields = $this->config['fieldGroups']['content']['fields'];
        $this->assertContains('is_mandatory', $fields);
    }

    #[Test]
    public function targeting_group_includes_target_client_ids()
    {
        $fields = $this->config['fieldGroups']['targeting']['fields'];
        $this->assertContains('target_client_ids', $fields);
    }

    #[Test]
    public function config_hides_content_from_table()
    {
        $hidden = $this->config['hiddenFields']['onTable'];
        $this->assertContains('content', $hidden);
        $this->assertContains('target_client_ids', $hidden);
    }

    #[Test]
    public function config_has_crud_actions()
    {
        $this->assertContains('show', $this->config['simpleActions']);
        $this->assertContains('edit', $this->config['simpleActions']);
        $this->assertContains('delete', $this->config['simpleActions']);
    }
}
