<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\Rag\DocsRetriever;
use App\Support\Documentation\Rag\DocsSearchIndex;
use App\Support\Documentation\Rag\GuideChunks;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-785: DocsRetriever filters by permission BEFORE and AFTER retrieval. Meilisearch is faked:
 * it returns the canned hits regardless of the filter, so the tests assert both the filter sent and
 * that the page-level check drops what the filter alone would have let through.
 */
class DocsRetrieverTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPanelSites;

    private const HOST = 'http://meili.test';

    /** @var list<string> chunk ids the fake Meilisearch returns, in order */
    private array $hits = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPanelSites();
        foreach (GuideChunks::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['services.meilisearch' => ['host' => self::HOST, 'key' => null, 'docs_index' => 'docs_chunks']]);
    }

    /** @param list<string> $ids */
    private function meilisearchReturns(array $ids): void
    {
        $documents = [];
        foreach (GuideChunks::all('abc1234') as $chunk) {
            $documents[$chunk['id']] = DocsSearchIndex::document($chunk);
        }

        $hits = [];
        foreach ($ids as $rank => $id) {
            $this->assertArrayHasKey($id, $documents);
            $hits[] = $documents[$id] + ['_rankingScore' => 1 - $rank / 10];
        }

        Http::fake(['*/indexes/docs_chunks/search' => Http::response(['hits' => $hits])]);
    }

    private function user(array $roles, ?int $organizationId = null): User
    {
        $user = User::factory()->create(['organization_id' => $organizationId ?? Organization::claesenId(), 'is_active' => true]);
        $user->syncRoles($roles);

        return $user;
    }

    private function retriever(): DocsRetriever
    {
        return DocsRetriever::fromConfig();
    }

    /** @return array<string, mixed> body of the one search request sent */
    private function searchBody(): array
    {
        $bodies = [];
        foreach (Http::recorded() as [$request]) {
            if (str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/search')) {
                $bodies[] = $request->data();
            }
        }
        $this->assertCount(1, $bodies);

        return $bodies[0];
    }

    /** @return list<string> */
    private function ids(array $results): array
    {
        return array_column($results, 'chunk_id');
    }

    public function test_the_filter_applies_the_allow_and_deny_rule_for_the_users_roles(): void
    {
        $this->meilisearchReturns(['Core:en:overview']);

        $this->retriever()->search('how do I start', $this->user(['viewer']), 'admin', 'en', 4);

        $body = $this->searchBody();
        $this->assertSame('how do i start', $body['q']); // lower-cased: Meilisearch stop words are case-sensitive
        $this->assertSame('locale = "en" AND allow IN ["admin:viewer"] AND deny NOT IN ["admin:viewer"]', $body['filter']);
        $this->assertSame(12, $body['limit']);
        $this->assertTrue($body['showRankingScore']);
    }

    public function test_every_role_of_the_user_goes_into_both_lists(): void
    {
        $this->meilisearchReturns([]);

        $this->retriever()->search('x', $this->user(['viewer', 'technician']), 'admin', 'en');

        $filter = $this->searchBody()['filter'];
        $list = '["admin:technician","admin:viewer"]';
        $this->assertSame("locale = \"en\" AND allow IN {$list} AND deny NOT IN {$list}", $filter);
    }

    public function test_results_carry_the_chunk_the_panel_url_and_a_score(): void
    {
        $this->meilisearchReturns(['FieldOps:en:overview', 'Core:en:overview']);

        $results = $this->retriever()->search('x', $this->user(['super_admin']), 'admin', 'en');

        $this->assertSame(['FieldOps:en:overview', 'Core:en:overview'], $this->ids($results));
        $this->assertSame('FieldOps:en:overview', $results[0]['id']);
        $this->assertSame('FieldOps', $results[0]['module']);
        $this->assertSame('/documentation/field-ops#overview', $results[0]['url']);
        $this->assertSame(1, $results[0]['score']);
        $this->assertEqualsWithDelta(0.9, $results[1]['score'], 0.0001);
        $this->assertArrayNotHasKey('_rankingScore', $results[0]);
        $this->assertArrayNotHasKey('allow', $results[0]);
        $this->assertArrayNotHasKey('doc_hash', $results[0]);
    }

    public function test_a_technician_gets_field_ops_but_never_mailing_or_website(): void
    {
        // Meilisearch is faked to ignore the filter and return everything: the page check must drop the rest.
        $website = collect(GuideChunks::all('abc1234'))->firstWhere(fn (array $c): bool => $c['module'] === 'Website' && $c['locale'] === 'en')['id'];
        $this->meilisearchReturns(['Mailing:en:overview', $website, 'FieldOps:en:overview']);

        $results = $this->retriever()->search('x', $this->user(['technician']), 'admin', 'en');

        $this->assertSame(['FieldOps:en:overview'], $this->ids($results));
        $this->assertStringContainsString('admin:technician', $this->searchBody()['filter']);
    }

    public function test_the_prefilter_alone_excludes_mailing_for_a_technician(): void
    {
        $chunks = collect(GuideChunks::all('abc1234'))->keyBy('id');
        $rule = $chunks['Mailing:en:overview']['access']['admin'];

        $this->assertNotContains('technician', $rule['allow']);
        $this->assertContains('technician', $chunks['FieldOps:en:overview']['access']['admin']['allow']);
    }

    public function test_route_ineligible_users_never_search(): void
    {
        config(['organizations.enforce' => true]);
        Http::fake()->preventStrayRequests();

        foreach (['organization_id', 'password_set_at'] as $field) {
            $user = $this->user(['technician'])->forceFill([$field => null]);
            $this->assertSame([], $this->retriever()->search('work orders', $user, 'admin'), $field);
        }

        Http::assertNothingSent();
    }

    public function test_an_eligible_user_still_searches_with_the_organization_flag_on(): void
    {
        config(['organizations.enforce' => true]);
        $this->meilisearchReturns(['FieldOps:en:overview']);

        $results = $this->retriever()->search('x', $this->user(['technician']), 'admin', 'en');

        $this->assertSame(['FieldOps:en:overview'], $this->ids($results));
    }

    public function test_a_viewer_who_is_also_a_technician_gets_only_field_ops(): void
    {
        $website = collect(GuideChunks::all('abc1234'))->firstWhere(fn (array $c): bool => $c['module'] === 'Website' && $c['locale'] === 'en')['id'];
        $this->meilisearchReturns(['Mailing:en:overview', $website, 'FieldOps:en:overview']);

        $results = $this->retriever()->search('x', $this->user(['viewer', 'technician']), 'admin', 'en');

        $this->assertSame(['FieldOps:en:overview'], $this->ids($results));
    }

    public function test_a_hit_of_a_module_without_a_page_on_the_panel_is_dropped(): void
    {
        $pages = GuideChunks::guidePages();
        $module = collect($pages)->filter(fn (array $byPanel): bool => ! isset($byPanel['bertels']))->keys()->first();
        $this->assertNotNull($module, 'every module has a Bertels page: pick another panel');
        $offPanel = collect(GuideChunks::all('abc1234'))->firstWhere(fn (array $c): bool => $c['module'] === $module && $c['locale'] === 'en')['id'];
        $onPanel = collect(GuideChunks::all('abc1234'))->firstWhere(fn (array $c): bool => isset($pages[$c['module']]['bertels']) && $c['locale'] === 'en')['id'];
        $this->meilisearchReturns([$offPanel, $onPanel]);
        $bertels = Site::forPanel('bertels')->organization_id;

        $results = $this->retriever()->search('x', $this->user(['super_admin'], $bertels), 'bertels', 'en');

        $this->assertSame([$onPanel], $this->ids($results));
    }

    public function test_the_signed_in_user_and_panel_are_restored_when_meilisearch_throws(): void
    {
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);
        $other = $this->user(['super_admin']);
        $this->actingAs($other);
        Filament::setCurrentPanel(Filament::getPanel('bertels'));

        try {
            $this->retriever()->search('x', $this->user(['super_admin']), 'admin', 'en');
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($other->id, Auth::id());
        $this->assertSame('bertels', Filament::getCurrentPanel()->getId());
    }

    public function test_a_client_gets_nothing_and_meilisearch_is_not_called(): void
    {
        Http::fake()->preventStrayRequests();

        $this->assertSame([], $this->retriever()->search('x', $this->user(['client']), 'admin', 'en'));
        $this->assertSame([], $this->retriever()->search('x', $this->user(['viewer', 'client']), 'admin', 'en'));

        Http::assertNothingSent();
    }

    public function test_a_user_of_another_organization_gets_nothing_on_the_admin_panel(): void
    {
        Http::fake()->preventStrayRequests();
        $bertels = Site::forPanel('bertels')->organization_id;

        $this->assertSame([], $this->retriever()->search('x', $this->user(['admin'], $bertels), 'admin', 'en'));

        Http::assertNothingSent();
    }

    public function test_a_hit_whose_page_is_closed_to_the_user_is_dropped_and_the_limit_is_still_filled(): void
    {
        $this->meilisearchReturns(['Mailing:en:overview', 'Core:en:overview', 'FieldOps:en:overview']);

        $results = $this->retriever()->search('x', $this->user(['technician']), 'admin', 'en', 1);

        $this->assertSame(['FieldOps:en:overview'], $this->ids($results));
    }

    public function test_the_locale_falls_back_to_english_when_there_is_no_guide_in_it(): void
    {
        $this->meilisearchReturns([]);
        $user = $this->user(['super_admin']);

        $this->retriever()->search('x', $user, 'admin', 'fr');
        $this->retriever()->search('x', $user, 'admin', 'nl_BE');

        $filters = [];
        foreach (Http::recorded() as [$request]) {
            $filters[] = $request->data()['filter'];
        }
        $this->assertStringStartsWith('locale = "en" AND', $filters[0]);
        $this->assertStringStartsWith('locale = "nl" AND', $filters[1]);
    }

    public function test_meilisearch_errors_surface_as_runtime_exceptions(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Index `docs_chunks` not found.'], 404)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Meilisearch request failed: Index `docs_chunks` not found.');

        $this->retriever()->search('x', $this->user(['super_admin']), 'admin', 'en');
    }

    public function test_an_unreachable_meilisearch_surfaces_as_a_runtime_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: connection refused'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Meilisearch is unreachable: cURL error 7: connection refused');

        $this->retriever()->search('x', $this->user(['super_admin']), 'admin', 'en');
    }

    public function test_the_signed_in_user_and_the_current_panel_are_restored(): void
    {
        $this->meilisearchReturns(['Core:en:overview']);
        $other = $this->user(['super_admin']);
        $this->actingAs($other);
        Filament::setCurrentPanel(Filament::getPanel('bertels'));

        $this->retriever()->search('x', $this->user(['super_admin']), 'admin', 'en');

        $this->assertSame($other->id, Auth::id());
        $this->assertSame('bertels', Filament::getCurrentPanel()->getId());

        Auth::forgetUser();
        $this->retriever()->search('x', $this->user(['super_admin']), 'admin', 'en');
        $this->assertNull(Auth::user());
    }

    public function test_the_http_request_goes_to_the_search_endpoint_of_the_index(): void
    {
        $this->meilisearchReturns([]);

        $this->retriever()->search('x', $this->user(['super_admin']), 'admin', 'en');

        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST' && $r->url() === self::HOST.'/indexes/docs_chunks/search');
        // Drop the most common words first when not every word matches (the default drops the last ones).
        Http::assertSent(fn (Request $r): bool => ($r->data()['matchingStrategy'] ?? null) === 'frequency');
    }

    /** Meilisearch compares stop words case-sensitively: "How" and "I" must reach it in lower case. */
    public function test_the_question_reaches_meilisearch_in_lower_case(): void
    {
        $this->meilisearchReturns([]);

        $this->retriever()->search('How do I Create a campaign?', $this->user(['super_admin']), 'admin', 'en');

        Http::assertSent(fn (Request $r): bool => ($r->data()['q'] ?? null) === 'how do i create a campaign?');
    }

    private function vertexFake(array $hits): void
    {
        $documents = [];
        foreach (GuideChunks::all('abc1234') as $chunk) {
            $documents[$chunk['id']] = DocsSearchIndex::document($chunk);
        }
        Http::fake([
            '*aiplatform.googleapis.com*' => Http::response(['predictions' => [['embeddings' => ['values' => [0.5, 0.25, 0.125], 'statistics' => ['token_count' => 3]]]]]),
            '*/indexes/docs_chunks/search' => Http::response(['hits' => array_map(fn (string $id): array => $documents[$id] + ['_rankingScore' => 0.9], $hits)]),
        ]);
    }

    private function embeddingsOn(): void
    {
        config(['services.gemini.embedding' => [
            'enabled' => true, 'model' => 'text-multilingual-embedding-002', 'location' => 'europe-west1', 'project' => 'p',
            'dimensions' => 3, 'semantic_ratio' => 0.7,
        ]]);
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andReturn('fake-token'));
    }

    public function test_with_embeddings_on_the_lower_cased_question_is_embedded_and_the_search_is_hybrid(): void
    {
        $this->embeddingsOn();
        $this->vertexFake(['Core:en:overview']);

        $results = $this->retriever()->search('How do I START', $this->user(['super_admin']), 'admin', 'en', 4);

        $this->assertSame(['Core:en:overview'], $this->ids($results));
        $vertex = [];
        foreach (Http::recorded() as [$request]) {
            if (str_contains($request->url(), 'aiplatform')) {
                $vertex[] = $request->data();
            }
        }
        $this->assertSame([['instances' => [['content' => 'how do i start', 'task_type' => 'RETRIEVAL_QUERY']], 'parameters' => ['outputDimensionality' => 3]]], $vertex);
        $body = $this->searchBody();
        $this->assertSame(['embedder' => 'docs', 'semanticRatio' => 0.7], $body['hybrid']);
        $this->assertSame([0.5, 0.25, 0.125], $body['vector']);
        // The permission prefilter is exactly the keyword one.
        $this->assertSame('locale = "en" AND allow IN ["admin:super_admin"] AND deny NOT IN ["admin:super_admin"]', $body['filter']);
        $this->assertSame('how do i start', $body['q']);
    }

    public function test_a_user_who_passes_the_gates_but_can_open_no_guide_reaches_neither_vertex_nor_meilisearch(): void
    {
        $this->embeddingsOn();
        Http::fake()->preventStrayRequests();
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldNotReceive('getAccessToken'));
        $technician = $this->user(['technician']);
        // KNX-78 opened the Magazijn guide to every active Electro Bertels user, and every other
        // role opens at least one guide on its panel, so no real panel has such a user any more.
        // A panel without documentation pages keeps the case explicit: the gates pass, no guide opens.
        $panel = Panel::make()->id('docs-retriever-no-guides');

        $this->assertTrue($technician->hasPanelAccess() && $technician->canAccessPanel($panel));
        $this->assertSame([], $this->retriever()->search('how do I start', $technician, $panel, 'en'));

        Http::assertNothingSent();
        $this->assertNull(Auth::user(), 'the user is restored (signed out) after the check');
    }

    public function test_with_embeddings_on_a_user_who_cannot_search_never_reaches_vertex(): void
    {
        $this->embeddingsOn();
        $this->vertexFake([]);

        $this->assertSame([], $this->retriever()->search('anything', $this->user(['client']), 'admin', 'en'));

        Http::assertNothingSent();
    }

    public function test_with_embeddings_off_the_search_is_keyword_only_and_vertex_is_never_called(): void
    {
        config(['services.gemini.embedding.enabled' => false]);
        $this->meilisearchReturns(['Core:en:overview']);

        $this->retriever()->search('how do I start', $this->user(['viewer']), 'admin', 'en');

        $body = $this->searchBody();
        $this->assertArrayNotHasKey('hybrid', $body);
        $this->assertArrayNotHasKey('vector', $body);
        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('aiplatform', $request->url());
        }
    }

    public function test_with_embeddings_on_a_vertex_failure_is_an_error_not_a_silent_keyword_search(): void
    {
        $this->embeddingsOn();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response('boom', 500)]);

        $this->expectException(RuntimeException::class);
        $this->retriever()->search('how', $this->user(['super_admin']), 'admin', 'en');
    }
}
