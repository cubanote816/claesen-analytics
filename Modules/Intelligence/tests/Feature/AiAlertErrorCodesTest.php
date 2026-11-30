<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiUsageReportService;
use Modules\Intelligence\Services\ClaudeVisionService;
use Modules\Intelligence\Services\OpenAiImageGenerationService;
use Tests\TestCase;

/**
 * CLA-746: an "out of credit" answer from a provider is recorded with the fixed
 * code `insufficient_credit` (never the provider message), so F5 can alert on it.
 */
final class AiAlertErrorCodesTest extends TestCase
{
    use RefreshDatabase;

    private const IMAGES = 'https://api.openai.com/v1/images/edits';

    private const CHAT = 'https://api.openai.com/v1/chat/completions';

    private function claude(\Throwable $throw): ClaudeVisionService
    {
        config(['services.anthropic.key' => 'test-key']);

        return new class($throw) extends ClaudeVisionService
        {
            public function __construct(private \Throwable $throw)
            {
                parent::__construct();
            }

            protected function createMessage(array $params): object
            {
                throw $this->throw;
            }
        };
    }

    private function photo(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    public function test_claude_credit_balance_error_records_insufficient_credit(): void
    {
        $e = new \RuntimeException('Your Credit Balance is too low to access the Anthropic API. SECRET-PROVIDER-TEXT');

        $result = $this->claude($e)->identifyLuminaires('aW1n', 'image/jpeg', [['id' => 1, 'name' => 'T']]);

        $this->assertSame(['status' => 'unknown', 'candidates' => []], $result);
        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertSame('RuntimeException: insufficient_credit', $event->error);
    }

    public function test_claude_other_errors_keep_their_previous_code(): void
    {
        $this->claude(new \RuntimeException('boom'))->identifyLuminaires('aW1n', 'image/jpeg', [['id' => 1, 'name' => 'T']]);

        $this->assertSame('RuntimeException', AiUsageEvent::query()->sole()->error);
    }

    public function test_openai_insufficient_quota_records_insufficient_credit(): void
    {
        config(['services.openai.key' => 'fake-key']);
        Http::preventStrayRequests();
        Http::fake([
            self::IMAGES => Http::response(['error' => ['code' => 'insufficient_quota', 'message' => 'SECRET-PROVIDER-TEXT']], 429),
        ]);

        $result = (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame('failed', $result['status']);
        $this->assertSame('insufficient_credit', AiUsageEvent::query()->sole()->error);
    }

    public function test_openai_naming_insufficient_quota_records_insufficient_credit(): void
    {
        config(['services.openai.key' => 'fake-key']);
        Http::preventStrayRequests();
        Http::fake([
            self::IMAGES => Http::response(['data' => [['b64_json' => base64_encode('png')]]]),
            self::CHAT => Http::response(['error' => ['code' => 'insufficient_quota']], 429),
        ]);

        (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame(['insufficient_credit'], AiUsageEvent::query()->where('status', 'error')->pluck('error')->all());
    }

    public function test_openai_other_429_keeps_its_http_code(): void
    {
        config(['services.openai.key' => 'fake-key']);
        Http::preventStrayRequests();
        Http::fake([
            self::IMAGES => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429),
        ]);

        (new OpenAiImageGenerationService)->generateFrameTypeImage($this->photo(), 'image/png');

        $this->assertSame('http_429', AiUsageEvent::query()->sole()->error);
    }

    public function test_error_label_is_translated_in_both_languages(): void
    {
        $this->assertSame('Insufficient credit', AiUsageReportService::errorLabel('insufficient_credit'));
        $this->assertSame('Insufficient credit', AiUsageReportService::errorLabel('BadRequestException: insufficient_credit'));

        app()->setLocale('nl');

        $this->assertSame('Onvoldoende tegoed', AiUsageReportService::errorLabel('insufficient_credit'));
    }
}
