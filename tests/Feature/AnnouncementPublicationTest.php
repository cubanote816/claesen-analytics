<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages\CreateAnnouncement;
use App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages\EditAnnouncement;
use App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages\ListAnnouncements;
use App\Filament\Clusters\Website\Widgets\PublicationStatusWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Jobs\TriggerStaticSiteRebuildJob;
use Modules\Website\Models\Announcement;
use Modules\Website\Models\PublicationState;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-790 / S5 — announcements follow the deliberate-publish model: any create, update
 * (publish, archive, date change) or delete marks the site's publication pending, and only
 * the explicit "Publish now" action rebuilds.
 */
final class AnnouncementPublicationTest extends TestCase
{
    use InteractsWithOrganizationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        config([
            'static_site.enabled' => true,
            'static_site.webhook_url' => 'http://fake-frontend:9000/rebuild',
            'static_site.webhook_secret' => 'test-secret',
            'static_site.debounce_seconds' => 20,
        ]);

        Queue::fake();
    }

    private function state(?int $siteId = null): PublicationState
    {
        return PublicationState::current($siteId ?? Site::claesenId())->fresh();
    }

    private function resetState(?int $siteId = null): void
    {
        PublicationState::current($siteId ?? Site::claesenId())->update([
            'status' => PublicationStatus::IDLE,
            'pending_since' => null,
        ]);
    }

    private function assertPendingWithoutRebuild(?int $siteId = null): void
    {
        $this->assertSame(PublicationStatus::PENDING, $this->state($siteId)->status);
        $this->assertNotNull($this->state($siteId)->pending_since);
        Queue::assertNotPushed(TriggerStaticSiteRebuildJob::class);
    }

    private function assertStillIdle(?int $siteId = null): void
    {
        $this->assertSame(PublicationStatus::IDLE, $this->state($siteId)->status);
        $this->assertNull($this->state($siteId)->pending_since);
    }

    private function actingAsSuperAdmin(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');

        $this->actingAs($user);
    }

    public function test_creating_an_announcement_marks_the_site_pending_without_rebuilding(): void
    {
        Announcement::factory()->create(['site_id' => Site::claesenId()]);

        $this->assertPendingWithoutRebuild();
    }

    public function test_publishing_a_draft_marks_the_site_pending_without_rebuilding(): void
    {
        $announcement = Announcement::factory()->create(['site_id' => Site::claesenId()]);
        $this->resetState();

        $announcement->update(['status' => Announcement::STATUS_PUBLISHED]);

        $this->assertPendingWithoutRebuild();
    }

    public function test_archiving_marks_the_site_pending_without_rebuilding(): void
    {
        $announcement = Announcement::factory()->published()->create(['site_id' => Site::claesenId()]);
        $this->resetState();

        $announcement->update(['status' => Announcement::STATUS_ARCHIVED]);

        $this->assertPendingWithoutRebuild();
    }

    public function test_changing_ends_at_marks_the_site_pending_without_rebuilding(): void
    {
        $announcement = Announcement::factory()->published()->create(['site_id' => Site::claesenId()]);
        $this->resetState();

        $announcement->update(['ends_at' => now()->addWeek()]);

        $this->assertPendingWithoutRebuild();
    }

    public function test_deleting_marks_the_site_pending_without_rebuilding(): void
    {
        $announcement = Announcement::factory()->published()->create(['site_id' => Site::claesenId()]);
        $this->resetState();

        $announcement->delete();

        $this->assertPendingWithoutRebuild();
    }

    public function test_attaching_or_removing_only_the_image_marks_the_site_pending_without_rebuilding(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $announcement = Announcement::factory()->modal()->published()->create(['site_id' => Site::claesenId()]);
        $this->resetState();

        $media = $announcement->addMedia(UploadedFile::fake()->image('promo.jpg', 800, 600))
            ->toMediaCollection(Announcement::IMAGE_COLLECTION);

        $this->assertPendingWithoutRebuild();

        $this->resetState();
        $media->delete();

        $this->assertPendingWithoutRebuild();
    }

    public function test_nothing_is_marked_when_the_pipeline_is_off(): void
    {
        config(['static_site.enabled' => false]);

        $announcement = Announcement::factory()->create(['site_id' => Site::claesenId()]);
        $announcement->update(['status' => Announcement::STATUS_PUBLISHED]);
        $announcement->delete();

        $this->assertDatabaseCount('website_publication_states', 0);
        Queue::assertNotPushed(TriggerStaticSiteRebuildJob::class);
    }

    public function test_an_announcement_of_another_site_marks_only_that_site(): void
    {
        $bertels = $this->bertelsFixtureSite();
        $this->resetState();
        $this->resetState($bertels->id);

        Announcement::factory()->create(['site_id' => $bertels->id]);

        $this->assertPendingWithoutRebuild($bertels->id);
        $this->assertStillIdle(Site::claesenId());
    }

    public function test_the_edit_screen_has_publish_and_delete_and_the_state_widget(): void
    {
        $this->actingAsSuperAdmin();
        $announcement = Announcement::factory()->create(['site_id' => Site::claesenId()]);

        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()])
            ->assertOk()
            ->assertActionExists('publish_now')
            ->assertActionExists('delete')
            ->assertSeeLivewire(PublicationStatusWidget::class);
    }

    public function test_the_list_screen_has_publish_and_create_and_the_state_widget(): void
    {
        $this->actingAsSuperAdmin();

        Livewire::test(ListAnnouncements::class)
            ->assertOk()
            ->assertActionExists('publish_now')
            ->assertActionExists('create')
            ->assertSeeLivewire(PublicationStatusWidget::class);
    }

    public function test_the_create_screen_does_not_offer_publish_now(): void
    {
        $this->actingAsSuperAdmin();

        Livewire::test(CreateAnnouncement::class)
            ->assertOk()
            ->assertActionDoesNotExist('publish_now');
    }

    public function test_publish_now_from_the_edit_screen_requests_a_forced_rebuild(): void
    {
        $this->actingAsSuperAdmin();
        $announcement = Announcement::factory()->create(['site_id' => Site::claesenId()]);

        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()])
            ->callAction('publish_now');

        Queue::assertPushed(
            TriggerStaticSiteRebuildJob::class,
            fn (TriggerStaticSiteRebuildJob $job): bool => $job->siteId === Site::claesenId() && $job->force === true,
        );
    }
}
