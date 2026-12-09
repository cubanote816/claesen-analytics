<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Services\AiUsageRecorder;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\UnsafeVertexEndpointException;
use Modules\Intelligence\Services\VertexGeminiHttp;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Throwable;

/**
 * Speaks HTTP to Vertex AI's generateContent endpoint with a schema-
 * constrained, deterministic request (temperature 0, fixed seed). Unlike
 * Modules\Intelligence\Services\GeminiService::generateStructuredResponse(),
 * which returns [] on every failure without distinguishing the cause, this
 * always returns an explicit ExtractionResult — auth failure is
 * Unavailable, an HTTP/JSON failure is Failed, never an empty success.
 * Reuses the module's existing service-account auth and endpoint config;
 * does not modify GeminiService.
 *
 * CLA-779 (first slice): every call is recorded in ai_usage_events as
 * AiFeature::OpportunityExtraction (tokens, model, estimated cost, status),
 * so its cost shows in the backoffice AI costs page. Errors carry a reason
 * code or the exception class only, never a message or a body.
 */
class GeminiStructuredClient
{
    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    private const SEED = 42;

    public function __construct(
        private readonly GoogleServiceAccountAuthService $auth,
        private readonly VertexGeminiHttp $vertex,
        private readonly AiUsageRecorder $usage = new AiUsageRecorder,
    ) {}

    public function generate(string $systemInstruction, string $userContent, array $responseSchema): ExtractionResult
    {
        $startedAt = hrtime(true);

        try {
            $endpoint = $this->vertex->endpoint();
        } catch (UnsafeVertexEndpointException $exception) {
            // S6: refused before the token is fetched or any request is built.
            $this->record($startedAt, null, null, AiUsageRecorder::describe($exception, 'unsafe_endpoint'));

            return ExtractionResult::failed('Model endpoint refused: '.$exception::class);
        }

        // CLA-806: apply any model override from the per-task settings screen.
        $urlModel = $this->modelIdentifierFrom($endpoint);
        $overrideModel = $this->resolveModelOverride();
        $model = $overrideModel ?? $urlModel;

        if ($overrideModel !== null && $overrideModel !== $urlModel) {
            $endpoint = $this->substituteModel($endpoint, $overrideModel) ?? $endpoint;
        }

        $token = $this->auth->getAccessToken();

        if ($token === null) {
            $this->record($startedAt, $model, null, 'missing_token');

            return ExtractionResult::unavailable('Could not obtain a Google service account access token.');
        }

        try {
            $response = $this->vertex->request($token)->retry(
                self::MAX_ATTEMPTS,
                fn (int $attempt): int => self::BASE_DELAY_MS * (2 ** ($attempt - 1)),
                function (?Throwable $exception): bool {
                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    if ($exception instanceof RequestException) {
                        $status = $exception->response->status();

                        return $status === 429 || $status >= 500;
                    }

                    return false;
                },
            )->post($endpoint, [
                'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $userContent]]]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'responseSchema' => $responseSchema,
                    'temperature' => 0,
                    'seed' => self::SEED,
                ],
            ]);
        } catch (Throwable $exception) {
            // S4: never the exception message — it can echo response bodies or URLs.
            $summary = 'HTTP request to the model endpoint failed: '.$exception::class;

            if ($exception instanceof RequestException) {
                $summary .= " (HTTP {$exception->response->status()})";
                $this->record($startedAt, $model, $exception->response, AiUsageRecorder::describe($exception, 'http_'.$exception->response->status()));
            } else {
                $this->record($startedAt, $model, null, AiUsageRecorder::describe($exception, 'transport'));
            }

            return ExtractionResult::failed($summary);
        }

        if (! $response->successful()) {
            $this->record($startedAt, $model, $response, 'http_'.$response->status());

            return ExtractionResult::failed("Model endpoint returned HTTP {$response->status()}.");
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if (! is_string($text) || trim($text) === '') {
            // The tokens were billed even without text, so they are kept.
            $this->record($startedAt, $model, $response, 'no_text');

            return ExtractionResult::failed('Model response contained no text output.');
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            $this->record($startedAt, $model, $response, 'invalid_json');

            return ExtractionResult::failed('Model response text was not valid JSON.');
        }

        $this->record($startedAt, $model, $response);

        return ExtractionResult::succeeded($decoded, $model, hash('sha256', $text));
    }

    /**
     * One ai_usage_events row per generate() call. Token counts follow the
     * gate (GeminiService::recordUsage): output = candidates + thoughts.
     * $error null means success; otherwise a reason code or an exception class.
     */
    private function record(int $startedAt, ?string $model, ?Response $response, ?string $error = null): void
    {
        $usage = $response?->json('usageMetadata');
        $usage = is_array($usage) ? $usage : [];
        $thoughts = $this->tokenCount($usage['thoughtsTokenCount'] ?? null);
        $candidates = $this->tokenCount($usage['candidatesTokenCount'] ?? null);
        $modelVersion = $response?->json('modelVersion');

        $this->usage->record(
            provider: AiUsageRecorder::PROVIDER_GEMINI,
            feature: AiFeature::OpportunityExtraction,
            model: is_string($modelVersion) && $modelVersion !== '' ? $modelVersion : $model,
            status: $error === null ? AiUsageRecorder::STATUS_SUCCESS : AiUsageRecorder::STATUS_ERROR,
            inputTokens: $this->tokenCount($usage['promptTokenCount'] ?? null),
            outputTokens: $candidates === null && $thoughts === null ? null : ($candidates ?? 0) + ($thoughts ?? 0),
            cachedInputTokens: $this->tokenCount($usage['cachedContentTokenCount'] ?? null),
            reasoningTokens: $thoughts,
            latencyMs: (int) round((hrtime(true) - $startedAt) / 1_000_000),
            error: $error,
        );
    }

    private function tokenCount(mixed $value): ?int
    {
        return is_numeric($value) ? max(0, (int) $value) : null;
    }

    private function modelIdentifierFrom(string $endpoint): string
    {
        if (preg_match('#/models/([^:]+):#', $endpoint, $matches) === 1) {
            return $matches[1];
        }

        return 'unknown';
    }

    /**
     * CLA-806: consults TextGenerationManager lazily (avoids circular DI).
     * Returns null when no explicit override is set for opportunity_extraction.
     */
    private function resolveModelOverride(): ?string
    {
        try {
            return app(TextGenerationManager::class)
                ->resolveGeminiModelForFeature(AiFeature::OpportunityExtraction);
        } catch (\Throwable) {
            return null;
        }
    }

    private function substituteModel(string $url, string $model): ?string
    {
        $parts = parse_url($url) ?: [];
        $path = preg_replace('#/models/[^/:]+:#', '/models/'.rawurlencode($model).':', $parts['path'] ?? '', 1, $replaced);

        if ($replaced !== 1 || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .$path
            .(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
