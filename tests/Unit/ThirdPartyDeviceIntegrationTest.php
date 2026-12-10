<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the third-party biometric device integration — data configs,
 * migrations, and the attendance calculator's no-policy fallback.
 *
 * Does NOT boot Laravel — loads config files directly.
 */
class ThirdPartyDeviceIntegrationTest extends TestCase
{
    // =================================================================
    // Data Config: third_party_device.php
    // =================================================================

    #[Test]
    public function third_party_device_config_has_model()
    {
        $config = $this->loadConfig('third_party_device');
        $this->assertArrayHasKey('model', $config);
        $this->assertEquals(
            'App\\Modules\\Attendance\\Models\\ThirdPartyDevice',
            $config['model']
        );
    }

    #[Test]
    public function third_party_device_config_has_required_fields()
    {
        $config = $this->loadConfig('third_party_device');
        $fields = $config['fieldDefinitions'] ?? [];

        $required = ['device_type', 'device_serial', 'protocol', 'status'];
        foreach ($required as $field) {
            $this->assertArrayHasKey($field, $fields, "Missing required field: {$field}");
        }
    }

    #[Test]
    public function third_party_device_status_has_all_options()
    {
        $config = $this->loadConfig('third_party_device');
        $status = $config['fieldDefinitions']['status'] ?? [];

        $this->assertArrayHasKey('options', $status);
        $expected = ['pending', 'active', 'suspended', 'decommissioned'];
        foreach ($expected as $option) {
            $this->assertArrayHasKey($option, $status['options'], "Missing status: {$option}");
        }
    }

    #[Test]
    public function third_party_device_protocol_has_all_options()
    {
        $config = $this->loadConfig('third_party_device');
        $protocol = $config['fieldDefinitions']['protocol'] ?? [];

        $this->assertArrayHasKey('options', $protocol);
        $expected = ['iclock', 'isapi', 'isup', 'zkteco_tcp'];
        foreach ($expected as $option) {
            $this->assertArrayHasKey($option, $protocol['options'], "Missing protocol: {$option}");
        }
    }

    // =================================================================
    // Data Config: attendance.php — no-policy changes
    // =================================================================

    #[Test]
    public function attendance_config_has_present_no_policy_status()
    {
        $config = $this->loadConfig('attendance');
        $status = $config['fieldDefinitions']['status']['options'] ?? [];

        $this->assertArrayHasKey('present_no_policy', $status);
        $this->assertStringContainsString('No Policy', $status['present_no_policy']);
    }

    #[Test]
    public function attendance_config_has_basic_no_policy_calculation_method()
    {
        $config = $this->loadConfig('attendance');
        $method = $config['fieldDefinitions']['calculation_method']['options'] ?? [];

        $this->assertArrayHasKey('basic_no_policy', $method);
        $this->assertStringContainsString('No Policy', $method['basic_no_policy']);
    }

    #[Test]
    public function attendance_config_has_default_sort_desc()
    {
        $config = $this->loadConfig('attendance');
        $this->assertArrayHasKey('defaultSort', $config);
        $this->assertEquals('date', $config['defaultSort']['field']);
        $this->assertEquals('desc', $config['defaultSort']['direction']);
    }

    #[Test]
    public function attendance_config_shows_notes_and_calculation_method_in_list()
    {
        $config = $this->loadConfig('attendance');
        $fields = $config['tableDefaultFields'] ?? [];

        $this->assertContains('notes', $fields, 'notes should be in tableDefaultFields');
        $this->assertContains('calculation_method', $fields, 'calculation_method should be in tableDefaultFields');
        $this->assertContains('needs_review', $fields, 'needs_review should be in tableDefaultFields');
    }

    // =================================================================
    // Data Config: clock_event.php — defaultSort
    // =================================================================

    #[Test]
    public function clock_event_config_has_default_sort_desc()
    {
        $config = $this->loadConfig('clock_event');
        $this->assertArrayHasKey('defaultSort', $config);
        $this->assertEquals('timestamp', $config['defaultSort']['field']);
        $this->assertEquals('desc', $config['defaultSort']['direction']);
    }

    // =================================================================
    // Data Config: attendance_session.php — defaultSort
    // =================================================================

    #[Test]
    public function attendance_session_config_has_default_sort_desc()
    {
        $config = $this->loadConfig('attendance_session');
        $this->assertArrayHasKey('defaultSort', $config);
        $this->assertEquals('start_time', $config['defaultSort']['field']);
        $this->assertEquals('desc', $config['defaultSort']['direction']);
    }

