<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Pages\HomeContentPage;
use App\Filament\Clusters\Website\WebsiteNavigationBadges;
use App\Filament\Clusters\Website\Widgets\PublicationStatusWidget;
use App\Filament\Clusters\Website\Widgets\UnpublishedChangesWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Models\ActivityLogEntry;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Content\Field;
use Modules\Website\Content\FieldKind;
use Modules\Website\Jobs\TriggerStaticSiteRebuildJob;
use Modules\Website\Models\Announcement;
use Modules\Website\Models\ContentEntry;
use Modules\Website\Models\PublicationState;
use Modules\Website\Services\StaticSitePublicationService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-798 T4 / S1 S3 — the website copy joins the deliberate-publishing flow: a real change to a
 * ContentEntry marks the site pending, counts in the badge and the "unpublished changes" widget,
 * and a full publication clears both. Saving the editor without changes marks nothing.
 */
final class WebsiteContentPublicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        config([
            'static_site.enabled' => true,
            'static_site.webhook_url' => 'http://fake-frontend:9000/rebuild',
            'static_site.webhook_secret' => 'test-secret',
            'static_site.environment' => 'testing',
        ]);
        Queue::fake();

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);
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

    private function assertPending(): void
    {
        $this->assertSame(PublicationStatus::PENDING, $this->state()->status);
        $this->assertNotNull($this->state()->pending_since);
    }

    private function assertIdle(): void
    {
        $this->assertSame(PublicationStatus::IDLE, $this->state()->status);
        $this->assertNull($this->state()->pending_since);
    }

    /** Publishes the whole site the way WebsiteNavigationTest::publish() does (the job's own path). */
    private function publish(): void
    {
        Http::fake(['*' => Http::response('', 202)]);

        $state = PublicationState::current(Site::claesenId());
        $state->markPending();
        $state->recordDispatch(uniqid('publish-', true));

        (new TriggerStaticSiteRebuildJob(Site::claesenId(), $state->dispatch_key, 'manual', true, null))
            ->handle(app(StaticSitePublicationService::class));
    }

    /** A complete valid form state for the home page, one item per repeater. */
    private function formState(): array
    {
        $sample = fn (Field $f): string => match ($f->kind) {
            FieldKind::Url => 'https://example.com/page',
            FieldKind::Number => '5',
            FieldKind::Enum => $f->options[0],
            default => mb_substr('Tekst '.$f->key, 0, $f->maxLength),
        };
        $state = ['review_translations' => true];

        foreach (ContentSchema::sections('home') as $section) {
            foreach ($section->fields as $field) {
                $state[$section->key][$field->key] = $sample($field);
            }
            foreach ($section->repeaters as $repeater) {
                for ($i = 0; $i < max(1, $repeater->min); $i++) {
                    $state[$section->key][$repeater->key][] = array_map($sample, $repeater->fields);
                }
            }
        }

        return $state;
    }

    public function test_every_real_change_to_an_entry_marks_the_site_pending(): void
    {
        $entry = ContentEntry::factory()->create();
        $this->assertPending();

        $this->resetState();
        $entry->setTranslation('value', 'nl', 'Nieuw')->save();
        $this->assertPending();

        $this->resetState();
        $entry->setTranslation('value', 'fr', 'Nouveau')->save();
        $this->assertPending();

        $this->resetState();
        $entry->update(['translation_mode' => ContentEntry::TRANSLATION_MODE_REVIEW]);
        $this->assertPending();

        $this->resetState();
        $entry->delete();
        $this->assertPending();
        Queue::assertNotPushed(TriggerStaticSiteRebuildJob::class);
    }

    /**
     * The AI translator writes FR/EN/DE quietly, after the NL change already marked the site. A
     * publication made in between would ship without them, so the written translations mark the
     * site again (same as Announcement::afterAiTranslationsWritten).
     */
    public function test_ai_translations_written_after_the_nl_change_mark_the_site_pending(): void
    {
        Queue::fake();
        $entry = ContentEntry::factory()->create([
            'page' => 'home', 'section' => 'hero', 'key' => 'kicker', 'item_index' => 0,
            'value' => ['nl' => 'Sportverlichting'],
        ]);
        $this->resetState();

        $gemini = $this->mock(\Modules\Intelligence\Services\GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()
            ->andReturn(['detected_locale' => 'nl', 'translations' => ['fr' => 'Éclairage sportif']]);

        (new \Modules\Intelligence\Jobs\TranslateModelAttributesJob(ContentEntry::class, $entry->id, ['value'], 'nl'))
            ->handle($gemini);

        $this->assertSame('Éclairage sportif', $entry->fresh()->getTranslation('value', 'fr', false));
        $this->assertPending();
    }

    public function test_an_unchanged_save_marks_nothing(): void
    {
        $entry = ContentEntry::factory()->create();
        $this->resetState();

        $entry->save();

        $this->assertIdle();
    }

    public function test_a_change_counts_in_the_widget_and_a_full_publication_clears_badge_and_widget(): void
    {
        $this->assertFalse(WebsiteNavigationBadges::hasUnpublishedChanges());

        $entry = ContentEntry::factory()->create();
        $change = ActivityLogEntry::query()->where('subject_type', ContentEntry::class)->sole();

        $this->assertTrue(WebsiteNavigationBadges::hasUnpublishedChanges());
        $this->assertSame('1', HomeContentPage::getNavigationBadge());
        Livewire::test(UnpublishedChangesWidget::class)->assertCanSeeTableRecords([$change]);

        $this->publish();

        $this->assertFalse(WebsiteNavigationBadges::hasUnpublishedChanges());
        $this->assertNull(HomeContentPage::getNavigationBadge());
        Livewire::test(UnpublishedChangesWidget::class)->assertCanNotSeeTableRecords([$change]);

        $entry->setTranslation('value', 'nl', 'Na publicatie')->save();
        $this->assertSame('1', HomeContentPage::getNavigationBadge());
    }

    public function test_the_badge_counts_changes_made_for_this_page_and_site_only(): void
    {
        $entry = ContentEntry::factory()->create();                  // home, created (1)
        $entry->setTranslation('value', 'nl', 'Een')->save();          // update (2)
        $entry->setTranslation('value', 'nl', 'Twee')->save(); // (3)
        ContentEntry::factory()->create(['page' => 'over-ons']);
        $bertels = Site::factory()->create();
        ContentEntry::factory()->create(['site_id' => $bertels->id]);

        $this->assertSame('3', HomeContentPage::getNavigationBadge());

        // A deleted row still counts as a change to its page.
        ContentEntry::factory()->create(['section' => 'hero', 'key' => 'title'])->delete();
        $this->assertSame('5', HomeContentPage::getNavigationBadge());
    }

    public function test_editing_and_reverting_still_counts_until_published(): void
    {
        $entry = ContentEntry::factory()->create(['value' => ['nl' => 'Origineel']]);
        $this->publish();
        $this->assertNull(HomeContentPage::getNavigationBadge());

        $entry->setTranslation('value', 'nl', 'Anders')->save();
        $entry->setTranslation('value', 'nl', 'Origineel')->save();

        $this->assertSame('2', HomeContentPage::getNavigationBadge());
    }

    public function test_saving_the_editor_marks_once_and_a_second_save_without_changes_marks_nothing(): void
    {
        Livewire::test(HomeContentPage::class)->fillForm($this->formState())->call('save');
        $this->assertPending();
        $badge = HomeContentPage::getNavigationBadge();
        $this->assertNotNull($badge);

        $this->resetState();
        Livewire::test(HomeContentPage::class)->fillForm($this->formState())->call('save');

        $this->assertIdle();
        $this->assertSame($badge, HomeContentPage::getNavigationBadge());
    }

    public function test_an_announcement_change_still_counts_as_before(): void
    {
        Announcement::factory()->create(['site_id' => Site::claesenId()]);

        $this->assertTrue(WebsiteNavigationBadges::hasUnpublishedChanges());
        $this->assertSame(1, WebsiteNavigationBadges::forSubjectType(Announcement::class));
        $this->assertNull(HomeContentPage::getNavigationBadge());
    }

    public function test_the_editor_shows_the_state_widget_and_publish_now_dispatches_a_forced_rebuild(): void
    {
        Livewire::test(HomeContentPage::class)
            ->assertOk()
            ->assertSeeLivewire(PublicationStatusWidget::class)
            ->assertActionExists('publish_now')
            ->callAction('publish_now');

        Queue::assertPushed(
            TriggerStaticSiteRebuildJob::class,
            fn (TriggerStaticSiteRebuildJob $job): bool => $job->siteId === Site::claesenId() && $job->force === true,
        );
    }

    public function test_publish_now_with_publishing_disabled_attempts_no_webhook(): void
    {
        config(['static_site.enabled' => false]);
        Http::fake();

        Livewire::test(HomeContentPage::class)->callAction('publish_now');

        Queue::assertNotPushed(TriggerStaticSiteRebuildJob::class);
        Http::assertNothingSent();
    }
}
