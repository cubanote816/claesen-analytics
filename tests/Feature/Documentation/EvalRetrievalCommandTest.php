<?php

namespace Tests\Feature\Documentation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Tests\TestCase;

/**
 * CLA-785: `docs:eval-retrieval` computes recall@k and MRR from the evaluation files and the
 * search results. Meilisearch is faked with one canned answer per question.
 */
class EvalRetrievalCommandTest extends TestCase
{
    use RefreshDatabase; // the embeddings cases write ai_usage_events rows

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/eval-retrieval-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->dir);
        config(['services.meilisearch' => ['host' => 'http://meili.test', 'key' => null, 'docs_index' => 'docs_chunks']]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /** @param list<array{question: string, expected: list<string>}> $cases */
    private function evalFile(string $locale, array $cases): void
    {
        file_put_contents("{$this->dir}/{$locale}.jsonl", implode("\n", array_map(fn (array $c): string => json_encode($c), $cases))."\n");
    }

    /** @param array<string, list<string>> $answers question => ranked chunk ids */
    private function searchReturns(array $answers): void
    {
        Http::fake(function (Request $request) use ($answers) {
            $ids = $answers[$request->data()['q']] ?? [];

            return Http::response(['hits' => array_map(fn (string $id): array => ['chunk_id' => $id], $ids)]);
        });
    }

    private function seedFiles(): void
    {
        $this->evalFile('en', [
            // Upper case on purpose: the command lower-cases questions (case-sensitive stop words).
            ['question' => 'First', 'expected' => ['A:en:a']],
            ['question' => 'second', 'expected' => ['B:en:b', 'B:en:c']],
            ['question' => 'third', 'expected' => ['C:en:d']],
            ['question' => 'fourth', 'expected' => ['D:en:e']],
        ]);
        $this->searchReturns([
            'first' => ['A:en:a', 'X:en:x'],            // rank 1
            'second' => ['X:en:x', 'Y:en:y', 'B:en:c'],  // rank 3
            'third' => ['X:en:x', 'Y:en:y', 'Z:en:z', 'W:en:w'], // miss
            'fourth' => [],                               // miss, nothing
        ]);
    }

    public function test_it_prints_recall_and_mrr_per_locale(): void
    {
        $this->seedFiles();

        // recall = 2/4, MRR = (1 + 1/3 + 0 + 0) / 4
        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--k' => 5])
            ->assertSuccessful()
            ->expectsOutputToContain('[en] questions: 4, recall@5: 0.500, MRR: 0.333');
    }

    public function test_it_lists_the_misses_with_expected_ids_and_the_top_three_got(): void
    {
        $this->seedFiles();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir])
            ->assertSuccessful()
            ->expectsOutputToContain('miss: third')
            ->expectsOutputToContain('expected: C:en:d')
            ->expectsOutputToContain('got: X:en:x, Y:en:y, Z:en:z')
            ->expectsOutputToContain('miss: fourth')
            ->expectsOutputToContain('got: (nothing)')
            ->doesntExpectOutputToContain('miss: first');
    }

    public function test_it_searches_without_the_permission_filter_and_with_k_and_the_locale(): void
    {
        $this->seedFiles();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--k' => 3])->assertSuccessful();

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'http://meili.test/indexes/docs_chunks/search'
                && $body['filter'] === 'locale = "en"'
                && $body['limit'] === 3
                && ($body['matchingStrategy'] ?? null) === 'frequency'
                && ! str_contains($body['filter'], 'allow');
        });
    }

    public function test_it_evaluates_every_file_or_only_the_requested_locales(): void
    {
        $this->evalFile('en', [['question' => 'first', 'expected' => ['A:en:a']]]);
        $this->evalFile('nl', [['question' => 'eerste', 'expected' => ['A:nl:a']]]);
        $this->searchReturns(['first' => ['A:en:a'], 'eerste' => ['A:nl:a']]);

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir])
            ->assertSuccessful()
            ->expectsOutputToContain('[en] questions: 1')
            ->expectsOutputToContain('[nl] questions: 1, recall@5: 1.000, MRR: 1.000');

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--locale' => ['nl']])
            ->assertSuccessful()
            ->doesntExpectOutputToContain('[en]');
    }

    public function test_it_exits_zero_below_any_recall_unless_a_minimum_is_asked(): void
    {
        $this->seedFiles();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--min-recall' => '0.5'])->assertSuccessful();
        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--min-recall' => '0.6'])
            ->assertFailed()
            ->expectsOutputToContain('Recall@5 is below 0.6 for: en');
    }

    public function test_empty_eval_directory_fails(): void
    {
        Http::fake()->preventStrayRequests();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--min-recall' => '0.5'])
            ->expectsOutput('No evaluation sets found.')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_a_requested_locale_without_a_file_fails_and_sends_nothing(): void
    {
        $this->evalFile('en', [['question' => 'first', 'expected' => ['A:en:a']]]);
        Http::fake()->preventStrayRequests();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--locale' => ['nl']])
            ->expectsOutput('No evaluation sets found.')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_an_empty_eval_file_fails_clearly(): void
    {
        file_put_contents("{$this->dir}/en.jsonl", "\n");
        Http::fake()->preventStrayRequests();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir])
            ->expectsOutputToContain('The evaluation set for locale en has no questions')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_it_fails_clearly_without_a_configured_host(): void
    {
        config(['services.meilisearch.host' => null]);
        $this->seedFiles();
        Http::fake()->preventStrayRequests();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir])
            ->assertFailed()
            ->expectsOutputToContain('Meilisearch is not configured: set MEILISEARCH_HOST');

        Http::assertNothingSent();
    }

    public function test_it_fails_when_meilisearch_fails(): void
    {
        $this->evalFile('en', [['question' => 'first', 'expected' => ['A:en:a']]]);
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir])
            ->assertFailed()
            ->expectsOutputToContain('Meilisearch request failed: boom');
    }

    private function embeddingsOn(): void
    {
        config(['services.gemini.embedding' => [
            'enabled' => true, 'model' => 'text-multilingual-embedding-002', 'location' => 'europe-west1', 'project' => 'p',
            'dimensions' => 3, 'semantic_ratio' => 0.4,
        ]]);
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andReturn('fake-token'));
    }

    /** Vertex answers a vector per instance; Meilisearch the canned hits. */
    private function hybridFake(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'aiplatform')) {
                return Http::response(['predictions' => array_map(fn (): array => ['embeddings' => ['values' => [1.0, 2.0, 3.0], 'statistics' => ['token_count' => 2]]], $request->data()['instances'])]);
            }

            return Http::response(['hits' => [['chunk_id' => 'A:en:a']]]);
        });
    }

    /** @return list<array<string, mixed>> */
    private function searchBodies(): array
    {
        $bodies = [];
        foreach (Http::recorded() as [$request]) {
            if (str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/search')) {
                $bodies[] = $request->data();
            }
        }

        return $bodies;
    }

    public function test_with_embeddings_on_every_question_is_searched_hybrid_with_the_configured_ratio(): void
    {
        $this->embeddingsOn();
        $this->evalFile('en', [['question' => 'First', 'expected' => ['A:en:a']], ['question' => 'Second', 'expected' => ['A:en:a']]]);
        $this->hybridFake();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir])->assertSuccessful()->expectsOutputToContain('recall@5: 1.000');

        $bodies = $this->searchBodies();
        $this->assertCount(2, $bodies);
        foreach ($bodies as $body) {
            $this->assertSame(['embedder' => 'docs', 'semanticRatio' => 0.4], $body['hybrid']);
            $this->assertSame([1.0, 2.0, 3.0], $body['vector']);
        }
        $contents = [];
        foreach (Http::recorded() as [$request]) {
            if (str_contains($request->url(), 'aiplatform')) {
                array_push($contents, ...array_column($request->data()['instances'], 'content'));
            }
        }
        $this->assertSame(['first', 'second'], $contents);
    }

    public function test_the_semantic_ratio_option_overrides_the_configured_one(): void
    {
        $this->embeddingsOn();
        $this->evalFile('en', [['question' => 'First', 'expected' => ['A:en:a']]]);
        $this->hybridFake();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--semantic-ratio' => '0.9'])->assertSuccessful();

        $this->assertSame(0.9, $this->searchBodies()[0]['hybrid']['semanticRatio']);
    }

    public function test_an_invalid_semantic_ratio_or_one_without_embeddings_fails_and_sends_nothing(): void
    {
        $this->evalFile('en', [['question' => 'First', 'expected' => ['A:en:a']]]);
        Http::fake();

        $this->embeddingsOn();
        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--semantic-ratio' => '1.5'])
            ->assertFailed()->expectsOutputToContain('--semantic-ratio must be a number between 0 and 1.');

        config(['services.gemini.embedding.enabled' => false]);
        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir, '--semantic-ratio' => '0.5'])
            ->assertFailed()->expectsOutputToContain('--semantic-ratio needs embeddings: set DOCS_SEARCH_EMBEDDINGS=true.');

        Http::assertNothingSent();
    }

    public function test_with_embeddings_off_the_search_is_keyword_only_and_vertex_is_never_called(): void
    {
        config(['services.gemini.embedding.enabled' => false]);
        $this->seedFiles();

        $this->artisan('docs:eval-retrieval', ['--eval-dir' => $this->dir])->assertSuccessful();

        foreach ($this->searchBodies() as $body) {
            $this->assertArrayNotHasKey('hybrid', $body);
            $this->assertArrayNotHasKey('vector', $body);
        }
        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('aiplatform', $request->url());
        }
    }
}
