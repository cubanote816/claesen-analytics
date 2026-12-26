<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\Rag\DocsRetriever;
use App\Support\Documentation\Rag\DocsSearchIndex;
use App\Support\Documentation\Rag\DocsSynonyms;
use App\Support\Documentation\Rag\GuideChunks;
use App\Support\Documentation\Rag\MeilisearchClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-786 (S11): with the embeddings switch off, every body sent to Meilisearch is exactly what it was
 * before embeddings existed (literal arrays below), and the Vertex token is never even requested.
 */
class EmbeddingsOffPayloadsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPanelSites;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPanelSites();
        foreach (GuideChunks::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config([
            'services.meilisearch' => ['host' => 'http://meili.test', 'key' => null, 'docs_index' => 'docs_chunks'],
            'services.gemini.embedding.enabled' => false,
        ]);
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldNotReceive('getAccessToken'));
    }

    /** @return array<string, mixed> */
    private function chunk(): array
    {
        return [
            'id' => 'Core:en:overview', 'locale' => 'en', 'module' => 'Core', 'title' => 'Overview',
            'heading_path' => ['Overview', 'Start'], 'text' => 'How to start.', 'urls' => ['admin' => '/admin/core-guide'],
            'access' => ['admin' => ['allow' => ['viewer', 'super_admin'], 'deny' => ['client']]], 'commit' => 'abc1234',
        ];
    }

    /** @return list<array{0: string, 1: string, 2: mixed}> method, path, body of every request sent */
    private function sentRequests(): array
    {
        return array_map(
            fn (array $pair): array => [$pair[0]->method(), parse_url($pair[0]->url(), PHP_URL_PATH), $pair[0]->data()],
            Http::recorded()->all(),
        );
    }

    public function test_the_document_body_with_embeddings_off_is_the_pre_embeddings_one(): void
    {
        $this->assertSame([
            'key' => 'f1ad5d433721b3fd459bac6f40ec24d99614666f',
            'chunk_id' => 'Core:en:overview',
            'id' => 'Core:en:overview', 'locale' => 'en', 'module' => 'Core', 'title' => 'Overview',
            'heading_path' => ['Overview', 'Start'], 'text' => 'How to start.', 'urls' => ['admin' => '/admin/core-guide'],
            'access' => ['admin' => ['allow' => ['viewer', 'super_admin'], 'deny' => ['client']]], 'commit' => 'abc1234',
            'allow' => ['admin:viewer', 'admin:super_admin'],
            'deny' => ['admin:client'],
            // CLA-788: the only change to the pinned body, the new `embedding_mode` field (and so the new hash).
            'embedding_mode' => 'off',
            'doc_hash' => '525470096ef99ca91b144497d51939c3e034588bab02e664decdecfef44de01d',
        ], DocsSearchIndex::document($this->chunk()));
    }

    public function test_the_settings_and_document_requests_of_a_sync_with_embeddings_off_are_the_pre_embeddings_ones(): void
    {
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $request->method() === 'GET' && $path === '/indexes/docs_chunks' => Http::response(['code' => 'index_not_found'], 404),
                $request->method() === 'GET' && $path === '/indexes/docs_chunks/documents' => Http::response(['results' => [], 'total' => 0]),
                $request->method() === 'GET' && $path === '/indexes/docs_chunks/settings/embedders' => Http::response([]),
                str_starts_with($path, '/tasks/') => Http::response(['status' => 'succeeded']),
                default => Http::response(['taskUid' => 1], 202),
            };
        });

        (new DocsSearchIndex(MeilisearchClient::fromConfig()))->sync([$this->chunk()]);

        $settingsBodies = array_values(array_filter($this->sentRequests(), fn (array $r): bool => $r[1] === '/indexes/docs_chunks/settings'));
        $this->assertCount(1, $settingsBodies, 'one settings request, no embedder request');
        $this->assertSame([
            'searchableAttributes' => ['title', 'heading_path', 'text'],
            'filterableAttributes' => ['locale', 'module', 'allow', 'deny'],
            'displayedAttributes' => ['*'],
            'stopWords' => [
                'a', 'aan', 'al', 'als', 'an', 'and', 'are', 'as', 'at', 'be', 'been', 'ben', 'bij', 'by',
                'dan', 'dat', 'de', 'deze', 'die', 'dit', 'do', 'does', 'door', 'een', 'en', 'er', 'for',
                'from', 'het', 'hoe', 'how', 'i', 'if', 'ik', 'in', 'into', 'is', 'it', 'its', 'je', 'maar',
                'me', 'met', 'mijn', 'my', 'naar', 'of', 'om', 'on', 'ook', 'op', 'or', 'our', 'over', 'so',
                'te', 'that', 'the', 'their', 'them', 'there', 'they', 'this', 'to', 'tot', 'uit', 'us',
                'van', 'voor', 'waar', 'wanneer', 'was', 'wat', 'we', 'welke', 'what', 'when', 'where',
                'which', 'who', 'why', 'wie', 'wij', 'will', 'with', 'worden', 'wordt', 'you', 'your', 'ze',
                'zijn',
            ],
            'synonyms' => DocsSynonyms::settings(),
        ], $settingsBodies[0][2]);

        $documentBodies = array_values(array_filter($this->sentRequests(), fn (array $r): bool => $r[0] === 'POST' && $r[1] === '/indexes/docs_chunks/documents'));
        $this->assertSame([[DocsSearchIndex::document($this->chunk())]], array_column($documentBodies, 2));
        $this->assertArrayNotHasKey('_vectors', $documentBodies[0][2][0]);
    }

    public function test_the_retriever_search_body_with_embeddings_off_is_the_keyword_one(): void
    {
        Http::fake(['*/search' => Http::response(['hits' => []])]);
        $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $user->syncRoles(['viewer']);

        DocsRetriever::fromConfig()->search('How do I START', $user, 'admin', 'en', 4);

        $this->assertSame([['POST', '/indexes/docs_chunks/search', [
            'q' => 'how do i start',
            'matchingStrategy' => 'frequency',
            'filter' => 'locale = "en" AND allow IN ["admin:viewer"] AND deny NOT IN ["admin:viewer"]',
            'limit' => 12,
            'showRankingScore' => true,
        ]]], $this->sentRequests());
    }

    public function test_the_eval_search_body_with_embeddings_off_is_the_keyword_one(): void
    {
        $dir = sys_get_temp_dir().'/eval-off-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($dir);
        file_put_contents("{$dir}/en.jsonl", json_encode(['question' => 'How Do I Start', 'expected' => ['A:en:a']])."\n");
        Http::fake(['*/search' => Http::response(['hits' => []])]);

        try {
            $this->artisan('docs:eval-retrieval', ['--eval-dir' => $dir, '--k' => 3])->assertSuccessful();
        } finally {
            File::deleteDirectory($dir);
        }

        $this->assertSame([['POST', '/indexes/docs_chunks/search', [
            'q' => 'how do i start',
            'matchingStrategy' => 'frequency',
            'filter' => 'locale = "en"',
            'limit' => 3,
            'attributesToRetrieve' => ['chunk_id'],
        ]]], $this->sentRequests());
    }
}
