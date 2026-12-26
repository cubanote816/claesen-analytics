<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Scoring\Extraction\GeminiStructuredClient;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-732 S4 — the stored error summary never carries exception message text
 * (it can echo response bodies or URLs); only the class and, for an HTTP
 * error, the status.
 */
class GeminiStructuredClientSanitizedErrorTest extends TestCase
{
    // CLA-779: the client now records every call in ai_usage_events.
    use RefreshDatabase;

    private function withAuthToken(): void
    {
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });
    }

    public function test_a_thrown_exception_message_is_not_stored_in_the_summary(): void
    {
        $this->withAuthToken();
        Http::fake(fn () => throw new RuntimeException('boom secret-xyz'));

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        $this->assertStringNotContainsString('secret-xyz', (string) $result->errorSummary);
        $this->assertStringContainsString(RuntimeException::class, (string) $result->errorSummary);
    }

    public function test_a_request_exception_keeps_the_status_but_not_the_response_body(): void
    {
        $this->withAuthToken();
        Http::fake(['*' => Http::response('{"error":"secret-xyz"}', 400)]);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        $this->assertStringNotContainsString('secret-xyz', (string) $result->errorSummary);
        $this->assertStringContainsString('400', (string) $result->errorSummary);
    }
}
