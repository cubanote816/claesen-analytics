<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature\TextGeneration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\TextGeneration\Drivers\OpenAiCompatibleDriver;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Tests\TestCase;

/** CLA-811 (S3): OpenAI-compatible driver success, error, and usage recording. */
final class OpenAiCompatibleDriverTest extends TestCase
{
    use RefreshDatabase;

    private function driver(string $envVar = 'TEST_AI_KEY', int $timeout = 30): OpenAiCompatibleDriver
    {
        putenv("{$envVar}=test-secret");

        return new OpenAiCompatibleDriver(
            providerKey: 'testprovider',
            baseUrl: 'https://api.example.com',
            apiKeyEnvVar: $envVar,
            model: 'test-model',
            timeoutSeconds: $timeout,
        );
    }

    private function successPayload(string $text = 'Hello'): array
    {
        return [
            'choices' => [['message' => ['content' => $text]]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ];
    }

    public function test_returns_text_and_records_usage_on_success(): void
    {
        Http::fake(['https://api.example.com/v1/chat/completions' => Http::response($this->successPayload('OK'), 200)]);

        $result = $this->driver()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'Say OK'));

        $this->assertSame('OK', $result->text);
        $this->assertSame('testprovider', $result->provider);
        $this->assertSame('test-model', $result->model);
        $this->assertSame(10, $result->inputTokens);
        $this->assertSame(5, $result->outputTokens);
        $this->assertNull($result->json);

        $this->assertDatabaseCount('ai_usage_events', 1);
        $this->assertDatabaseHas('ai_usage_events', ['provider' => 'openai', 'model' => 'test-model', 'status' => 'success']);
    }

    public function test_decodes_json_schema_answer(): void
    {
        Http::fake(['*' => Http::response($this->successPayload('{"name":"Acme"}'), 200)]);

        $result = $this->driver()->generate(new TextGenerationRequest(
            task: 'lead_summary',
            prompt: 'Summarise',
            jsonSchema: ['type' => 'object'],
        ));

        $this->assertSame(['name' => 'Acme'], $result->json);
    }

    public function test_throws_when_api_key_env_var_is_missing(): void
    {
        putenv('MISSING_KEY_CLA811=');

        $driver = new OpenAiCompatibleDriver('p', 'https://api.example.com', 'MISSING_KEY_CLA811', 'model', 30);

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessageMatches('/MISSING_KEY_CLA811/');

        $driver->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));
    }

    public function test_throws_and_records_error_on_http_failure(): void
    {
        Http::fake(['*' => Http::response(['error' => 'bad'], 401)]);

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessageMatches('/testprovider.*401/');

        $this->driver()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));

        $this->assertDatabaseHas('ai_usage_events', ['status' => 'error']);
    }

    public function test_throws_and_records_error_on_connection_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessageMatches('/testprovider/');

        try {
            $this->driver()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));
        } finally {
            $this->assertDatabaseHas('ai_usage_events', ['status' => 'error']);
        }
    }

    public function test_throws_and_records_error_when_response_has_no_text(): void
    {
        Http::fake(['*' => Http::response(['choices' => []], 200)]);

        $this->expectException(TextGenerationException::class);

        try {
            $this->driver()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));
        } finally {
            $this->assertDatabaseHas('ai_usage_events', ['status' => 'error']);
        }
    }

    public function test_does_not_follow_redirects(): void
    {
        Http::fake(['*' => Http::response(null, 301, ['Location' => 'https://evil.example.com'])]);

        $this->expectException(TextGenerationException::class);

        $this->driver()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x'));
    }

    public function test_system_prompt_is_prepended_as_system_message(): void
    {
        $captured = null;
        Http::fake(function ($request) use (&$captured) {
            $captured = $request->data();

            return Http::response($this->successPayload(), 200);
        });

        $this->driver()->generate(new TextGenerationRequest(
            task: 'lead_summary',
            prompt: 'User question',
            system: 'You are concise.',
        ));

        $this->assertSame('system', $captured['messages'][0]['role'] ?? null);
        $this->assertSame('You are concise.', $captured['messages'][0]['content'] ?? null);
        $this->assertSame('user', $captured['messages'][1]['role'] ?? null);
    }
}
