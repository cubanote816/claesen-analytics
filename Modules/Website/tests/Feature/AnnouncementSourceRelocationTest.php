<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\Announcement;
use Tests\TestCase;

/**
 * CLA-780 S1 on a real Announcement update: the editor (panel locale EN) writes Dutch. The
 * update marks the edited EN slot `reviewed`; the relocation must not leave that other-language
 * text approved, and no follow-up may be queued for it.
 */
final class AnnouncementSourceRelocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_relocation_after_an_editor_update_sends_the_reviewed_panel_slot_to_needs_review(): void
    {
        config(['static_site.enabled' => false]);
        Queue::fake();
        app()->setLocale('en');

        $announcement = Announcement::factory()->create(['translation_mode' => 'review', 'message' => ['en' => 'Closed today'], 'cta_label' => null]);
        app(TranslationStateService::class)->recordState($announcement, 'message', 'en', TranslationState::STATUS_MACHINE, 'nl');

        $text = 'Gesloten vandaag wegens onderhoud aan het veld';
        $announcement->update(['message' => ['en' => $text]]);

        $this->assertSame(TranslationState::STATUS_REVIEWED, app(TranslationStateService::class)->stateFor($announcement, 'message', 'en')?->status);

        /** @var TranslateModelAttributesJob $job */
        $job = Queue::pushed(TranslateModelAttributesJob::class)->last();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->andReturn([
            'detected_locale' => 'nl',
            'detected_confidence' => 'high',
            'translations' => ['nl' => 'x', 'fr' => 'Fermé aujourd’hui', 'de' => 'Heute geschlossen'],
        ]);
        $job->handle($gemini);

        $fresh = Announcement::query()->findOrFail($announcement->id);
        $this->assertSame($text, $fresh->getTranslation('message', 'nl'));
        $this->assertSame($text, $fresh->getTranslation('message', 'en'));

        $en = app(TranslationStateService::class)->stateFor($fresh, 'message', 'en');
        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $en?->status);
        $this->assertSame('nl', $en?->source_locale);
        Queue::assertNothingPushed();
    }
}
