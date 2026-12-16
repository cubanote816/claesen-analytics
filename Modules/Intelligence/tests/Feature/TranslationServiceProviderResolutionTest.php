<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\TranslationService;
use Modules\Intelligence\TextGeneration\Drivers\FakeTextGenerationDriver;
use Tests\TestCase;

/**
 * CLA-809: TranslationService routes calls through TextGenerationManager,
 * so the provider configured on the AI-providers screen is actually used.
 */
final class TranslationServiceProviderResolutionTest extends TestCase
{
    private const GEMINI_URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/test-project/locations/europe-west1/publishers/google/models/gemini-test:generateContent';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.url' => self::GEMINI_URL]);
    }

    public function test_translate_routes_through_manager_using_configured_provider(): void
    {
        config(['intelligence.ai.tasks.translation' => ['provider' => 'fake', 'model' => 'fake-model']]);

        $fake = app(FakeTextGenerationDriver::class)->queueJson([
            'detected_locale' => 'nl',
            'confidence' => 'high',
            'translations' => ['en' => 'Privacy statement', 'fr' => 'Déclaration de confidentialité'],
        ]);

        Http::fake(); // no Gemini call should be made

        $result = app(TranslationService::class)->callProvider(
            'Some translation prompt',
            AiFeature::Translation,
        );

        $this->assertSame('nl', $result['detected_locale']);
        $this->assertSame('Privacy statement', $result['translations']['en']);
        Http::assertNothingSent();
        $this->assertCount(1, $fake->requests);
        $this->assertSame(AiFeature::Translation->task(), $fake->requests[0]->task);
    }

    public function test_translate_batch_routes_through_manager_using_configured_provider(): void
    {
        config(['intelligence.ai.tasks.translation_batch' => ['provider' => 'fake', 'model' => 'fake-model']]);

        $fake = app(FakeTextGenerationDriver::class)->queueJson([
            'translations' => ['1' => 'Hello', '2' => 'World'],
        ]);

        Http::fake();

        $result = app(TranslationService::class)->callProvider(
            'Some batch translation prompt',
            AiFeature::TranslationBatch,
        );

        $this->assertSame('Hello', $result['translations']['1']);
        Http::assertNothingSent();
        $this->assertCount(1, $fake->requests);
        $this->assertSame(AiFeature::TranslationBatch->task(), $fake->requests[0]->task);
    }

    public function test_gemini_service_translate_and_detect_uses_manager_provider(): void
    {
        // End-to-end: GeminiService::translateAndDetect delegates to TranslationService,
        // which routes through the manager — the fake provider is called, Gemini is not.
        config(['intelligence.ai.tasks.translation' => ['provider' => 'fake', 'model' => 'fake-model']]);

        $fake = app(FakeTextGenerationDriver::class)->queueJson([
            'detected_locale' => 'nl',
            'confidence' => 'high',
            'translations' => ['en' => 'Lighting project', 'fr' => 'Projet d\'éclairage'],
        ]);

        Http::fake();

        $this->mock(GoogleServiceAccountAuthService::class)
            ->shouldNotReceive('getAccessToken');

        $result = app(GeminiService::class)->translateAndDetect('Verlichtingsproject', ['en', 'fr']);

        $this->assertSame('nl', $result['detected_locale']);
        $this->assertSame('high', $result['detected_confidence']);
        $this->assertSame('Lighting project', $result['translations']['en']);
        Http::assertNothingSent();
        $this->assertCount(1, $fake->requests);
    }
}
