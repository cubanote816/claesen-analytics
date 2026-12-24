<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature\TextGeneration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\TextGeneration\AiTaskSettingsService;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Tests\TestCase;

/** MAG-15 S3/S5: the Magazijn photo reading is an Intelligence task, switchable by config or on screen. */
final class ProductPhotoAnalysisTaskTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): TextGenerationManager
    {
        return app(TextGenerationManager::class);
    }

    public function test_product_photo_analysis_is_a_magazijn_feature_with_its_own_task_defaulting_to_anthropic(): void
    {
        $this->assertSame('product_photo_analysis', AiFeature::ProductPhotoAnalysis->task());
        $this->assertSame(AiFeature::ProductPhotoAnalysis, AiFeature::fromTask('product_photo_analysis'));
        $this->assertSame('magazijn', AiFeature::ProductPhotoAnalysis->module());
        $this->assertContains('product_photo_analysis', AiTaskSettingsService::editableTasks());
        $this->assertContains('magazijn', AiTaskSettingsService::modules());
        $this->assertSame('anthropic', $this->manager()->resolve('product_photo_analysis')['provider']);
    }

    public function test_only_providers_that_can_read_images_and_are_configured_can_analyze_images(): void
    {
        config(['services.anthropic.key' => null]);
        $this->assertFalse($this->manager()->canReadImages('product_photo_analysis'));

        config(['services.anthropic.key' => 'present']);
        $this->assertTrue($this->manager()->canReadImages('product_photo_analysis'));

        config(['intelligence.ai.tasks.product_photo_analysis' => ['provider' => 'gemini', 'model' => 'gemini-2.5-pro']]);
        $this->assertFalse($this->manager()->canReadImages('product_photo_analysis'));

        config(['intelligence.ai.tasks.product_photo_analysis' => ['provider' => 'nope', 'model' => 'x']]);
        $this->assertFalse($this->manager()->canReadImages('product_photo_analysis'));
    }
}
