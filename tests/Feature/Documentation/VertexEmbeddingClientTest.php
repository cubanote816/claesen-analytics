<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\Rag\VertexEmbeddingClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LogicException;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-786 (S10, S12): Vertex embeddings client. Always europe-west1, metered, cached by text hash,
 * and the text, question or vector never reach a log, an error message or the usage table.
 */
class VertexEmbeddingClientTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/proj-eu/locations/europe-west1/publishers/google/models/text-multilingual-embedding-002:predict';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
        config([
            // The chat URL points at another region on purpose (dev uses us-central1).
            'services.gemini.url' => 'https://us-central1-aiplatform.googleapis.com/v1/projects/proj-eu/locations/us-central1/publishers/google/models/gemini-x:generateContent',
            'services.gemini.embedding' => [
                'enabled' => true, 'model' => 'text-multilingual-embedding-002', 'location' => 'europe-west1',
                'project' => null, 'dimensions' => 3, 'semantic_ratio' => 0.5,
            ],
        ]);
        $this->token('fake-token');
    }

    private function token(?string $token): void
    {
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andReturn($token));
    }

    /** Fake that answers every request with one vector per instance: [length, 0, 0]. */
    private function vertexAnswers(int $tokensEach = 4): void
    {
        Http::fake(function (Request $request) use ($tokensEach) {
            $dimensions = $request->data()['parameters']['outputDimensionality'];
            $predictions = array_map(fn (array $i): array => ['embeddings' => [
                'values' => [(float) mb_strlen($i['content']), ...array_fill(0, $dimensions - 1, 0.0)],
                'statistics' => ['token_count' => $tokensEach, 'truncated' => false],
            ]], $request->data()['instances']);

            return Http::response(['predictions' => $predictions]);
        });
    }

    /** @return list<Request> */
    private function sent(): array
    {
        return array_map(fn (array $pair): Request => $pair[0], Http::recorded()->all());
    }

    public function test_it_posts_to_europe_west1_even_when_the_chat_url_is_another_region(): void
    {
        $this->vertexAnswers();

        $vectors = app(VertexEmbeddingClient::class)->embed(['hello'], 'RETRIEVAL_QUERY');

        $this->assertSame([[5.0, 0.0, 0.0]], $vectors);
        $request = $this->sent()[0];
        $this->assertSame(self::URL, $request->url()); // project parsed from services.gemini.url
        $this->assertSame('Bearer fake-token', $request->header('Authorization')[0]);
    }

    public function test_an_explicit_project_wins_over_the_one_in_the_chat_url(): void
    {
        config(['services.gemini.embedding.project' => 'other-project']);
        $this->vertexAnswers();

        app(VertexEmbeddingClient::class)->embed(['hello'], 'RETRIEVAL_QUERY');

        $this->assertStringContainsString('/projects/other-project/locations/europe-west1/', $this->sent()[0]->url());
    }

    public function test_the_body_carries_content_task_type_and_dimensions(): void
    {
        $this->vertexAnswers();

        app(VertexEmbeddingClient::class)->embed(['one', 'two'], 'RETRIEVAL_DOCUMENT');

        $this->assertSame([
            'instances' => [
                ['content' => 'one', 'task_type' => 'RETRIEVAL_DOCUMENT'],
                ['content' => 'two', 'task_type' => 'RETRIEVAL_DOCUMENT'],
            ],
            'parameters' => ['outputDimensionality' => 3],
        ], $this->sent()[0]->data());
    }

    public function test_texts_are_sent_in_batches_of_fifty_and_order_is_kept(): void
    {
        $this->vertexAnswers();
        $texts = array_map(fn (int $i): string => str_repeat('x', $i + 1), range(0, 119));

        $vectors = app(VertexEmbeddingClient::class)->embed($texts, 'RETRIEVAL_DOCUMENT');

        $this->assertSame([50, 50, 20], array_map(fn (Request $r): int => count($r->data()['instances']), $this->sent()));
        $this->assertSame(array_map(fn (int $i): array => [(float) ($i + 1), 0.0, 0.0], range(0, 119)), $vectors);
        $this->assertSame(3, AiUsageEvent::query()->count());
    }

    public function test_a_cached_text_is_never_embedded_twice(): void
    {
        $this->vertexAnswers();
        $client = app(VertexEmbeddingClient::class);

        $client->embed(['alpha', 'beta'], 'RETRIEVAL_DOCUMENT');
        $again = $client->embed(['beta', 'gamma', 'alpha'], 'RETRIEVAL_DOCUMENT');

        $this->assertCount(2, $this->sent());
        $this->assertSame([4.0, 0.0, 0.0], $again[0]);
        $this->assertSame(['gamma'], array_column($this->sent()[1]->data()['instances'], 'content'));
        $this->assertSame([5.0, 0.0, 0.0], $again[2]);
        $this->assertSame(2, AiUsageEvent::query()->count(), 'a cache hit makes no call, so it records no row');
    }

    public function test_the_cache_is_per_task_model_and_dimensions(): void
    {
        $this->vertexAnswers();
        $client = app(VertexEmbeddingClient::class);

        $client->embed(['same'], 'RETRIEVAL_DOCUMENT');
        $client->embed(['same'], 'RETRIEVAL_QUERY');
        config(['services.gemini.embedding.model' => 'other-model']);
        $client->embed(['same'], 'RETRIEVAL_QUERY');
        config(['services.gemini.embedding.dimensions' => 5]);
        $client->embed(['same'], 'RETRIEVAL_QUERY');

        $this->assertCount(4, $this->sent());
    }

    public function test_documents_are_cached_forever_and_queries_for_one_day(): void
    {
        $this->vertexAnswers();
        $client = app(VertexEmbeddingClient::class);
        $client->embed(['doc text'], 'RETRIEVAL_DOCUMENT');
        $client->embed(['a question'], 'RETRIEVAL_QUERY');

        $this->travel(2)->days();
        $client->embed(['doc text'], 'RETRIEVAL_DOCUMENT');
        $this->assertCount(2, $this->sent());

        $client->embed(['a question'], 'RETRIEVAL_QUERY');
        $this->assertCount(3, $this->sent());
    }

    public function test_every_call_is_metered_without_the_text(): void
    {
        $this->vertexAnswers(7);

        app(VertexEmbeddingClient::class)->embed(['very secret question', 'another'], 'RETRIEVAL_QUERY');

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('gemini', $event->provider);
        $this->assertSame(AiFeature::DocsEmbedding, $event->feature);
        $this->assertSame('intelligence', $event->module);
        $this->assertSame('text-multilingual-embedding-002', $event->model);
        $this->assertSame(14, $event->input_tokens);
        $this->assertNull($event->output_tokens);
        $this->assertSame('success', $event->status);
        $this->assertNull($event->error);
        $this->assertNotNull($event->latency_ms);
        $this->assertStringNotContainsString('secret', json_encode($event->getAttributes()));
    }

    public function test_an_http_error_is_metered_and_thrown_without_the_text(): void
    {
        Http::fake([self::URL => Http::response('quota for very secret question', 429)]);

        try {
            app(VertexEmbeddingClient::class)->embed(['very secret question'], 'RETRIEVAL_QUERY');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('secret', $e->getMessage());
            $this->assertStringContainsString('429', $e->getMessage());
        }

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertSame(AiFeature::DocsEmbedding, $event->feature);
        $this->assertNull($event->input_tokens);
        $this->assertSame('RuntimeException: http_429', $event->error);
    }

    public function test_a_connection_failure_is_metered_and_wrapped(): void
    {
        Http::fake([self::URL => Http::failedConnection('cURL error 7 for very secret question')]);

        try {
            app(VertexEmbeddingClient::class)->embed(['very secret question'], 'RETRIEVAL_QUERY');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }

        $this->assertSame('RuntimeException: transport', AiUsageEvent::query()->sole()->error);
    }

    public function test_a_failed_batch_leaves_nothing_half_cached(): void
    {
        Http::fake([self::URL => Http::sequence()->push('boom', 500)->push(['predictions' => [
            ['embeddings' => ['values' => [1.0, 0.0, 0.0], 'statistics' => ['token_count' => 1]]],
        ]])]);

        try {
            app(VertexEmbeddingClient::class)->embed(['one'], 'RETRIEVAL_DOCUMENT');
        } catch (RuntimeException) {
        }
        app(VertexEmbeddingClient::class)->embed(['one'], 'RETRIEVAL_DOCUMENT');

        $this->assertCount(2, $this->sent());
    }

    public function test_a_missing_token_fails_before_any_request(): void
    {
        $this->token(null);
        Http::fake();

        $this->expectException(RuntimeException::class);
        try {
            app(VertexEmbeddingClient::class)->embed(['x'], 'RETRIEVAL_QUERY');
        } finally {
            Http::assertNothingSent();
            $this->assertSame('RuntimeException: missing_token', AiUsageEvent::query()->sole()->error);
        }
    }

    public function test_missing_project_fails_before_any_request(): void
    {
        config(['services.gemini.url' => null]);
        Http::fake();

        try {
            app(VertexEmbeddingClient::class)->embed(['x'], 'RETRIEVAL_QUERY');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('project', $e->getMessage());
        }

        Http::assertNothingSent();
        $this->assertSame('RuntimeException: missing_endpoint', AiUsageEvent::query()->sole()->error);
    }

    public function test_a_malformed_answer_is_an_error_not_a_wrong_vector(): void
    {
        Http::fake([self::URL => Http::response(['predictions' => []])]);

        $this->expectException(RuntimeException::class);
        try {
            app(VertexEmbeddingClient::class)->embed(['x'], 'RETRIEVAL_QUERY');
        } finally {
            $this->assertSame('RuntimeException: bad_response', AiUsageEvent::query()->sole()->error);
        }
    }

    public function test_nothing_is_logged_with_the_text(): void
    {
        Log::spy();
        $this->vertexAnswers();

        app(VertexEmbeddingClient::class)->embed(['very secret question'], 'RETRIEVAL_QUERY');

        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
    }

    public function test_any_location_other_than_europe_west1_is_rejected_before_auth_or_sending(): void
    {
        config(['services.gemini.embedding.location' => 'us-central1']);
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldNotReceive('getAccessToken'));
        Http::fake();

        try {
            app(VertexEmbeddingClient::class)->embed(['very secret question'], 'RETRIEVAL_QUERY');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('europe-west1', $e->getMessage());
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_a_redirect_is_a_failure_and_is_not_followed(): void
    {
        Http::fake([self::URL => Http::response('', 307, ['Location' => 'https://us-central1-aiplatform.googleapis.com/elsewhere'])]);

        try {
            app(VertexEmbeddingClient::class)->embed(['very secret question'], 'RETRIEVAL_QUERY');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('HTTP 307', $e->getMessage());
        }

        $this->assertCount(1, $this->sent());
        $this->assertSame('RuntimeException: http_307', AiUsageEvent::query()->sole()->error);
    }

    public function test_requests_are_sent_with_redirects_disabled(): void
    {
        $this->vertexAnswers();
        $options = null;
        Http::globalMiddleware(function (callable $handler) use (&$options) {
            return function ($request, array $o) use ($handler, &$options) {
                $options = $o;

                return $handler($request, $o);
            };
        });

        app(VertexEmbeddingClient::class)->embed(['hello'], 'RETRIEVAL_QUERY');

        $this->assertFalse($options['allow_redirects'] ?? true);
    }

    public static function authFailures(): array
    {
        return [
            'connection' => [fn () => new ConnectionException('cURL error 28 oauth2.googleapis.com/token very secret question')],
            'runtime' => [fn () => new RuntimeException('OAuth body very secret question')],
            'other' => [fn () => new LogicException('very secret question')],
        ];
    }

    #[DataProvider('authFailures')]
    public function test_an_auth_failure_is_metered_and_rethrown_sanitized(\Closure $failure): void
    {
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andThrow($failure()));
        Http::fake();

        try {
            app(VertexEmbeddingClient::class)->embed(['very secret question'], 'RETRIEVAL_QUERY');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame(RuntimeException::class, $e::class);
            $this->assertNull($e->getPrevious());
            $this->assertStringNotContainsString('secret', $e->getMessage());
            $this->assertStringNotContainsString('google', $e->getMessage());
        }

        Http::assertNothingSent();
        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertSame(AiFeature::DocsEmbedding, $event->feature);
        $this->assertSame('RuntimeException: auth_failed', $event->error);
    }

    public function test_duplicate_texts_are_sent_once_and_the_vector_fans_out_to_every_position(): void
    {
        $this->vertexAnswers();

        $vectors = app(VertexEmbeddingClient::class)->embed(['aa', 'b', 'aa', 'aa', 'b'], 'RETRIEVAL_DOCUMENT');

        $this->assertCount(1, $this->sent());
        $this->assertSame(['aa', 'b'], array_column($this->sent()[0]->data()['instances'], 'content'));
        $this->assertSame([[2.0, 0.0, 0.0], [1.0, 0.0, 0.0], [2.0, 0.0, 0.0], [2.0, 0.0, 0.0], [1.0, 0.0, 0.0]], $vectors);
    }

    public function test_no_texts_send_nothing(): void
    {
        Http::fake();

        $this->assertSame([], app(VertexEmbeddingClient::class)->embed([], 'RETRIEVAL_QUERY'));
        Http::assertNothingSent();
        $this->assertSame(0, AiUsageEvent::query()->count());
    }

    /** CLA-792 (S17): the default model survives the 2027-04-01 retirement of text-multilingual-embedding-002. */
    public function test_the_default_model_is_gemini_embedding_001_at_768_dimensions(): void
    {
        $saved = [getenv('DOCS_EMBEDDING_MODEL'), getenv('DOCS_EMBEDDING_DIMENSIONS')];
        $server = [$_SERVER['DOCS_EMBEDDING_MODEL'] ?? null, $_SERVER['DOCS_EMBEDDING_DIMENSIONS'] ?? null];
        $env = [$_ENV['DOCS_EMBEDDING_MODEL'] ?? null, $_ENV['DOCS_EMBEDDING_DIMENSIONS'] ?? null];
        foreach (['DOCS_EMBEDDING_MODEL', 'DOCS_EMBEDDING_DIMENSIONS'] as $name) {
            putenv($name);
            unset($_SERVER[$name], $_ENV[$name]);
        }

        try {
            $embedding = (require base_path('config/services.php'))['gemini']['embedding'];
        } finally {
            foreach (['DOCS_EMBEDDING_MODEL', 'DOCS_EMBEDDING_DIMENSIONS'] as $i => $name) {
                if ($saved[$i] !== false) {
                    putenv($name.'='.$saved[$i]);
                }
                if ($server[$i] !== null) {
                    $_SERVER[$name] = $server[$i];
                }
                if ($env[$i] !== null) {
                    $_ENV[$name] = $env[$i];
                }
            }
        }

        $this->assertSame('gemini-embedding-001', $embedding['model']);
        $this->assertSame(768, $embedding['dimensions']);
        $this->assertSame('europe-west1', $embedding['location']);
        $this->assertFalse($embedding['enabled']);
    }

    /** CLA-792 (S18): gemini-embedding-001 accepts a single input text per :predict request. */
    public function test_gemini_embedding_models_get_one_text_per_request_and_order_is_kept(): void
    {
        config(['services.gemini.embedding.model' => 'gemini-embedding-001']);
        $this->vertexAnswers(3);

        $vectors = app(VertexEmbeddingClient::class)->embed(['a', 'bb', 'a', 'ccc'], 'RETRIEVAL_DOCUMENT');

        $sent = $this->sent();
        $this->assertSame([1, 1, 1], array_map(fn (Request $r): int => count($r->data()['instances']), $sent));
        $this->assertSame(['a', 'bb', 'ccc'], array_map(fn (Request $r): string => $r->data()['instances'][0]['content'], $sent));
        $this->assertStringEndsWith('/locations/europe-west1/publishers/google/models/gemini-embedding-001:predict', $sent[0]->url());
        $this->assertSame(['outputDimensionality' => 3], $sent[0]->data()['parameters']);
        $this->assertSame([[1.0, 0.0, 0.0], [1.0, 0.0, 0.0], [1.0, 0.0, 0.0], [1.0, 0.0, 0.0]], $vectors);
        $events = AiUsageEvent::query()->get();
        $this->assertCount(3, $events, 'one metered row per call');
        $this->assertSame(['gemini-embedding-001'], $events->pluck('model')->unique()->values()->all());
        $this->assertSame(9, (int) $events->sum('input_tokens'));
    }

    /** CLA-792 (S19): reduced gemini-embedding-001 vectors must be normalized by the client. */
    public function test_gemini_embedding_vectors_are_l2_normalized_and_cached_normalized(): void
    {
        config(['services.gemini.embedding.model' => 'gemini-embedding-001']);
        Http::fake(['*' => Http::response(['predictions' => [['embeddings' => [
            'values' => [3.0, 4.0, 0.0], 'statistics' => ['token_count' => 2, 'truncated' => false],
        ]]]])]);
        $client = app(VertexEmbeddingClient::class);

        $this->assertSame([[0.6, 0.8, 0.0]], $client->embed(['norm me'], 'RETRIEVAL_QUERY'));
        $this->assertSame([[0.6, 0.8, 0.0]], $client->embed(['norm me'], 'RETRIEVAL_QUERY'));
        $this->assertCount(1, $this->sent());
    }

    public function test_a_zero_gemini_embedding_vector_is_a_bad_response(): void
    {
        config(['services.gemini.embedding.model' => 'gemini-embedding-001']);
        Http::fake(['*' => Http::response(['predictions' => [['embeddings' => ['values' => [0.0, 0.0, 0.0]]]]])]);

        try {
            app(VertexEmbeddingClient::class)->embed(['zero'], 'RETRIEVAL_QUERY');
            $this->fail('a zero vector cannot be normalized');
        } catch (RuntimeException $e) {
            $this->assertSame('Vertex embeddings: unexpected response.', $e->getMessage());
        }
        $this->assertSame('error', AiUsageEvent::query()->sole()->status);
    }

    /** Preserve: text-multilingual-embedding-002 vectors are returned exactly as Vertex sends them. */
    public function test_text_multilingual_vectors_are_not_rescaled(): void
    {
        Http::fake(['*' => Http::response(['predictions' => [['embeddings' => ['values' => [3.0, 4.0, 0.0]]]]])]);

        $this->assertSame([[3.0, 4.0, 0.0]], app(VertexEmbeddingClient::class)->embed(['as is'], 'RETRIEVAL_QUERY'));
    }
}
