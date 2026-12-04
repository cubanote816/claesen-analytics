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

            if ($method === 'GET' && $path === '/indexes/docs_chunks') {
                return $this->indexExists
                    ? Http::response(['uid' => 'docs_chunks'])
                    : Http::response(['code' => 'index_not_found', 'message' => 'not found'], 404);
            }
            if ($method === 'POST' && $path === '/indexes') {
                $this->indexExists = true;

                return Http::response(['taskUid' => 1], 202);
            }
            if ($path === '/indexes/docs_chunks/settings') {
                return Http::response(['taskUid' => 2], 202);
            }
            if ($method === 'GET' && $path === '/indexes/docs_chunks/documents') {
                $offset = (int) ($request->data()['offset'] ?? 0);
                $limit = (int) ($request->data()['limit'] ?? 20);
                $rows = array_map(
                    fn (array $d): array => ['key' => $d['key'], 'doc_hash' => $d['doc_hash']],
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
}
