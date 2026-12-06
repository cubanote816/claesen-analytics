<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\Rag\GuideChunks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-788 (S14, S15): `docs:index-chunks --rebuild` builds `{index}__next`, validates it and swaps it in;
 * the incremental sync refuses when the live index was built in another embedding mode.
 * Meilisearch is faked with an in-memory, multi-index server that applies `swap-indexes`.
 */
class RebuildDocumentationIndexTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPanelSites;

    private const LIVE = 'docs_chunks';

    private const NEXT = 'docs_chunks__next';

    private const MODE_ON = 'text-multilingual-embedding-002@3';

    /** @var array<string, array{docs: array<string, array<string, mixed>>, embedders: array<string, mixed>}> */
    private array $indexes = [];

    /** @var array<int, string> task uid => status */
    private array $tasks = [];

    private int $nextTask = 0;

    /** Documents of the staging index silently dropped on upsert (count mismatch). */
    private int $dropOnUpsert = 0;

    /** Locales whose searches return nothing. */
    private array $noHitsFor = [];

    private bool $failDocumentTasks = false;

    private bool $failSwap = false;

    private bool $failVertex = false;

    private string $evalDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPanelSites();
        foreach (GuideChunks::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config([
            'services.meilisearch' => ['host' => 'http://meili.test', 'key' => null, 'docs_index' => self::LIVE],
            'services.gemini.embedding.enabled' => false,
        ]);
        $this->evalDir = sys_get_temp_dir().'/rebuild-eval-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->evalDir);
        $this->fakeMeilisearch();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->evalDir);

        parent::tearDown();
    }

    private function embeddingsOn(): void
    {
        config(['services.gemini.embedding' => [
            'enabled' => true, 'model' => 'text-multilingual-embedding-002', 'location' => 'europe-west1', 'project' => 'p',
            'dimensions' => 3, 'semantic_ratio' => 0.5,
        ]]);
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andReturn('fake-token'));
    }

    private function task(string $status = 'succeeded')
    {
        $this->tasks[++$this->nextTask] = $status;

        return Http::response(['taskUid' => $this->nextTask], 202);
    }

    private function fakeMeilisearch(): void
    {
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();
            $body = $request->data();

            if (str_contains($request->url(), 'aiplatform.googleapis.com')) {
                if ($this->failVertex) {
                    return Http::response('boom', 500);
                }

                return Http::response(['predictions' => array_map(fn (array $i): array => ['embeddings' => [
                    'values' => [(float) mb_strlen($i['content']), 0.0, 0.0],
                    'statistics' => ['token_count' => 2],
                ]], $body['instances'])]);
            }

            if ($method === 'GET' && preg_match('#^/tasks/(\d+)$#', $path, $m)) {
                return Http::response(['status' => $this->tasks[(int) $m[1]] ?? 'succeeded', 'error' => ['message' => 'task boom']]);
            }
            if ($method === 'POST' && $path === '/indexes') {
                $this->indexes[$body['uid']] ??= ['docs' => [], 'embedders' => []];

                return $this->task();
            }
            if ($method === 'POST' && $path === '/swap-indexes') {
                if ($this->failSwap) {
                    return $this->task('failed');
                }
                foreach ($body as $swap) {
                    [$a, $b] = $swap['indexes'];
                    if (! isset($this->indexes[$a]) || (! $swap['rename'] && ! isset($this->indexes[$b])) || ($swap['rename'] && isset($this->indexes[$b]))) {
                        return $this->task('failed');
                    }
                    if ($swap['rename']) {
                        $this->indexes[$b] = $this->indexes[$a];
                        unset($this->indexes[$a]);
                    } else {
                        [$this->indexes[$a], $this->indexes[$b]] = [$this->indexes[$b], $this->indexes[$a]];
                    }
                }

                return $this->task();
            }

            if (! preg_match('#^/indexes/([^/]+)(/.*)?$#', $path, $m)) {
                return Http::response(['message' => "unexpected {$method} {$path}"], 500);
            }
            [$uid, $rest] = [$m[1], $m[2] ?? ''];
            if (! isset($this->indexes[$uid])) {
                return Http::response(['code' => 'index_not_found', 'message' => 'not found'], 404);
            }
            $index = &$this->indexes[$uid];

            return match (true) {
                $method === 'GET' && $rest === '' => Http::response(['uid' => $uid]),
                $method === 'DELETE' && $rest === '' => (function () use ($uid) {
                    unset($this->indexes[$uid]);

                    return $this->task();
                })(),
                $method === 'GET' && $rest === '/stats' => Http::response(['numberOfDocuments' => count($index['docs'])]),
                $method === 'GET' && $rest === '/settings/embedders' => Http::response($index['embedders']),
                $method === 'PATCH' && $rest === '/settings' => (function () use (&$index, $body) {
                    if (array_key_exists('embedders', $body)) {
                        $index['embedders'] = $body['embedders'] ?? [];
                    }

                    return $this->task();
                })(),
                $method === 'GET' && $rest === '/documents' => Http::response((function () use ($index, $body) {
                    $fields = array_filter(explode(',', (string) ($body['fields'] ?? '')));
                    $rows = array_map(
                        fn (array $d): array => $fields === [] ? $d : array_intersect_key($d, array_flip($fields)),
                        array_values($index['docs']),
                    );
                    $offset = (int) ($body['offset'] ?? 0);
                    $limit = (int) ($body['limit'] ?? 20);

                    return ['results' => array_slice($rows, $offset, $limit), 'offset' => $offset, 'limit' => $limit, 'total' => count($rows)];
                })()),
                $method === 'POST' && $rest === '/documents' => (function () use (&$index, $body, $uid) {
                    $drop = $uid === self::NEXT ? $this->dropOnUpsert : 0;
                    foreach (array_slice($body, 0, count($body) - $drop) as $document) {
                        $index['docs'][$document['key']] = $document;
                    }

                    return $this->task($this->failDocumentTasks && $uid === self::NEXT ? 'failed' : 'succeeded');
                })(),
                $method === 'POST' && $rest === '/documents/delete-batch' => (function () use (&$index, $body) {
                    foreach ($body as $key) {
                        unset($index['docs'][$key]);
                    }

                    return $this->task();
                })(),
                $method === 'POST' && $rest === '/search' => Http::response(['hits' => $this->search($index, $body)]),
                default => Http::response(['message' => "unexpected {$method} {$path}"], 500),
            };
        });
    }

    /** @return list<array<string, mixed>> */
    private function search(array $index, array $body): array
    {
        preg_match('/locale = "([a-z]+)"/', $body['filter'] ?? '', $m);
        $locale = $m[1] ?? null;
        if (in_array($locale, $this->noHitsFor, true)) {
            return [];
        }
        $hits = array_values(array_filter($index['docs'], fn (array $d): bool => $locale === null || $d['locale'] === $locale));

        return array_map(fn (array $d): array => ['chunk_id' => $d['chunk_id']], array_slice($hits, 0, (int) ($body['limit'] ?? 20)));
    }

    /** A pre-existing live index holding one stale document. */
    private function liveWithStaleDocument(string $mode = 'off'): void
    {
        $this->indexes[self::LIVE] = ['docs' => ['stale' => [
            'key' => 'stale', 'chunk_id' => 'Old:en:old', 'locale' => 'en', 'doc_hash' => 'x', 'embedding_mode' => $mode,
        ]], 'embedders' => []];
    }

    /** @return list<string> "METHOD /path" of every request except reads and polling of tasks */
    private function writes(): array
    {
        $writes = [];
        foreach (Http::recorded() as [$request]) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_contains($request->url(), 'aiplatform') || $request->method() === 'GET' || str_ends_with($path, '/search')) {
                continue;
            }
            $writes[] = $request->method().' '.$path;
        }

        return $writes;
    }

    /** @return list<string> the distinct, consecutive kinds of write, in order */
    private function phases(): array
    {
        $phases = [];
        foreach ($this->writes() as $write) {
            $kind = match (true) {
                $write === 'POST /indexes' => 'create',
                str_ends_with($write, '/settings') => 'settings',
                str_ends_with($write, '/documents') => 'documents',
                $write === 'POST /swap-indexes' => 'swap',
                str_starts_with($write, 'DELETE ') => 'delete '.substr($write, 16),
                default => $write,
            };
            if (end($phases) !== $kind) {
                $phases[] = $kind;
            }
        }

        return $phases;
    }

    private function swapBodies(): array
    {
        $bodies = [];
        foreach (Http::recorded() as [$request]) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/swap-indexes') {
                $bodies[] = $request->data();
            }
        }

        return $bodies;
    }

    private function evalSet(string $expectedFor = 'real'): void
    {
        foreach (['en', 'nl'] as $locale) {
            $expected = $expectedFor === 'real'
                ? collect(GuideChunks::all('abc1234'))->firstWhere('locale', $locale)['id']
                : 'Nothing:'.$locale.':nothing';
            file_put_contents("{$this->evalDir}/{$locale}.jsonl", json_encode(['question' => 'anything', 'expected' => [$expected]])."\n");
        }
    }

    private function rebuild(array $options = [])
    {
        return $this->artisan('docs:index-chunks', ['--rebuild' => true, '--commit' => 'abc1234'] + $options);
    }

    private function assertLiveUntouched(): void
    {
        $this->assertSame(['stale'], array_keys($this->indexes[self::LIVE]['docs']));
        $this->assertArrayNotHasKey(self::NEXT, $this->indexes, 'the staging index is deleted');
        $this->assertSame([], $this->swapBodies());
        foreach ($this->writes() as $write) {
            $this->assertStringNotContainsString('/indexes/'.self::LIVE.'/', $write.'/', 'the live index is never written');
        }
    }

    public function test_a_rebuild_creates_fills_validates_swaps_and_drops_the_old_index_in_that_order(): void
    {
        $this->liveWithStaleDocument();
        $total = count(GuideChunks::all('abc1234'));

        $this->rebuild()->assertSuccessful()->expectsOutputToContain("Index rebuilt — {$total} documents");

        $this->assertSame(['create', 'settings', 'documents', 'swap', 'delete '.self::NEXT], $this->phases());
        $this->assertSame([['indexes' => [self::NEXT, self::LIVE], 'rename' => false]], $this->swapBodies()[0]);
        $this->assertCount($total, $this->indexes[self::LIVE]['docs']);
        $this->assertArrayNotHasKey('stale', $this->indexes[self::LIVE]['docs']);
        $this->assertSame([self::LIVE], array_keys($this->indexes), 'the old index (under the staging name) is gone');
        // Every write before the swap went to the staging index.
        foreach (array_slice($this->writes(), 0, -2) as $write) {
            $this->assertStringNotContainsString('/indexes/'.self::LIVE.'/', $write.'/');
        }
        foreach ($this->indexes[self::LIVE]['docs'] as $document) {
            $this->assertSame('off', $document['embedding_mode']);
            $this->assertArrayNotHasKey('_vectors', $document);
        }
    }

    public function test_without_a_live_index_the_staging_index_is_renamed_into_place(): void
    {
        $this->rebuild()->assertSuccessful();

        $this->assertSame([['indexes' => [self::NEXT, self::LIVE], 'rename' => true]], $this->swapBodies()[0]);
        $this->assertSame(['create', 'settings', 'documents', 'swap'], $this->phases());
        $this->assertCount(count(GuideChunks::all('abc1234')), $this->indexes[self::LIVE]['docs']);
        $this->assertSame([self::LIVE], array_keys($this->indexes));
    }

    public function test_a_leftover_staging_index_is_deleted_before_the_build_and_the_retry_succeeds(): void
    {
        $this->liveWithStaleDocument();
        $this->indexes[self::NEXT] = ['docs' => ['junk' => ['key' => 'junk', 'chunk_id' => 'Junk:en:x', 'locale' => 'en']], 'embedders' => []];

        $this->rebuild()->assertSuccessful();

        $this->assertSame(['delete '.self::NEXT, 'create', 'settings', 'documents', 'swap', 'delete '.self::NEXT], $this->phases());
        $this->assertArrayNotHasKey('junk', $this->indexes[self::LIVE]['docs']);
        $this->assertCount(count(GuideChunks::all('abc1234')), $this->indexes[self::LIVE]['docs']);
    }

    public function test_a_failed_build_deletes_the_staging_index_and_a_retry_succeeds(): void
    {
        $this->liveWithStaleDocument();
        $this->failDocumentTasks = true;

        $this->rebuild()->assertFailed()->expectsOutputToContain('task boom');

        $this->assertLiveUntouched();

        $this->failDocumentTasks = false;
        $this->rebuild()->assertSuccessful();
        $this->assertArrayNotHasKey('stale', $this->indexes[self::LIVE]['docs']);
    }

    public function test_a_document_count_mismatch_fails_without_swapping(): void
    {
        $this->liveWithStaleDocument();
        $this->dropOnUpsert = 1; // one document lost per batch of 500
        $total = count(GuideChunks::all('abc1234'));
        $stored = $total - (int) ceil($total / 500);

        $this->rebuild()->assertFailed()->expectsOutputToContain(sprintf('The staging index has %d documents, expected %d.', $stored, $total));

        $this->assertLiveUntouched();
    }

    public function test_a_locale_whose_sample_search_finds_nothing_fails_without_swapping(): void
    {
        $this->liveWithStaleDocument();
        $this->noHitsFor = ['nl'];

        $this->rebuild()->assertFailed()->expectsOutputToContain('The sample search for locale nl returned no hit.');

        $this->assertLiveUntouched();
    }

    public function test_recall_below_the_minimum_fails_without_swapping_and_is_measured_on_the_staging_index(): void
    {
        $this->liveWithStaleDocument();
        $this->evalSet('missing');

        $this->rebuild(['--min-recall' => '0.2', '--eval-dir' => $this->evalDir])
            ->assertFailed()
            ->expectsOutputToContain('Recall@5 is below 0.2 for: en, nl. The live index was not changed.');

        $this->assertLiveUntouched();
        foreach (Http::recorded() as [$request]) {
            $this->assertNotSame('/indexes/'.self::LIVE.'/search', parse_url($request->url(), PHP_URL_PATH), 'the evaluation never touches the live index');
        }
    }

    public function test_recall_at_or_above_the_minimum_lets_the_swap_through(): void
    {
        $this->liveWithStaleDocument();
        $this->evalSet('real');

        $this->rebuild(['--min-recall' => '1', '--eval-dir' => $this->evalDir])
            ->assertSuccessful()
            ->expectsOutputToContain('[en] questions: 1, recall@5: 1.000');

        $this->assertSame(['create', 'settings', 'documents', 'swap', 'delete '.self::NEXT], $this->phases());
    }

    public function test_a_failing_swap_deletes_the_staging_index_and_keeps_the_live_one(): void
    {
        $this->liveWithStaleDocument();
        $this->failSwap = true;

        $this->rebuild()->assertFailed()->expectsOutputToContain('task boom');

        $this->assertSame(['stale'], array_keys($this->indexes[self::LIVE]['docs']));
        $this->assertArrayNotHasKey(self::NEXT, $this->indexes);
    }

    public function test_a_rebuild_with_embeddings_on_embeds_every_document_and_declares_the_embedder_after_them(): void
    {
        $this->embeddingsOn();
        $this->liveWithStaleDocument();
        $total = count(GuideChunks::all('abc1234'));

        $this->rebuild()->assertSuccessful();

        $this->assertSame(['create', 'settings', 'documents', 'settings', 'swap', 'delete '.self::NEXT], $this->phases());
        $docs = $this->indexes[self::LIVE]['docs'];
        $this->assertCount($total, $docs);
        foreach ($docs as $document) {
            $this->assertSame(self::MODE_ON, $document['embedding_mode']);
            $this->assertCount(1, $document['_vectors']['docs']);
        }
        $this->assertSame(['docs' => ['source' => 'userProvided', 'dimensions' => 3]], $this->indexes[self::LIVE]['embedders']);
    }

    public function test_a_failing_embedding_call_deletes_the_staging_index_and_keeps_the_live_one(): void
    {
        $this->embeddingsOn();
        $this->liveWithStaleDocument();
        $this->failVertex = true;

        $this->rebuild()->assertFailed();

        $this->assertLiveUntouched();
    }

    public function test_the_same_command_with_embeddings_off_rolls_back_to_keyword_only(): void
    {
        $this->embeddingsOn();
        $this->rebuild()->assertSuccessful();
        $this->assertNotSame([], $this->indexes[self::LIVE]['embedders']);

        config(['services.gemini.embedding.enabled' => false]);
        $this->rebuild()->assertSuccessful();

        $this->assertSame([], $this->indexes[self::LIVE]['embedders']);
        foreach ($this->indexes[self::LIVE]['docs'] as $document) {
            $this->assertSame('off', $document['embedding_mode']);
            $this->assertArrayNotHasKey('_vectors', $document);
        }
        $this->assertSame([self::LIVE], array_keys($this->indexes));
    }

    public function test_the_rebuild_options_are_validated_before_anything_is_sent(): void
    {
        $this->rebuild(['--min-recall' => '2'])->assertFailed()->expectsOutputToContain('--min-recall must be a number between 0 and 1.');
        $this->artisan('docs:index-chunks', ['--min-recall' => '0.5'])->assertFailed()->expectsOutputToContain('--min-recall and --eval-dir need --rebuild.');

        Http::assertNothingSent();
    }

    public function test_the_rebuild_fails_clearly_without_a_configured_host(): void
    {
        config(['services.meilisearch.host' => null]);

        $this->rebuild()->assertFailed()->expectsOutputToContain('Meilisearch is not configured: set MEILISEARCH_HOST');

        Http::assertNothingSent();
    }

    // ---- S15: the incremental sync never mixes vector spaces ----

    public function test_the_incremental_sync_refuses_to_switch_embeddings_on_and_sends_nothing(): void
    {
        $this->liveWithStaleDocument('off');
        $this->embeddingsOn();

        $this->artisan('docs:index-chunks', ['--commit' => 'abc1234'])
            ->assertFailed()
            ->expectsOutputToContain('The index was built with off; the configuration says '.self::MODE_ON.'. Run docs:index-chunks --rebuild.');

        $this->assertSame([], $this->writes());
        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('aiplatform', $request->url());
        }
        $this->assertSame(['stale'], array_keys($this->indexes[self::LIVE]['docs']));
    }

    public function test_the_incremental_sync_refuses_to_switch_embeddings_off_or_change_the_model(): void
    {
        $this->liveWithStaleDocument(self::MODE_ON);

        $this->artisan('docs:index-chunks')->assertFailed()
            ->expectsOutputToContain('The index was built with '.self::MODE_ON.'; the configuration says off. Run docs:index-chunks --rebuild.');

        $this->embeddingsOn();
        config(['services.gemini.embedding.dimensions' => 5]);
        $this->artisan('docs:index-chunks')->assertFailed()
            ->expectsOutputToContain('The index was built with '.self::MODE_ON.'; the configuration says text-multilingual-embedding-002@5.');

        $this->assertSame([], $this->writes());
    }

    public function test_an_empty_or_missing_live_index_passes_the_guard_for_the_first_build(): void
    {
        $this->embeddingsOn();

        $this->artisan('docs:index-chunks', ['--commit' => 'abc1234'])->assertSuccessful();
        $this->assertSame(self::MODE_ON, array_values($this->indexes[self::LIVE]['docs'])[0]['embedding_mode']);

        $this->indexes[self::LIVE]['docs'] = [];
        $this->artisan('docs:index-chunks', ['--commit' => 'abc1234'])->assertSuccessful();
    }

    public function test_the_incremental_sync_still_runs_when_the_mode_matches(): void
    {
        $this->embeddingsOn();
        $this->artisan('docs:index-chunks', ['--commit' => 'abc1234'])->assertSuccessful();

        $this->artisan('docs:index-chunks', ['--commit' => 'abc1234'])->assertSuccessful()->expectsOutputToContain('added: 0, updated: 0, deleted: 0');
    }
}
