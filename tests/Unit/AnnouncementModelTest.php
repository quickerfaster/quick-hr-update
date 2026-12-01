<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use QuickerFaster\UILibrary\Models\Announcement;
use QuickerFaster\UILibrary\Models\AnnouncementDismissal;
use QuickerFaster\UILibrary\Models\GlobalAnnouncement;
use Tests\TestCase;

class AnnouncementModelTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------
    // Announcement — Fillable & Casts
    // -----------------------------------------------------------------

    #[Test]
    public function announcement_has_fillable_attributes()
    {
        $fillable = (new Announcement)->getFillable();

        $this->assertContains('title', $fillable);
        $this->assertContains('content', $fillable);
        $this->assertContains('link_url', $fillable);
        $this->assertContains('severity', $fillable);
        $this->assertContains('is_active', $fillable);
        $this->assertContains('is_mandatory', $fillable);
        $this->assertContains('source', $fillable);
        $this->assertContains('platform_announcement_id', $fillable);
        $this->assertContains('target_roles', $fillable);
        $this->assertContains('target_companies', $fillable);
    }

    #[Test]
    public function announcement_casts_booleans()
    {
        $announcement = Announcement::create([
            'title'      => 'Test',
            'content'    => 'Test content',
            'is_active'  => 1,
            'is_mandatory' => 1,
        ]);

        $this->assertTrue($announcement->is_active);
        $this->assertTrue($announcement->is_mandatory);
    }

    // -----------------------------------------------------------------
    // Announcement — Severity Constants
    // -----------------------------------------------------------------

    #[Test]
    public function announcement_has_four_severity_levels()
    {
        $this->assertCount(4, Announcement::SEVERITIES);
        $this->assertArrayHasKey('info', Announcement::SEVERITIES);
        $this->assertArrayHasKey('warning', Announcement::SEVERITIES);
        $this->assertArrayHasKey('critical', Announcement::SEVERITIES);
        $this->assertArrayHasKey('success', Announcement::SEVERITIES);
    }

    #[Test]
    public function severity_has_label_color_and_icon()
    {
        $info = Announcement::SEVERITIES['info'];
        $this->assertArrayHasKey('label', $info);
        $this->assertArrayHasKey('color', $info);
        $this->assertArrayHasKey('icon', $info);
    }

    // -----------------------------------------------------------------
    // Announcement — scopeActive
    // -----------------------------------------------------------------

    #[Test]
    public function scope_active_includes_active_within_dates()
    {
        Announcement::create([
            'title'     => 'Active',
            'content'   => 'Should appear',
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'ends_at'   => now()->addDay(),
        ]);

        $this->assertEquals(1, Announcement::active()->count());
    }

    #[Test]
    public function scope_active_excludes_inactive()
    {
        Announcement::create([
            'title'     => 'Inactive',
            'content'   => 'Should not appear',
            'is_active' => false,
        ]);

        $this->assertEquals(0, Announcement::active()->count());
    }

    #[Test]
    public function scope_active_excludes_expired()
    {
        Announcement::create([
            'title'     => 'Expired',
            'content'   => 'Should not appear',
            'is_active' => true,
            'ends_at'   => now()->subDay(),
        ]);

        $this->assertEquals(0, Announcement::active()->count());
    }

    #[Test]
    public function scope_active_excludes_future()
    {
        Announcement::create([
            'title'     => 'Future',
            'content'   => 'Should not appear',
            'is_active' => true,
            'starts_at' => now()->addDay(),
        ]);

        $this->assertEquals(0, Announcement::active()->count());
    }

    #[Test]
    public function scope_active_includes_null_dates()
    {
        Announcement::create([
            'title'     => 'No dates',
            'content'   => 'Should appear',
            'is_active' => true,
            'starts_at' => null,
            'ends_at'   => null,
        ]);

        $this->assertEquals(1, Announcement::active()->count());
    }

    // -----------------------------------------------------------------
    // Announcement — Dismissal
    // -----------------------------------------------------------------

    #[Test]
    public function is_dismissed_by_returns_false_when_not_dismissed()
    {
        $announcement = Announcement::create([
            'title'   => 'Test',
            'content' => 'Content',
        ]);

        $this->assertFalse($announcement->isDismissedBy(999));
    }

    #[Test]
    public function is_dismissed_by_returns_true_after_dismissal()
    {
        $announcement = Announcement::create([
            'title'   => 'Test',
            'content' => 'Content',
        ]);

        AnnouncementDismissal::create([
            'announcement_id' => $announcement->id,
            'user_id'         => 42,
            'dismissed_at'    => now(),
        ]);

        $this->assertTrue($announcement->isDismissedBy(42));
    }

    // -----------------------------------------------------------------
    // Announcement — Source & Platform Fields
    // -----------------------------------------------------------------

    #[Test]
    public function announcement_defaults_source_to_local()
    {
        $announcement = Announcement::create([
            'title'   => 'Test',
            'content' => 'Content',
            'source'  => 'local',
        ]);

        $this->assertEquals('local', $announcement->source);
    }

    #[Test]
    public function announcement_can_have_platform_source()
    {
        $announcement = Announcement::create([
            'title'                    => 'Platform',
            'content'                  => 'From platform',
            'source'                   => 'platform',
            'platform_announcement_id' => 5,
        ]);

        $this->assertEquals('platform', $announcement->source);
        $this->assertEquals(5, $announcement->platform_announcement_id);
    }

    // -----------------------------------------------------------------
    // GlobalAnnouncement — Fillable & Casts
    // -----------------------------------------------------------------

    #[Test]
    public function global_announcement_has_fillable_attributes()
    {
        $fillable = (new GlobalAnnouncement)->getFillable();

        $this->assertContains('title', $fillable);
        $this->assertContains('content', $fillable);
        $this->assertContains('link_url', $fillable);
        $this->assertContains('severity', $fillable);
        $this->assertContains('is_active', $fillable);
        $this->assertContains('is_mandatory', $fillable);
        $this->assertContains('target_client_ids', $fillable);
    }

    #[Test]
    public function global_announcement_casts_target_client_ids_to_array()
    {
        $ga = GlobalAnnouncement::create([
            'title'             => 'Test',
            'content'           => 'Content',
            'target_client_ids' => [1, 3, 5],
        ]);

        $this->assertIsArray($ga->target_client_ids);
        $this->assertEquals([1, 3, 5], $ga->target_client_ids);
    }

    #[Test]
    public function global_announcement_shares_severities_with_announcement()
    {
        $this->assertSame(Announcement::SEVERITIES, GlobalAnnouncement::SEVERITIES);
    }

    // -----------------------------------------------------------------
    // GlobalAnnouncement — scopeActive
    // -----------------------------------------------------------------

    #[Test]
    public function global_announcement_scope_active_works()
    {
        GlobalAnnouncement::create([
            'title'     => 'Active',
            'content'   => 'Should appear',
            'is_active' => true,
        ]);

        GlobalAnnouncement::create([
            'title'     => 'Inactive',
            'content'   => 'Should not appear',
            'is_active' => false,
        ]);

        $this->assertEquals(1, GlobalAnnouncement::active()->count());
    }
}
