<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\ClaudeVisionService;
use Tests\TestCase;

/**
 * CLA-703: ClaudeVisionService records usage from `$message->usage`.
 */
final class AiUsageClaudeTest extends TestCase
{
    use RefreshDatabase;

    private const CATALOG = [['id' => 1, 'name' => 'T']];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.anthropic.key' => 'test-key', 'services.anthropic.vision_model' => 'claude-test-1']);
    }

    /** Service whose message creation is faked: returns $text with usage, or throws. */
    private function service(?string $text, ?\Throwable $throw = null): ClaudeVisionService
    {
        return new class($text, $throw) extends ClaudeVisionService
        {
            public function __construct(private ?string $text, private ?\Throwable $throw)
            {
                parent::__construct();
            }

            protected function createMessage(array $params): object
            {
                if ($this->throw !== null) {
                    throw $this->throw;
                }

                return (object) [
                    'content' => [(object) ['type' => 'text', 'text' => $this->text]],
                    'usage' => (object) [
                        'inputTokens' => 1200,
                        'outputTokens' => 80,
                        'cacheReadInputTokens' => 300,
                        'cacheCreationInputTokens' => 50,
                    ],
                ];
            }
        };
    }

    private function assertUsageRow(AiFeature $feature): void
    {
        $event = AiUsageEvent::query()->sole();
        $this->assertSame('anthropic', $event->provider);
        $this->assertSame('claude-test-1', $event->model);
        $this->assertSame($feature, $event->feature);
        $this->assertSame('fieldops', $event->module);
        $this->assertSame(1200, $event->input_tokens);
        $this->assertSame(80, $event->output_tokens);
        $this->assertSame(300, $event->cached_input_tokens);
        $this->assertSame(50, $event->cache_write_tokens);
        $this->assertSame(1, $event->input_images);
        $this->assertSame('success', $event->status);
        $this->assertNotNull($event->latency_ms);
    }

    public function test_identify_luminaires_records_usage(): void
    {
        $result = $this->service('{"status":"unknown","candidates":[]}')->identifyLuminaires('aW1n', 'image/jpeg', self::CATALOG);

        $this->assertSame(['status' => 'unknown', 'candidates' => []], $result);
        $this->assertUsageRow(AiFeature::LuminaireIdentification);
    }

    public function test_identify_frame_type_records_usage(): void
    {
        $this->service('{"status":"unknown","candidates":[]}')->identifyFrameType('aW1n', 'image/jpeg', self::CATALOG);

        $this->assertUsageRow(AiFeature::FrameTypeIdentification);
    }

    public function test_detect_luminaires_records_usage(): void
    {
        $this->service('{"status":"unknown","detections":[]}')->detectLuminairesInFrame('aW1n', 'image/jpeg', self::CATALOG);

        $this->assertUsageRow(AiFeature::LuminaireDetection);
    }

    public function test_an_exception_records_an_error_row_and_still_returns_the_abstain_array(): void
    {
        $service = $this->service(null, new \RuntimeException('api down'));

        $this->assertSame(['status' => 'unknown', 'candidates' => []], $service->identifyLuminaires('aW1n', 'image/jpeg', self::CATALOG));
        $this->assertSame(['status' => 'unknown', 'candidates' => []], $service->identifyFrameType('aW1n', 'image/jpeg', self::CATALOG));
        $this->assertSame(['status' => 'unknown', 'detections' => []], $service->detectLuminairesInFrame('aW1n', 'image/jpeg', self::CATALOG));

        $this->assertSame(3, AiUsageEvent::query()->where('status', 'error')->count());
        $event = AiUsageEvent::query()->where('feature', AiFeature::LuminaireDetection->value)->sole();
        $this->assertNull($event->input_tokens);
        $this->assertStringContainsString('RuntimeException: api down', (string) $event->error);
    }

    public function test_no_key_or_empty_catalog_records_nothing(): void
    {
        config(['services.anthropic.key' => null]);
        $this->service('{}')->identifyLuminaires('aW1n', 'image/jpeg', self::CATALOG);

        config(['services.anthropic.key' => 'test-key']);
        $this->service('{}')->identifyFrameType('aW1n', 'image/jpeg', []);

        $this->assertSame(0, AiUsageEvent::query()->count());
    }
}
