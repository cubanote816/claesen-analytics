<?php

declare(strict_types=1);

namespace Modules\Intelligence\TextGeneration\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Contracts\TextGenerationProvider;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Services\AiUsageRecorder;
use Modules\Intelligence\TextGeneration\DecodesJsonAnswer;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Modules\Intelligence\TextGeneration\TextGenerationResult;

/**
 * CLA-811: any OpenAI-compatible REST API (DeepSeek, Groq, Mistral, etc.).
 * Base URL and API key env-var are stored in intelligence_ai_providers.
 * Never logs prompt, response body, or the API key itself.
 */
final class OpenAiCompatibleDriver implements TextGenerationProvider
{
    use DecodesJsonAnswer;

    private const DEFAULT_MAX_TOKENS = 1024;

    public function __construct(
        private readonly string $providerKey,
        private readonly string $baseUrl,
        private readonly string $apiKeyEnvVar,
        private readonly string $model,
        private readonly int $timeoutSeconds,
    ) {}

    public function generate(TextGenerationRequest $request): TextGenerationResult
    {
        $apiKey = env($this->apiKeyEnvVar);

        if (blank($apiKey)) {
            throw new TextGenerationException("The API key for provider \"{$this->providerKey}\" is not configured (env var: {$this->apiKeyEnvVar}).");
        }

        $body = [
            'model' => $this->model,
            'messages' => [['role' => 'user', 'content' => $request->prompt]],
            'max_tokens' => $request->maxTokens ?? self::DEFAULT_MAX_TOKENS,
        ];

        if ($request->system !== null) {
            array_unshift($body['messages'], ['role' => 'system', 'content' => $request->system]);
        }

        if ($request->temperature !== null) {
            $body['temperature'] = $request->temperature;
        }

        $startedAt = hrtime(true);
        $feature = AiFeature::fromTask($request->task);

        try {
            $response = Http::withToken($apiKey)
                ->timeout($this->timeoutSeconds)
                ->withoutRedirecting()
                ->post(rtrim($this->baseUrl, '/').'/v1/chat/completions', $body);
        } catch (ConnectionException $e) {
            app(AiUsageRecorder::class)->record(
                provider: AiUsageRecorder::PROVIDER_OPENAI,
                feature: $feature,
                model: $this->model,
                status: AiUsageRecorder::STATUS_ERROR,
                latencyMs: self::elapsedMs($startedAt),
                error: AiUsageRecorder::describe($e),
            );

            throw new TextGenerationException('The request to provider "'.$this->providerKey.'" failed ('.class_basename($e).').');
        }

        if (! $response->successful()) {
            app(AiUsageRecorder::class)->record(
                provider: AiUsageRecorder::PROVIDER_OPENAI,
                feature: $feature,
                model: $this->model,
                status: AiUsageRecorder::STATUS_ERROR,
                latencyMs: self::elapsedMs($startedAt),
                error: 'http_'.$response->status(),
            );

            throw new TextGenerationException('The provider "'.$this->providerKey.'" returned HTTP '.$response->status().'.');
        }

        $data = $response->json();
        $text = $data['choices'][0]['message']['content'] ?? null;

        if (! is_string($text)) {
            app(AiUsageRecorder::class)->record(
                provider: AiUsageRecorder::PROVIDER_OPENAI,
                feature: $feature,
                model: $this->model,
                status: AiUsageRecorder::STATUS_ERROR,
                latencyMs: self::elapsedMs($startedAt),
                error: 'empty_response',
            );

            throw new TextGenerationException('The provider "'.$this->providerKey.'" returned no text.');
        }

        $usage = $data['usage'] ?? [];

        app(AiUsageRecorder::class)->record(
            provider: AiUsageRecorder::PROVIDER_OPENAI,
            feature: $feature,
            model: $this->model,
            inputTokens: isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            outputTokens: isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            latencyMs: self::elapsedMs($startedAt),
        );

        return new TextGenerationResult(
            text: $text,
            json: $this->decodeIfSchema($request, $text, $this->providerKey),
            provider: $this->providerKey,
            model: $this->model,
            inputTokens: isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            outputTokens: isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            durationMs: self::elapsedMs($startedAt),
        );
    }
}