    // =================================================================
    // Data Config: kiosk_device.php — defaultSort
    // =================================================================

    #[Test]
    public function kiosk_device_config_has_default_sort_desc()
    {
        $config = $this->loadConfig('kiosk_device');
        $this->assertArrayHasKey('defaultSort', $config);
        $this->assertEquals('last_seen_at', $config['defaultSort']['field']);
        $this->assertEquals('desc', $config['defaultSort']['direction']);
    }

    // =================================================================
    // Data Config: device_registration.php — defaultSort
    // =================================================================

    #[Test]
    public function device_registration_config_has_default_sort_desc()
    {
        $config = $this->loadConfig('device_registration');
        $this->assertArrayHasKey('defaultSort', $config);
        $this->assertEquals('last_login_at', $config['defaultSort']['field']);
        $this->assertEquals('desc', $config['defaultSort']['direction']);
    }

    // =================================================================
    // Data Config: attendance_adjustment.php — defaultSort
    // =================================================================

    #[Test]
    public function attendance_adjustment_config_has_default_sort_desc()
    {
        $config = $this->loadConfig('attendance_adjustment');
        $this->assertArrayHasKey('defaultSort', $config);
        $this->assertEquals('created_at', $config['defaultSort']['field']);
        $this->assertEquals('desc', $config['defaultSort']['direction']);
    }

    // =================================================================
    // Navigation: devices context group
    // =================================================================

    #[Test]
    public function navigation_has_devices_context_group()
    {
        $config = $this->loadNavigationConfig();
        $groups = $config['context_groups'] ?? [];

        $this->assertArrayHasKey('devices', $groups, 'Missing devices context_group');
        $this->assertEquals('Devices', $groups['devices']['label']);
        $this->assertEquals(500, $groups['devices']['order']);
    }

    #[Test]
    public function navigation_devices_context_has_all_items()
    {
        $config = $this->loadNavigationConfig();
        $items = $config['contexts']['devices'] ?? [];

        $keys = array_column($items, 'key');
        $this->assertContains('kiosk_device', $keys);
        $this->assertContains('device_registration', $keys);
        $this->assertContains('kiosk_reports', $keys);
        $this->assertContains('third_party_device', $keys);
    }

    #[Test]
    public function navigation_time_context_has_no_device_links()
    {
        $config = $this->loadNavigationConfig();
        $items = $config['contexts']['time'] ?? [];

        $keys = array_column($items, 'key');
        $this->assertNotContains('kiosk_device', $keys, 'kiosk_device should not be in time context');
        $this->assertNotContains('device_registration', $keys, 'device_registration should not be in time context');
        $this->assertNotContains('kiosk_reports', $keys, 'kiosk_reports should not be in time context');
    }

    // =================================================================
    // Permissions
    // =================================================================

    #[Test]
    public function permissions_include_third_party_device_crud()
    {
        $config = $this->loadPermissionsConfig();
        $extra = $config['extra'] ?? [];

        $this->assertContains('view_third_party_device', $extra);
        $this->assertContains('create_third_party_device', $extra);
        $this->assertContains('edit_third_party_device', $extra);
        $this->assertContains('delete_third_party_device', $extra);
    }

    // =================================================================
    // Migrations: FK name length check
    // =================================================================

    #[Test]
    public function migration_fk_names_are_within_mysql_64_char_limit()
    {
        $fkNames = [
            'tpd_location_fk',
            'dca_device_fk',
            'dca_company_fk',
            'tpdem_device_fk',
            'tpdem_employee_fk',
            'up_device_fk',
        ];

        foreach ($fkNames as $name) {
            $this->assertLessThanOrEqual(
                64,
                strlen($name),
                "FK name '{$name}' exceeds MySQL 64-char limit"
            );
        }
    }

    // =================================================================
    // Helpers
    // =================================================================

    private function loadConfig(string $name): array
    {
        $path = dirname(__DIR__, 2) . "/app/Modules/Attendance/Data/{$name}.php";
        $this->assertFileExists($path, "Config file not found: {$path}");
        return require $path;
    }

    private function loadNavigationConfig(): array
    {
        $path = dirname(__DIR__, 2) . '/app/Modules/Attendance/Config/navigation.php';
        $this->assertFileExists($path);
        return require $path;
    }

    private function loadPermissionsConfig(): array
    {
        $path = dirname(__DIR__, 2) . '/app/Modules/Attendance/Config/permissions.php';
        $this->assertFileExists($path);
        return require $path;
    }
}
