<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\UnsafeVertexEndpointException;
use Modules\Intelligence\Services\VertexGeminiHttp;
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
 */
class GeminiStructuredClient
{
    public const MAX_ATTEMPTS = 5;

    private const BASE_DELAY_MS = 200;

    private const SEED = 42;

    public function __construct(
        private readonly GoogleServiceAccountAuthService $auth,
        private readonly VertexGeminiHttp $vertex,
    ) {}

    public function generate(string $systemInstruction, string $userContent, array $responseSchema): ExtractionResult
    {
        try {
            $endpoint = $this->vertex->endpoint();
        } catch (UnsafeVertexEndpointException $exception) {
            // S6: refused before the token is fetched or any request is built.
            return ExtractionResult::failed('Model endpoint refused: '.$exception::class);
        }

        $token = $this->auth->getAccessToken();

        if ($token === null) {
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
            }

            return ExtractionResult::failed($summary);
        }

        if (! $response->successful()) {
            return ExtractionResult::failed("Model endpoint returned HTTP {$response->status()}.");
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if (! is_string($text) || trim($text) === '') {
            return ExtractionResult::failed('Model response contained no text output.');
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            return ExtractionResult::failed('Model response text was not valid JSON.');
        }

        $modelIdentifier = $this->modelIdentifierFrom($endpoint);

        return ExtractionResult::succeeded($decoded, $modelIdentifier, hash('sha256', $text));
    }

    private function modelIdentifierFrom(string $endpoint): string
    {
        if (preg_match('#/models/([^:]+):#', $endpoint, $matches) === 1) {
            return $matches[1];
        }

        return 'unknown';
    }
}
