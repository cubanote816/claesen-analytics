<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Services\AiUsageRecorder;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use RuntimeException;

/**
 * CLA-786: text embeddings from Vertex AI for the docs search, always in the configured location
 * (`europe-west1`), never the region of the chat URL. Every call is metered (AiUsageRecorder, feature
 * docs_embedding) and every vector is cached by sha256(model|task|dimensions|text), so unchanged text is
 * never embedded twice. The text, the question and the vectors never reach a log, an error message
 * or the usage table. Contract: docs/rag/README.md → Embeddings and hybrid search.
 */
final class VertexEmbeddingClient
{
    public const TASK_DOCUMENT = 'RETRIEVAL_DOCUMENT';

    public const TASK_QUERY = 'RETRIEVAL_QUERY';

    private const BATCH = 50;

    private const QUERY_TTL_SECONDS = 86400;

    public function __construct(
        private readonly GoogleServiceAccountAuthService $auth,
        private readonly AiUsageRecorder $usage,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('services.gemini.embedding.enabled');
    }

    public static function model(): string
    {
        return (string) config('services.gemini.embedding.model');
    }

    public static function dimensions(): int
    {
        return (int) config('services.gemini.embedding.dimensions');
    }

    public static function semanticRatio(): float
    {
        return (float) config('services.gemini.embedding.semantic_ratio');
    }

    /**
     * @param  list<string>  $texts
     * @param  self::TASK_*  $taskType
     * @return list<list<float>> one vector per text, same order
     */
    public function embed(array $texts, string $taskType): array
    {
        $vectors = [];
        $missing = [];
        foreach (array_values($texts) as $position => $text) {
            $cached = Cache::get($this->cacheKey($taskType, $text));
            if (is_array($cached)) {
                $vectors[$position] = $cached;
            } else {
                $missing[$position] = $text;
            }
        }

        foreach (array_chunk($missing, self::BATCH, true) as $batch) {
            $fresh = $this->request(array_values($batch), $taskType);
            foreach (array_keys($batch) as $offset => $position) {
                $vectors[$position] = $fresh[$offset];
                $this->remember($taskType, $batch[$position], $fresh[$offset]);
            }
        }

        ksort($vectors);

        return array_values($vectors);
    }

    /**
     * One metered Vertex call.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    private function request(array $texts, string $taskType): array
    {
        $startedAt = microtime(true);
        $model = self::model();

        try {
            $url = $this->endpoint();
            $token = $this->auth->getAccessToken();
            if (empty($token)) {
                throw new RuntimeException('Vertex embeddings: access token unavailable.');
            }

            try {
                $response = Http::withToken($token)->acceptJson()->asJson()
                    ->timeout((int) config('services.gemini.timeout', 30))
                    ->connectTimeout((int) config('services.gemini.connect_timeout', 10))
                    ->post($url, [
                        'instances' => array_map(fn (string $text): array => ['content' => $text, 'task_type' => $taskType], $texts),
                        'parameters' => ['outputDimensionality' => self::dimensions()],
                    ]);
            } catch (ConnectionException) {
                // The exception message can echo the request: report the fact only.
                throw new RuntimeException('Vertex embeddings: the request failed (connection).');
            }

            if ($response->failed()) {
                throw new RuntimeException('Vertex embeddings: HTTP '.$response->status());
            }

            $predictions = $response->json('predictions');
            if (! is_array($predictions) || count($predictions) !== count($texts)) {
                throw new RuntimeException('Vertex embeddings: unexpected response.');
            }

            $vectors = [];
            $tokens = 0;
            foreach ($predictions as $prediction) {
                $values = $prediction['embeddings']['values'] ?? null;
                if (! is_array($values) || count($values) !== self::dimensions()) {
                    throw new RuntimeException('Vertex embeddings: unexpected response.');
                }
                $vectors[] = array_map('floatval', $values);
                $tokens += (int) ($prediction['embeddings']['statistics']['token_count'] ?? 0);
            }
        } catch (RuntimeException $e) {
            $this->record($model, $startedAt, $e, null, $this->reason($e));

            throw $e;
        }

        $this->record($model, $startedAt, null, $tokens);

        return $vectors;
    }

    private function endpoint(): string
    {
        $location = (string) config('services.gemini.embedding.location');
        $project = (string) (config('services.gemini.embedding.project')
            ?: (preg_match('#/projects/([^/]+)/#', (string) config('services.gemini.url'), $m) ? $m[1] : ''));
        $model = self::model();

        if ($location === '' || $project === '' || $model === '') {
            throw new RuntimeException('Vertex embeddings are not configured: set the project (DOCS_EMBEDDING_PROJECT or GEMINI_API_URL), location and model.');
        }

        return "https://{$location}-aiplatform.googleapis.com/v1/projects/{$project}/locations/{$location}/publishers/google/models/{$model}:predict";
    }

    private function reason(RuntimeException $e): string
    {
        $message = $e->getMessage();

        return match (true) {
            str_contains($message, 'not configured') => 'missing_endpoint',
            str_contains($message, 'token') => 'missing_token',
            str_contains($message, '(connection)') => 'transport',
            preg_match('/HTTP (\d+)/', $message, $m) === 1 => 'http_'.$m[1],
            default => 'bad_response',
        };
    }

    private function record(string $model, float $startedAt, ?RuntimeException $failure, ?int $tokens, ?string $reason = null): void
    {
        $this->usage->record(
            provider: AiUsageRecorder::PROVIDER_GEMINI,
            feature: AiFeature::DocsEmbedding,
            model: $model,
            status: $failure === null ? AiUsageRecorder::STATUS_SUCCESS : AiUsageRecorder::STATUS_ERROR,
            inputTokens: $tokens,
            latencyMs: (int) round((microtime(true) - $startedAt) * 1000),
            error: $failure === null ? null : AiUsageRecorder::describe($failure, $reason),
        );
    }

    private function cacheKey(string $taskType, string $text): string
    {
        return 'docs_embedding:'.hash('sha256', implode('|', [self::model(), $taskType, self::dimensions(), $text]));
    }

    /** @param list<float> $vector documents never expire (the text is the key); questions live one day */
    private function remember(string $taskType, string $text, array $vector): void
    {
        $key = $this->cacheKey($taskType, $text);
        $taskType === self::TASK_DOCUMENT
            ? Cache::forever($key, $vector)
            : Cache::put($key, $vector, self::QUERY_TTL_SECONDS);
    }
}
