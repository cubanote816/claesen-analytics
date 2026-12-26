<?php

declare(strict_types=1);

namespace Modules\Intelligence\TextGeneration\Drivers;

use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\ErrorType;
use Modules\Intelligence\Contracts\TextGenerationProvider;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Services\AiUsageRecorder;
use Modules\Intelligence\TextGeneration\AnthropicMessageClient;
use Modules\Intelligence\TextGeneration\DecodesJsonAnswer;
use Modules\Intelligence\TextGeneration\ProviderSchema;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Modules\Intelligence\TextGeneration\TextGenerationResult;

/** CLA-714: Anthropic Claude through the official SDK (anthropic-ai/sdk). */
final class AnthropicTextGenerationDriver implements TextGenerationProvider
{
    use DecodesJsonAnswer;

    private const DEFAULT_MAX_TOKENS = 1024;

    public function __construct(
        private readonly AnthropicMessageClient $client,
        private readonly string $model,
        private readonly int $timeoutSeconds,
    ) {}

    public function generate(TextGenerationRequest $request): TextGenerationResult
    {
        $apiKey = config('services.anthropic.key');

        if (blank($apiKey)) {
            throw new TextGenerationException('The Anthropic API key is not configured.');
        }

        $params = [
            'maxTokens' => $request->maxTokens ?? self::DEFAULT_MAX_TOKENS,
            'model' => $this->model,
            'messages' => [['role' => 'user', 'content' => $this->content($request)]],
            'requestOptions' => ['timeout' => (float) $this->timeoutSeconds],
        ];

        if ($request->system !== null) {
            $params['system'] = $request->system;
        }

        // CLA-871: some models refuse a temperature (HTTP 400); for them the task's value is dropped.
        if ($request->temperature !== null && ! in_array($this->model, (array) config('intelligence.ai.providers.anthropic.models_without_temperature', []), true)) {
            $params['temperature'] = $request->temperature;
        }

        if ($request->jsonSchema !== null) {
            ProviderSchema::assertSupported($request->jsonSchema);
            $params['outputConfig'] = ['format' => ['type' => 'json_schema', 'schema' => ProviderSchema::forAnthropic($request->jsonSchema)]];
        }

        $startedAt = hrtime(true);
        $feature = AiFeature::fromTask($request->task);

        try {
            $message = $this->client->createMessage($apiKey, $params);
        } catch (\Throwable $e) {
            // CLA-703: the driver records, the manager never does (no double count).
            // Fixed codes only, never the provider message.
            app(AiUsageRecorder::class)->record(
                provider: AiUsageRecorder::PROVIDER_ANTHROPIC,
                feature: $feature,
                model: $this->model,
                status: AiUsageRecorder::STATUS_ERROR,
                inputImages: count($request->images),
                latencyMs: self::elapsedMs($startedAt),
                error: AiUsageRecorder::describe($e, self::failureReason($e)),
            );

            // The SDK exception is not chained: its message and request can carry the
            // upstream body and the API key, and log formatters print previous exceptions.
            // APIStatusException exposes the HTTP status as the public \$status property.
            $status = isset($e->status) && is_int($e->status) ? ' HTTP '.$e->status : '';

            throw new TextGenerationException('The Anthropic request failed ('.class_basename($e).$status.').');
        }

        $usage = $message->usage ?? null;

        app(AiUsageRecorder::class)->record(
            provider: AiUsageRecorder::PROVIDER_ANTHROPIC,
            feature: $feature,
            model: $this->model,
            inputTokens: isset($usage->inputTokens) ? (int) $usage->inputTokens : null,
            outputTokens: isset($usage->outputTokens) ? (int) $usage->outputTokens : null,
            cachedInputTokens: isset($usage->cacheReadInputTokens) ? (int) $usage->cacheReadInputTokens : null,
            cacheWriteTokens: isset($usage->cacheCreationInputTokens) ? (int) $usage->cacheCreationInputTokens : null,
            inputImages: count($request->images),
            latencyMs: self::elapsedMs($startedAt),
        );

        $text = collect($message->content ?? [])->first(fn ($block) => ($block->type ?? null) === 'text')?->text;

        if (! is_string($text)) {
            throw new TextGenerationException('The Anthropic answer had no text.');
        }

        return new TextGenerationResult(
            text: $text,
            json: $this->decodeIfSchema($request, $text, 'anthropic'),
            provider: 'anthropic',
            model: $this->model,
            inputTokens: $message->usage->inputTokens ?? null,
            outputTokens: $message->usage->outputTokens ?? null,
            durationMs: self::elapsedMs($startedAt),
        );
    }

    /**
     * Plain text, or (MAG-15) one image block per photo followed by the prompt text.
     *
     * @return string|list<array<string, mixed>>
     */
    private function content(TextGenerationRequest $request): string|array
    {
        if ($request->images === []) {
            return $request->prompt;
        }

        $blocks = array_map(static fn (array $image): array => [
            'type' => 'image',
            'source' => ['type' => 'base64', 'mediaType' => $image['media_type'], 'data' => $image['data']],
        ], $request->images);

        return [...$blocks, ['type' => 'text', 'text' => $request->prompt]];
    }

    /**
     * Fixed reason code for the usage `error` column, never the provider message.
     * Same rule as ClaudeVisionService (CLA-746): a billing error type or a
     * "credit balance" message is `insufficient_credit`.
     */
    private static function failureReason(\Throwable $e): ?string
    {
        if (($e instanceof APIStatusException && $e->type === ErrorType::BILLING_ERROR)
            || stripos($e->getMessage(), 'credit balance') !== false) {
            return 'insufficient_credit';
        }

        return is_int($e->status ?? null) ? 'http_'.$e->status : null;
    }
}
