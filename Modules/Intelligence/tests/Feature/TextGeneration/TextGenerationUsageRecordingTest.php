<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature\TextGeneration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\TextGeneration\AnthropicMessageClient;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Tests\TestCase;

/** CLA-714 x CLA-703: the TextGeneration drivers record usage; the manager does not. */
final class TextGenerationUsageRecordingTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/l/publishers/google/models/gemini-2.5-flash:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.url' => self::URL,
            'services.anthropic.key' => 'test-key',
            'intelligence.ai.default' => ['provider' => 'gemini', 'model' => 'gemini-2.5-flash'],
            'intelligence.ai.tasks' => [],
            'intelligence.ai.providers' => [
                'gemini' => ['label' => 'Gemini', 'models' => ['gemini-2.5-flash', 'gemini-2.5-pro']],
                'anthropic' => ['label' => 'Claude', 'models' => ['claude-sonnet-5-5']],
            ],
        ]);
        Sleep::fake();
        Http::preventStrayRequests();
        $this->mock(GoogleServiceAccountAuthService::class, function ($mock): void {
            $mock->shouldReceive('getAccessToken')->andReturn('fake-token');
        });
    }

    private function manager(): TextGenerationManager
    {
        return app(TextGenerationManager::class);
    }

    private function bindAnthropic(object $reply): void
    {
        $this->app->bind(AnthropicMessageClient::class, fn () => new class($reply) extends AnthropicMessageClient
        {
            public function __construct(private object $reply) {}

            public function createMessage(string $apiKey, array $params): object
            {
                if ($this->reply instanceof \Throwable) {
                    throw $this->reply;
                }

                return $this->reply;
            }
        });
    }

    public function test_gemini_driver_records_one_lead_summary_row_with_tokens_and_model(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'gemini', 'model' => 'gemini-2.5-pro']]);
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'Hi']]]]],
            'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 3],
        ])]);

        $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'SECRET'));

        $this->assertSame(1, AiUsageEvent::query()->count());
        $row = AiUsageEvent::query()->first();
        $this->assertSame('gemini', $row->provider);
        $this->assertSame('gemini-2.5-pro', $row->model);
        $this->assertSame(AiFeature::LeadSummary, $row->feature);
        $this->assertSame('mailing', $row->module);
        $this->assertSame(12, $row->input_tokens);
        $this->assertSame(3, $row->output_tokens);
        $this->assertSame('success', $row->status);
    }

    public function test_connection_test_task_is_attributed_to_connection_test(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'OK']]]]]])]);

        $this->manager()->test('gemini', 'gemini-2.5-flash');

        $this->assertSame(1, AiUsageEvent::query()->count());
        $this->assertSame(AiFeature::ConnectionTest, AiUsageEvent::query()->first()->feature);
        $this->assertSame('intelligence', AiUsageEvent::query()->first()->module);
    }

    public function test_unknown_task_is_unattributed(): void
    {
        $this->assertSame(AiFeature::Unattributed, AiFeature::fromTask('something_else'));
        $this->assertSame(AiFeature::LeadSummary, AiFeature::fromTask('lead_summary'));
    }

    public function test_gemini_failure_records_one_error_row_without_the_prompt(): void
    {
        Http::fake(['*' => Http::response(['error' => 'SECRET-PROMPT'], 500)]);

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'SECRET-PROMPT'));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException) {
        }

        $this->assertSame(1, AiUsageEvent::query()->count());
        $row = AiUsageEvent::query()->first();
        $this->assertSame('error', $row->status);
        $this->assertSame('GeminiProviderException: http_500', $row->error);
    }

    public function test_gemini_connection_error_is_retried_once_and_recorded_once(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls): never {
            $calls++;

            throw new ConnectionException('boom');
        });

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException $e) {
            $this->assertNull($e->getPrevious());
        }

        $this->assertSame(2, $calls);
        $this->assertSame(1, AiUsageEvent::query()->count());
        $this->assertSame('GeminiProviderException: transport', AiUsageEvent::query()->first()->error);
    }

    public function test_anthropic_success_records_one_row_with_tokens(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5']]);
        $this->bindAnthropic((object) [
            'content' => [(object) ['type' => 'text', 'text' => 'Hello']],
            'usage' => (object) ['inputTokens' => 20, 'outputTokens' => 5, 'cacheReadInputTokens' => 4, 'cacheCreationInputTokens' => 2],
        ]);

        $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'SECRET'));

        $this->assertSame(1, AiUsageEvent::query()->count());
        $row = AiUsageEvent::query()->first();
        $this->assertSame('anthropic', $row->provider);
        $this->assertSame('claude-sonnet-5-5', $row->model);
        $this->assertSame(AiFeature::LeadSummary, $row->feature);
        $this->assertSame(20, $row->input_tokens);
        $this->assertSame(5, $row->output_tokens);
        $this->assertSame(4, $row->cached_input_tokens);
        $this->assertSame(2, $row->cache_write_tokens);
        $this->assertSame('success', $row->status);
        $this->assertNotNull($row->latency_ms);
        // Seeded price (2026-09-28): 20*2.00 + 5*10.00 + 4*0.10 + 2*2.50 per 1M tokens, so a cost exists.
        $this->assertNotNull($row->estimated_cost);
    }

    public function test_anthropic_failure_records_one_error_row_with_a_fixed_code_and_no_message(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5']]);
        $this->bindAnthropic(new \RuntimeException('SECRET-PROMPT echoed by upstream'));

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'SECRET-PROMPT'));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException) {
        }

        $this->assertSame(1, AiUsageEvent::query()->count());
        $row = AiUsageEvent::query()->first();
        $this->assertSame('error', $row->status);
        $this->assertSame('RuntimeException', $row->error);
        $this->assertStringNotContainsString('SECRET', (string) $row->error);
    }

    public function test_anthropic_credit_balance_failure_is_insufficient_credit(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5']]);
        $this->bindAnthropic(new \RuntimeException('Your credit balance is too low'));

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));
        } catch (TextGenerationException) {
        }

        $this->assertSame('RuntimeException: insufficient_credit', AiUsageEvent::query()->first()->error);
    }

    public function test_anthropic_http_status_is_recorded_as_a_code(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5']]);
        $e = new \RuntimeException('upstream body');
        $e->status = 529;
        $this->bindAnthropic($e);

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));
        } catch (TextGenerationException) {
        }

        $this->assertSame('RuntimeException: http_529', AiUsageEvent::query()->first()->error);
    }

    public function test_the_new_anthropic_prices_are_seeded_and_the_unverified_models_are_not(): void
    {
        $rows = DB::table('ai_model_prices')->where('provider', 'anthropic')->whereIn('model', ['claude-sonnet-5-5', 'claude-opus-5-5'])->get()->keyBy('model');

        $this->assertEquals(2.0, $rows['claude-sonnet-5-5']->input_per_mtok);
        $this->assertEquals(0.10, $rows['claude-sonnet-5-5']->cached_input_per_mtok);
        $this->assertEquals(2.5, $rows['claude-sonnet-5-5']->cache_write_per_mtok);
        $this->assertEquals(10.0, $rows['claude-sonnet-5-5']->output_per_mtok);
        $this->assertEquals(4.0, $rows['claude-opus-5-5']->input_per_mtok);
        $this->assertEquals(0.20, $rows['claude-opus-5-5']->cached_input_per_mtok);
        $this->assertEquals(5.0, $rows['claude-opus-5-5']->cache_write_per_mtok);
        $this->assertEquals(20.0, $rows['claude-opus-5-5']->output_per_mtok);
        $this->assertSame('2026-09-28', substr((string) $rows['claude-opus-5-5']->effective_from, 0, 10));
        $this->assertStringContainsString('checked 2026-11-29', $rows['claude-opus-5-5']->source);

        $this->assertSame(0, DB::table('ai_model_prices')->whereIn('model', ['claude-haiku-5-5', 'gemini-2.5-pro'])->count());
    }
}
