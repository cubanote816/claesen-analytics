<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationResult;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Jobs\GenerateGalleryMediaMetadataJob;
use Modules\Website\Jobs\TriggerStaticSiteRebuildJob;
use Modules\Website\Models\Project;
use Modules\Website\Models\PublicationState;
use Tests\TestCase;

/**
 * Tests for GenerateGalleryMediaMetadataJob.
 * Covers WEB-009 — caption/alt generation for gallery images.
 * TextGenerationManager is always mocked; no real API calls are made.
 */
class GalleryMetadataJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Capture all job dispatches — prevents NotifyAstroFrontendJob from
        // attempting real HTTP calls to GitHub and MediaObserver cascades.
        Queue::fake();
        Storage::fake('public');
    }

    private function metadataResult(array $caption, array $alt): TextGenerationResult
    {
        $json = json_encode(['caption' => $caption, 'alt' => $alt]);

        return new TextGenerationResult(
            text: $json,
            json: null,
            provider: 'gemini',
            model: 'gemini-2.5-flash',
            inputTokens: null,
            outputTokens: null,
            durationMs: 100,
        );
    }

    // =========================================================================
    // Happy path — manager returns metadata; media is persisted
    // =========================================================================

    public function test_job_persists_caption_and_alt_from_gemini(): void
    {
        $project = Project::factory()->create();

        $file  = UploadedFile::fake()->image('gallery.jpg', 800, 600);
        $media = $project->addMedia($file)->toMediaCollection('gallery');

        $manager = $this->mock(TextGenerationManager::class, function ($mock): void {
            $mock->shouldReceive('generate')
                ->once()
                ->andReturn($this->metadataResult(
                    ['nl' => 'NL caption', 'en' => 'EN caption', 'fr' => 'FR caption', 'de' => 'DE caption'],
                    ['nl' => 'NL alt',     'en' => 'EN alt',     'fr' => 'FR alt',     'de' => 'DE alt'],
                ));
        });

        (new GenerateGalleryMediaMetadataJob($media->id))->handle($manager);

        $media->refresh();

        $this->assertEquals('NL caption', $media->getCustomProperty('caption')['nl']);
        $this->assertEquals('EN caption', $media->getCustomProperty('caption')['en']);
        $this->assertEquals('NL alt',     $media->getCustomProperty('alt')['nl']);
        $this->assertEquals('DE alt',     $media->getCustomProperty('alt')['de']);
    }

    // =========================================================================
    // The finally block marks the site dirty instead of publishing it
    // =========================================================================

    public function test_job_marks_the_site_dirty_instead_of_publishing(): void
    {
        $project = Project::factory()->create();
        $file    = UploadedFile::fake()->image('gallery2.jpg');
        $media   = $project->addMedia($file)->toMediaCollection('gallery');

        $manager = $this->mock(TextGenerationManager::class, function ($mock): void {
            $mock->shouldReceive('generate')
                ->once()
                ->andReturn($this->metadataResult(
                    ['nl' => 'x', 'en' => 'x', 'fr' => 'x', 'de' => 'x'],
                    ['nl' => 'x', 'en' => 'x', 'fr' => 'x', 'de' => 'x'],
                ));
        });

        config(['static_site.enabled' => true]);
        Queue::fake(); // Reset captures from addMedia above
        (new GenerateGalleryMediaMetadataJob($media->id))->handle($manager);

        // Deliberate publishing (2026-10-06): the job records that content changed and
        // never asks for a rebuild. Generating a caption is not a publication decision.
        Queue::assertNotPushed(TriggerStaticSiteRebuildJob::class);
        $this->assertSame(PublicationStatus::PENDING, PublicationState::current()->status);
    }

    // =========================================================================
    // AI is skipped when all locales are already complete
    // =========================================================================

    public function test_job_skips_gemini_when_all_locales_already_filled(): void
    {
        $project = Project::factory()->create();
        $file    = UploadedFile::fake()->image('gallery3.jpg');
        $media   = $project->addMedia($file)->toMediaCollection('gallery');

        // Pre-fill all four locales so isComplete() returns true
        $media->setCustomProperty('caption', ['nl' => 'A', 'en' => 'B', 'fr' => 'C', 'de' => 'D']);
        $media->setCustomProperty('alt',     ['nl' => 'A', 'en' => 'B', 'fr' => 'C', 'de' => 'D']);
        $media->saveQuietly();

        $manager = $this->mock(TextGenerationManager::class, function ($mock): void {
            $mock->shouldNotReceive('generate');
        });

        (new GenerateGalleryMediaMetadataJob($media->id))->handle($manager);
    }

    // =========================================================================
    // CLA-773 S5: a failure is logged by class and media id, never by message
    // =========================================================================

    public function test_job_logs_the_exception_class_and_media_id_never_the_message(): void
    {
        $project = Project::factory()->create();
        $media = $project->addMedia(UploadedFile::fake()->image('gallery4.jpg'))->toMediaCollection('gallery');

        $manager = $this->mock(TextGenerationManager::class, function ($mock): void {
            $mock->shouldReceive('generate')
                ->once()
                ->andThrow(new \RuntimeException('secret-msg-xyz'));
        });

        $logged = [];
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
            Log::shouldReceive($level)->zeroOrMoreTimes()->andReturnUsing(function (...$arguments) use (&$logged): void {
                $logged[] = (string) json_encode($arguments);
            });
        }

        (new GenerateGalleryMediaMetadataJob($media->id))->handle($manager);

        $all = implode("\n", $logged);
        $this->assertStringContainsString('RuntimeException', $all);
        $this->assertStringContainsString('#'.$media->id, $all);
        $this->assertStringNotContainsString('secret-msg-xyz', $all);
    }

    // =========================================================================
    // Non-existent media ID is handled gracefully
    // =========================================================================

    public function test_job_handles_missing_media_gracefully(): void
    {
        $manager = $this->mock(TextGenerationManager::class, function ($mock): void {
            $mock->shouldNotReceive('generate');
        });

        // Should not throw — job just returns early
        (new GenerateGalleryMediaMetadataJob(99999))->handle($manager);
    }
}
