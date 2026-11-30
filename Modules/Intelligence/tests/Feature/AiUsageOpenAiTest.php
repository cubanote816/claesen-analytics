<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\OpenAiImageGenerationService;
use Tests\TestCase;

/**
 * CLA-703: OpenAiImageGenerationService records one event per HTTP call.
 */
final class AiUsageOpenAiTest extends TestCase
{
    use RefreshDatabase;

    private const IMAGES = 'https://api.openai.com/v1/images/edits';

    private const CHAT = 'https://api.openai.com/v1/chat/completions';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.key' => 'fake-key',
            'services.openai.image_model' => 'gpt-image-2',
            'services.openai.name_model' => 'gpt-5.4-nano-2026-03-17',
        ]);
        Http::preventStrayRequests();
    }

    private function photo(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();

        return base64_encode($bytes);
    }

    public function test_image_and_naming_calls_record_two_rows_with_usage(): void
    {
        Http::fake([
            self::IMAGES => Http::response([
                'data' => [['b64_json' => base64_encode('png')]],
                'usage' => ['input_tokens' => 900, 'output_tokens' => 400, 'input_tokens_details' => ['cached_tokens' => 100]],
            ]),
            self::CHAT => Http::response([
                'model' => 'gpt-5.4-nano-2026-03-17',
                'choices' => [['message' => ['content' => '{"name":"Lowering headframe"}']]],
                'usage' => [
                    'prompt_tokens' => 50, 'completion_tokens' => 12,
                    'prompt_tokens_details' => ['cached_tokens' => 4],
                    'completion_tokens_details' => ['reasoning_tokens' => 2],
                ],
            ]),
        ]);

        $result = (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame('generated', $result['status']);
        $this->assertSame('Lowering headframe', $result['suggested_name']);

        $image = AiUsageEvent::query()->where('feature', AiFeature::FrameTypeImageGeneration->value)->sole();
        $this->assertSame('openai', $image->provider);
        $this->assertSame('gpt-image-2', $image->model);
        $this->assertSame('success', $image->status);
        $this->assertSame(900, $image->input_tokens);
        $this->assertSame(400, $image->output_tokens);
        $this->assertSame(100, $image->cached_input_tokens);
        $this->assertSame(1, $image->output_images);
        $this->assertGreaterThanOrEqual(2, $image->input_images);
        $this->assertNotNull($image->latency_ms);

        $naming = AiUsageEvent::query()->where('feature', AiFeature::FrameTypeNaming->value)->sole();
        $this->assertSame('gpt-5.4-nano-2026-03-17', $naming->model);
        $this->assertSame(50, $naming->input_tokens);
        $this->assertSame(12, $naming->output_tokens);
        $this->assertSame(4, $naming->cached_input_tokens);
        $this->assertSame(2, $naming->reasoning_tokens);
        $this->assertSame(0, $naming->output_images);
    }

    public function test_image_without_usage_records_null_tokens(): void
    {
        Http::fake([
            self::IMAGES => Http::response(['data' => [['b64_json' => base64_encode('png')]]]),
            self::CHAT => Http::response('boom', 500),
        ]);

        $result = (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame('generated', $result['status']);
        $this->assertNull($result['suggested_name']);
        $image = AiUsageEvent::query()->where('feature', AiFeature::FrameTypeImageGeneration->value)->sole();
        $this->assertNull($image->input_tokens);
        $this->assertSame(1, $image->output_images);
    }

    public function test_failures_record_error_rows(): void
    {
        Http::fake([
            self::IMAGES => Http::response('boom', 500),
        ]);

        $result = (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame('failed', $result['status']);
        $event = AiUsageEvent::query()->sole();
        $this->assertSame(AiFeature::FrameTypeImageGeneration, $event->feature);
        $this->assertSame('error', $event->status);
        $this->assertSame(0, $event->output_images);
        $this->assertSame('http_500', $event->error);
    }

    public function test_naming_failure_records_an_error_row_and_keeps_the_image_row(): void
    {
        Http::fake([
            self::IMAGES => Http::response(['data' => [['b64_json' => base64_encode('png')]]]),
            self::CHAT => Http::response('boom', 500),
        ]);

        (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame('error', AiUsageEvent::query()->where('feature', AiFeature::FrameTypeNaming->value)->sole()->status);
        $this->assertSame('success', AiUsageEvent::query()->where('feature', AiFeature::FrameTypeImageGeneration->value)->sole()->status);
    }

    public function test_naming_200_without_a_name_records_an_error_row_keeping_tokens(): void
    {
        Http::fake([
            self::IMAGES => Http::response(['data' => [['b64_json' => base64_encode('png')]]]),
            self::CHAT => Http::response(['choices' => [['message' => ['content' => '{}']]], 'usage' => ['prompt_tokens' => 9, 'completion_tokens' => 2]]),
        ]);

        $result = (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame('generated', $result['status']);
        $this->assertNotNull($result['image_base64']);
        $this->assertNull($result['suggested_name']);

        $event = AiUsageEvent::query()->where('feature', AiFeature::FrameTypeNaming->value)->sole();
        $this->assertSame('error', $event->status);
        $this->assertSame(9, $event->input_tokens);
        $this->assertSame(2, $event->output_tokens);
        $this->assertSame('no_answer_text', $event->error);
    }

    public function test_no_key_records_nothing(): void
    {
        config(['services.openai.key' => null]);
        Http::fake();

        (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame(0, AiUsageEvent::query()->count());
    }
}
