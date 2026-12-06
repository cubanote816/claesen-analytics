<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\Rag\DocsSearchIndex;
use App\Support\Documentation\Rag\DocsSynonyms;
use App\Support\Documentation\Rag\GuideChunks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-784: `docs:index-chunks` keeps the Meilisearch index `docs_chunks` in step with the guide
 * chunks, incrementally. Meilisearch is faked: the tests keep their own in-memory index.
 */
class IndexDocumentationChunksTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPanelSites;

    private const HOST = 'http://meili.test';

    /** @var array<string, array<string, mixed>> documents of the fake index, by key */
    private array $stored = [];

    private bool $indexExists = false;

    private bool $failTasks = false;

    private bool $failVertex = false;

    /** @var array<string, mixed> embedders setting of the fake index */
    private array $embedders = [];

    /** Requests recorded before this point are ignored by sentDocuments(). */
    private int $mark = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPanelSites();
        foreach (GuideChunks::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        config(['services.meilisearch' => ['host' => self::HOST, 'key' => null, 'docs_index' => 'docs_chunks']]);
        $this->fakeMeilisearch();
    }

    private function fakeMeilisearch(): void
    {
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();
            $body = $request->data();

            // CLA-786: Vertex embeddings, one 3-dimensional vector per instance: [length, 0, 0].
            if (str_contains($request->url(), 'aiplatform.googleapis.com')) {
                if ($this->failVertex) {
                    return Http::response('boom', 500);
                }

                return Http::response(['predictions' => array_map(fn (array $i): array => ['embeddings' => [
                    'values' => [(float) mb_strlen($i['content']), 0.0, 0.0],
                    'statistics' => ['token_count' => 2],
                ]], $body['instances'])]);
            }

            if ($method === 'GET' && $path === '/indexes/docs_chunks') {
                return $this->indexExists
                    ? Http::response(['uid' => 'docs_chunks'])
                    : Http::response(['code' => 'index_not_found', 'message' => 'not found'], 404);
            }
            if ($method === 'POST' && $path === '/indexes') {
                $this->indexExists = true;

                return Http::response(['taskUid' => 1], 202);
            }
            if ($method === 'GET' && $path === '/indexes/docs_chunks/settings/embedders') {
                return Http::response($this->embedders);
            }
            if ($path === '/indexes/docs_chunks/settings') {
                if ($method === 'PATCH' && array_key_exists('embedders', $body)) {
                    $this->embedders = $body['embedders'] ?? [];
                }

                return Http::response(['taskUid' => 2], 202);
            }
            if ($method === 'GET' && $path === '/indexes/docs_chunks/documents') {
                $offset = (int) ($request->data()['offset'] ?? 0);
                $limit = (int) ($request->data()['limit'] ?? 20);
                // CLA-788: honours `fields` (the mode guard asks for `embedding_mode` only).
                $fields = array_flip(array_filter(explode(',', (string) ($request->data()['fields'] ?? 'key,doc_hash'))));
                $rows = array_map(
                    fn (array $d): array => array_intersect_key($d, $fields),
                    array_values($this->stored),
                );

                return Http::response(['results' => array_slice($rows, $offset, $limit), 'offset' => $offset, 'limit' => $limit, 'total' => count($rows)]);
            }
            if ($method === 'POST' && $path === '/indexes/docs_chunks/documents') {
                foreach ($body as $document) {
                    $this->stored[$document['key']] = $document;
                }

                return Http::response(['taskUid' => 3], 202);
            }
            if ($method === 'POST' && $path === '/indexes/docs_chunks/documents/delete-batch') {
                foreach ($body as $key) {
                    unset($this->stored[$key]);
                }

                return Http::response(['taskUid' => 4], 202);
            }
            if ($method === 'GET' && str_starts_with($path, '/tasks/')) {
                return $this->failTasks
                    ? Http::response(['status' => 'failed', 'error' => ['message' => 'Index `docs_chunks` boom.']])
                    : Http::response(['status' => 'succeeded']);
            }

            return Http::response(['message' => 'unexpected '.$method.' '.$path], 500);
        });
    }

    /** @return list<array<string, mixed>> */
    private function sentDocuments(): array
    {
        $sent = [];
        foreach (array_slice(Http::recorded()->all(), $this->mark) as [$request]) {
            if ($request->method() === 'POST' && parse_url($request->url(), PHP_URL_PATH) === '/indexes/docs_chunks/documents') {
                array_push($sent, ...$request->data());
            }
        }

        return $sent;
    }

    private function sync(): PendingCommand
    {
        return $this->artisan('docs:index-chunks', ['--commit' => 'abc1234']);
    }

    public function test_the_first_run_sends_the_settings_and_every_chunk(): void
    {
        $chunks = GuideChunks::all('abc1234');

        $this->sync()->assertSuccessful()->expectsOutputToContain(sprintf('Index synced — added: %d, updated: 0, deleted: 0, unchanged: 0', count($chunks)));

        $this->assertCount(count($chunks), $this->sentDocuments());
        $this->assertCount(count($chunks), $this->stored);

        $settings = null;
        foreach (Http::recorded() as [$request]) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/indexes/docs_chunks/settings') {
                $settings = $request->data();
            }
        }
        $this->assertSame(['title', 'heading_path', 'text'], $settings['searchableAttributes']);
        $this->assertSame(['locale', 'module', 'allow', 'deny'], $settings['filterableAttributes']);
        $this->assertSame(['*'], $settings['displayedAttributes']);
        // Questions are full sentences: function words in both guide languages must not steer ranking.
        foreach (['how', 'the', 'a', 'hoe', 'de', 'het', 'een'] as $word) {
            $this->assertContains($word, $settings['stopWords'], $word);
        }
        foreach (['new', 'not', 'delete', 'nieuw', 'niet', 'can', 'could', 'should', 'would', 'kan', 'kun', 'kunnen', 'moet'] as $word) {
            $this->assertNotContains($word, $settings['stopWords'], $word);
        }
    }

    public function test_the_index_settings_carry_the_domain_synonyms(): void
    {
        $this->sync()->assertSuccessful();

        $settings = null;
        foreach (Http::recorded() as [$request]) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/indexes/docs_chunks/settings') {
                $settings = $request->data();
            }
        }
        $synonyms = $settings['synonyms'] ?? null;
        $this->assertIsArray($synonyms);
        $this->assertSame(DocsSynonyms::settings(), $synonyms);

        // Mutual: every term of a group maps to all the others (one sample group per language).
        $this->assertContains('work order', $synonyms['job order']);
        $this->assertContains('job order', $synonyms['work order']);
        $this->assertContains('werkbon', $synonyms['werkorder']);
        $this->assertContains('werkorder', $synonyms['werkbon']);
        foreach ($synonyms as $term => $others) {
            $this->assertNotContains($term, $others, $term);
            foreach ($others as $other) {
                $this->assertContains($term, $synonyms[$other], "{$term} <-> {$other}");
            }
        }

        // Guards: lower-case (questions are lower-cased), no stop words, one language per group.
        $stopWords = DocsSearchIndex::SETTINGS['stopWords'];
        foreach ($synonyms as $term => $others) {
            foreach ([$term, ...$others] as $word) {
                $this->assertSame(mb_strtolower($word), $word, $word);
                $this->assertNotContains($word, $stopWords, $word);
            }
        }
        $english = [];
        foreach (DocsSynonyms::GROUPS['en'] as $group) {
            $english = [...$english, ...$group];
        }
        foreach (DocsSynonyms::GROUPS['nl'] as $group) {
            $this->assertSame([], array_intersect($group, $english), implode(', ', $group));
        }
    }

    public function test_documents_carry_a_safe_key_and_the_flattened_access(): void
    {
        $this->sync()->assertSuccessful();

        $document = $this->stored[sha1('Core:en:overview')];

        $this->assertSame('Core:en:overview', $document['chunk_id']);
        $this->assertSame('Core:en:overview', $document['id']);
        $this->assertContains('admin:super_admin', $document['allow']);
        $this->assertContains('admin:client', $document['deny']);

        $chunks = [];
        foreach (GuideChunks::all('abc1234') as $chunk) {
            $chunks[$chunk['id']] = $chunk;
        }

        foreach ($this->stored as $key => $doc) {
            $this->assertMatchesRegularExpression('/^[a-zA-Z0-9_-]+$/', $key);
            $allow = [];
            $deny = [];
            foreach ($chunks[$doc['chunk_id']]['access'] as $panel => $rule) {
                foreach ($rule['allow'] as $role) {
                    $allow[] = "{$panel}:{$role}";
                }
                foreach ($rule['deny'] as $role) {
                    $deny[] = "{$panel}:{$role}";
                }
            }
            $this->assertSame($allow, $doc['allow'], $doc['chunk_id']);
            $this->assertSame($deny, $doc['deny'], $doc['chunk_id']);
        }
    }

    public function test_a_second_run_with_nothing_changed_sends_no_documents(): void
    {
        $this->sync()->assertSuccessful();
        $this->mark = count(Http::recorded());

        $this->sync()->assertSuccessful()
            ->expectsOutputToContain('added: 0, updated: 0, deleted: 0, unchanged: '.count(GuideChunks::all('abc1234')));

        $this->assertSame([], $this->sentDocuments());
    }

    public function test_a_changed_chunk_is_upserted_alone(): void
    {
        $this->sync()->assertSuccessful();
        $key = sha1('Core:en:overview');
        $this->stored[$key]['doc_hash'] = 'stale';
        $this->stored[$key]['text'] = 'old text';
        $this->mark = count(Http::recorded());

        $this->sync()->assertSuccessful()->expectsOutputToContain('added: 0, updated: 1, deleted: 0');

        $sent = $this->sentDocuments();
        $this->assertCount(1, $sent);
        $this->assertSame('Core:en:overview', $sent[0]['chunk_id']);
        $this->assertNotSame('old text', $this->stored[$key]['text']);
    }

    public function test_a_chunk_that_is_no_longer_exported_is_deleted(): void
    {
        $this->sync()->assertSuccessful();
        $this->stored['ghost'] = ['key' => 'ghost', 'doc_hash' => 'x', 'chunk_id' => 'Gone:en:old'];
        $this->mark = count(Http::recorded());

        $this->sync()->assertSuccessful()->expectsOutputToContain('added: 0, updated: 0, deleted: 1');

        $this->assertArrayNotHasKey('ghost', $this->stored);
        $this->assertSame([], $this->sentDocuments());
    }

    public function test_the_command_fails_clearly_without_a_configured_host(): void
    {
        config(['services.meilisearch.host' => null]);
        Http::fake()->preventStrayRequests();

        $this->sync()->assertFailed()->expectsOutputToContain('Meilisearch is not configured: set MEILISEARCH_HOST');

        Http::assertNothingSent();
    }

    public function test_an_unreachable_meilisearch_fails_the_command_clearly(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: connection refused'));

        $this->sync()->assertFailed()->expectsOutputToContain('Meilisearch is unreachable: cURL error 7: connection refused');
    }

    public function test_a_failed_meilisearch_task_fails_the_command(): void
    {
        $this->failTasks = true;

        $this->sync()->assertFailed()->expectsOutputToContain('Index `docs_chunks` boom.');
    }

    private function embeddingsOn(string $model = 'text-multilingual-embedding-002'): void
    {
        config(['services.gemini.embedding' => [
            'enabled' => true, 'model' => $model, 'location' => 'europe-west1', 'project' => 'p',
            'dimensions' => 3, 'semantic_ratio' => 0.5,
        ]]);
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andReturn('fake-token'));
    }

    private function vertexCalls(): int
    {
        return count(array_filter(
            array_slice(Http::recorded()->all(), $this->mark),
            fn (array $pair): bool => str_contains($pair[0]->url(), 'aiplatform.googleapis.com'),
        ));
    }

    private function settingsSent(): array
    {
        $settings = [];
        foreach (array_slice(Http::recorded()->all(), $this->mark) as [$request]) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/indexes/docs_chunks/settings') {
                $settings = $request->data() + $settings; // the embedder is sent in its own, later request
            }
        }

        return $settings;
    }

    public function test_with_embeddings_off_nothing_changes_and_vertex_is_never_called(): void
    {
        config(['services.gemini.embedding.enabled' => false]);

        $this->sync()->assertSuccessful();

        $this->assertArrayNotHasKey('embedders', $this->settingsSent());
        $this->assertSame(DocsSearchIndex::settings(), $this->settingsSent());
        $this->assertSame(0, $this->vertexCalls());
        foreach ($this->sentDocuments() as $document) {
            $this->assertArrayNotHasKey('_vectors', $document);
        }
    }

    public function test_switching_embeddings_off_resets_an_existing_embedder_before_any_document_is_sent(): void
    {
        $this->indexExists = true;
        $this->embedders = ['docs' => ['source' => 'userProvided', 'dimensions' => 3]];
        config(['services.gemini.embedding.enabled' => false]);

        $this->sync()->assertSuccessful();

        $calls = array_map(fn (array $p): string => $p[0]->method().' '.parse_url($p[0]->url(), PHP_URL_PATH), Http::recorded()->all());
        $resets = array_keys(array_filter(Http::recorded()->all(), fn (array $p): bool => $p[0]->method() === 'PATCH' && $p[0]->data() === ['embedders' => null]));
        $this->assertCount(1, $resets);
        $this->assertSame([], $this->embedders);
        $this->assertLessThan(array_search('POST /indexes/docs_chunks/documents', $calls, true), $resets[0], 'the reset precedes the vectorless documents');
        $this->assertSame(0, $this->vertexCalls());
    }

    public function test_with_embeddings_off_and_no_embedder_nothing_extra_is_sent(): void
    {
        $this->indexExists = true;
        config(['services.gemini.embedding.enabled' => false]);

        $this->sync()->assertSuccessful();

        foreach (Http::recorded() as [$request]) {
            $this->assertNotSame(['embedders' => null], $request->data());
            $this->assertArrayNotHasKey('embedders', $request->method() === 'PATCH' ? $request->data() : []);
        }
    }

    public function test_with_embeddings_on_the_settings_declare_a_user_provided_embedder(): void
    {
        $this->embeddingsOn();

        $this->sync()->assertSuccessful();

        $this->assertSame(['docs' => ['source' => 'userProvided', 'dimensions' => 3]], $this->settingsSent()['embedders']);
        $this->assertSame(['title', 'heading_path', 'text'], $this->settingsSent()['searchableAttributes']);
    }

    public function test_the_embedder_is_declared_after_the_documents_so_an_index_with_old_documents_accepts_it(): void
    {
        $this->embeddingsOn();

        $this->sync()->assertSuccessful();

        // Meilisearch rejects a new userProvided embedder while stored documents lack its vectors.
        $order = [];
        foreach (Http::recorded() as [$request]) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/indexes/docs_chunks/settings') {
                $order[] = isset($request->data()['embedders']) ? 'settings+embedder' : 'settings';
            } elseif ($request->method() === 'POST' && $path === '/indexes/docs_chunks/documents') {
                $order[] = 'documents';
            }
        }
        $this->assertSame(['settings', 'documents', 'settings+embedder'], array_values(array_unique($order)));
    }

    public function test_with_embeddings_on_every_document_carries_the_vector_of_its_title_path_and_text(): void
    {
        $this->embeddingsOn();

        $this->sync()->assertSuccessful();

        $chunk = collect(GuideChunks::all('abc1234'))->firstWhere('id', 'Core:en:overview');
        $input = $chunk['title']."\n".implode(' > ', $chunk['heading_path'])."\n".$chunk['text'];
        $document = $this->stored[sha1('Core:en:overview')];
        $this->assertSame(['docs' => [[(float) mb_strlen($input), 0.0, 0.0]]], $document['_vectors']);
        foreach ($this->stored as $stored) {
            $this->assertCount(1, $stored['_vectors']['docs']);
        }
    }

    public function test_the_vectors_stay_out_of_the_hash_and_a_second_run_embeds_and_sends_nothing(): void
    {
        $this->embeddingsOn();
        $this->sync()->assertSuccessful();
        $document = $this->stored[sha1('Core:en:overview')];
        $withoutVectors = $document;
        unset($withoutVectors['_vectors']);
        $this->assertSame($document['doc_hash'], DocsSearchIndex::document(collect(GuideChunks::all('abc1234'))->firstWhere('id', 'Core:en:overview'))['doc_hash']);
        $this->assertArrayNotHasKey('_vectors', DocsSearchIndex::document(collect(GuideChunks::all('abc1234'))->firstWhere('id', 'Core:en:overview')));

        $this->mark = count(Http::recorded());
        $this->sync()->assertSuccessful()->expectsOutputToContain('added: 0, updated: 0, deleted: 0');

        $this->assertSame([], $this->sentDocuments());
        $this->assertSame(0, $this->vertexCalls());
    }

    public function test_switching_embeddings_on_or_changing_the_model_needs_a_rebuild_and_sends_nothing(): void
    {
        // CLA-788 (S15): this used to re-send every document into the same index; now the guard refuses (see RebuildDocumentationIndexTest).
        $this->sync()->assertSuccessful();

        $this->embeddingsOn();
        $this->mark = count(Http::recorded());
        $this->sync()->assertFailed()->expectsOutputToContain('The index was built with off; the configuration says text-multilingual-embedding-002@3. Run docs:index-chunks --rebuild.');
        $this->assertSame([], $this->sentDocuments());
        $this->assertSame(0, $this->vertexCalls());
    }

    public function test_the_document_hash_changes_with_the_embedding_mode(): void
    {
        $chunk = collect(GuideChunks::all('abc1234'))->firstWhere('id', 'Core:en:overview');
        $off = DocsSearchIndex::document($chunk);

        $this->embeddingsOn();
        $on = DocsSearchIndex::document($chunk);
        $this->embeddingsOn('another-model');
        $other = DocsSearchIndex::document($chunk);

        $this->assertSame('off', $off['embedding_mode']);
        $this->assertSame('text-multilingual-embedding-002@3', $on['embedding_mode']);
        $this->assertSame('another-model@3', $other['embedding_mode']);
        $this->assertCount(3, array_unique([$off['doc_hash'], $on['doc_hash'], $other['doc_hash']]));
    }

    public function test_a_failing_embedding_call_fails_the_command_and_sends_no_document(): void
    {
        $this->embeddingsOn();
        $this->failVertex = true;
        $this->mark = count(Http::recorded());

        $this->sync()->assertFailed();

        $this->assertSame([], $this->sentDocuments());
        $this->assertSame([], $this->stored);
    }
}
