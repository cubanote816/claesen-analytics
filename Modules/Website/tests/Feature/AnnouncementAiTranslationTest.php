<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Models\Site;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Services\GeminiService;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Models\Announcement;
use Modules\Website\Models\PublicationState;
use Tests\TestCase;

/**
 * Announcements are AI-translated like projects (odd/tasks/announcement-cta-tab-ai-translation.md, S3/S4/S6/S7).
 */
final class AnnouncementAiTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['static_site.enabled' => true, 'static_site.webhook_url' => 'http://fake-frontend:9000/rebuild', 'static_site.webhook_secret' => 'x']);
        Queue::fake();
    }

    private function jobFor(Announcement $announcement, array $attributes, string $locale = 'nl'): TranslateModelAttributesJob
    {
        return new TranslateModelAttributesJob(Announcement::class, $announcement->id, $attributes, $locale);
    }

    public function test_creating_a_bar_dispatches_message_and_cta_label_with_the_current_locale_as_source(): void
    {
        app()->setLocale('nl');

        $announcement = Announcement::factory()->create(['message' => ['nl' => 'Gesloten']]);

        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $job): bool => (fn () => $this->modelClass === Announcement::class
                && $this->modelId === $announcement->id
                && $this->attributes === ['message', 'cta_label']
                && $this->sourceLocale === 'nl')->call($job),
        );
    }

    public function test_creating_a_modal_also_translates_the_title(): void
    {
        app()->setLocale('en');

        Announcement::factory()->modal()->create();

        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $job): bool => (fn () => $this->attributes === ['message', 'cta_label', 'title']
                && $this->sourceLocale === 'en')->call($job),
        );
    }

    public function test_translation_mode_defaults_to_auto_and_accepts_review(): void
    {
        $this->assertSame('auto', Announcement::factory()->create()->refresh()->translation_mode);
        $this->assertSame('review', Announcement::factory()->create(['translation_mode' => 'review'])->refresh()->translation_mode);
    }

    public function test_the_prompt_context_says_the_message_is_html(): void
    {
        $context = Announcement::factory()->make()->getAiTranslationContext();

        $this->assertIsString($context);
        $this->assertStringContainsString('HTML', $context);
        $this->assertStringContainsString('message', $context);
    }

    public function test_the_job_writes_the_other_locales_sanitized_marks_the_site_pending_and_does_not_redispatch(): void
    {
        app()->setLocale('nl');
        $announcement = Announcement::factory()->create([
            'message' => ['nl' => '<p>Gesloten</p>'],
            'cta_label' => ['nl' => 'Contact'],
        ]);
        $siteId = Site::claesenId();
        PublicationState::current($siteId)->update(['status' => PublicationStatus::IDLE, 'pending_since' => null]);
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')
            ->with('<p>Gesloten</p>', \Mockery::type('array'), \Mockery::any(), \Mockery::any(), \Mockery::any())
            ->once()
            ->andReturn(['detected_locale' => 'nl', 'translations' => [
                'fr' => '<p onclick="steal()">Fermé</p><script>alert(1)</script>',
                'de' => '<p>Geschlossen</p>',
            ]]);
        $gemini->shouldReceive('translateAndDetect')
            ->with('Contact', \Mockery::type('array'), \Mockery::any(), \Mockery::any(), \Mockery::any())
            ->once()
            ->andReturn(['detected_locale' => 'nl', 'translations' => ['fr' => 'Contact', 'de' => 'Kontakt']]);

        $this->jobFor($announcement, ['message', 'cta_label'])->handle($gemini);

        $fresh = Announcement::query()->findOrFail($announcement->id);
        $this->assertSame('<p>Geschlossen</p>', $fresh->getTranslation('message', 'de'));
        $this->assertSame('Kontakt', $fresh->getTranslation('cta_label', 'de'));
        $fr = $fresh->getTranslation('message', 'fr');
        $this->assertStringContainsString('Fermé', $fr);
        $this->assertStringNotContainsString('<script', $fr);
        $this->assertStringNotContainsString('onclick', $fr);
        $this->assertStringNotContainsString('alert(1)', $fr);

        $state = PublicationState::current($siteId)->fresh();
        $this->assertSame(PublicationStatus::PENDING, $state->status);
        $this->assertNotNull($state->pending_since);

        // No loop: the hook saves quietly, so only the original dispatch exists.
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
    }
}
