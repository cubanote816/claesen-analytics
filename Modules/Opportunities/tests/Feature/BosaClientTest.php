<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use Modules\Opportunities\Services\BosaClient;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-727 — BosaClient downloads and decodes only. All traffic is faked: no
 * test ever reaches publicprocurement.be.
 */
class BosaClientTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/bosa';

    private const TOKEN_URL = 'https://www.publicprocurement.be/auth/realms/supplier/protocol/openid-connect/token';

    private const SEARCH_URL = 'https://www.publicprocurement.be/api/sea/search/publications';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Sleep::fake(false);

        parent::tearDown();
    }

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    private function envConfig(): string
    {
        return file_get_contents(self::FIXTURES.'/env.config.js');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeBosa(array $overrides = []): void
    {
        Http::preventStrayRequests();
        Http::fake($overrides + [
            'www.publicprocurement.be/env.config.js' => Http::response($this->envConfig(), 200),
            'www.publicprocurement.be/auth/*' => Http::response($this->fixture('token'), 200),
            'www.publicprocurement.be/api/sea/search/publications' => Http::response($this->fixture('search-page'), 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response($this->fixture('detail-ted-published'), 200),
        ]);
    }

    private function sentCount(string $urlFragment): int
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), $urlFragment))->count();
    }

    public function test_the_secret_is_read_from_env_config_and_sent_as_basic_auth_to_the_token_url(): void
    {
        $this->fakeBosa();

        $result = (new BosaClient)->search(['cpvCodes' => ['45316000']], 1);

        $this->assertCount(3, $result['publications']);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::TOKEN_URL
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('frontend-public:fixture-not-a-real-secret'))
            && $request->isForm()
            && $request['grant_type'] === 'client_credentials');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SEARCH_URL
            && $request->hasHeader('Authorization', 'Bearer fixture-access-token'));
    }

    public function test_every_api_request_carries_trace_id_language_and_identifying_headers(): void
    {
        $this->fakeBosa();

        $client = new BosaClient;
        $client->search([], 1);
        $client->detail('99ba0a3b-2f33-48dc-b39c-e18982050401');

        $api = Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/api/'));
        $this->assertCount(2, $api);

        $traceIds = [];

        foreach ($api as [$request]) {
            $trace = $request->header('BelGov-Trace-Id')[0] ?? '';
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $trace);
            $this->assertSame(['nl'], $request->header('Accept-Language'));
            $this->assertSame(['application/json'], $request->header('Accept'));
            $this->assertStringContainsString('CLA-727', $request->header('User-Agent')[0]);
            $traceIds[] = $trace;
        }

        $this->assertCount(2, array_unique($traceIds), 'each request needs a fresh trace id');
    }

    public function test_search_posts_the_filters_page_and_page_size(): void
    {
        $this->fakeBosa();

        (new BosaClient)->search(['publicationDateFrom' => '2026-09-01', 'cpvCodes' => ['45316000']], 2, 50);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SEARCH_URL
            && $request->method() === 'POST'
            && $request->data() === [
                'publicationDateFrom' => '2026-09-01',
                'cpvCodes' => ['45316000'],
                'page' => 2,
                'pageSize' => 50,
            ]);
    }

    public function test_publications_pages_until_a_short_page_and_reuses_one_token(): void
    {
        $page = $this->fixture('search-page');
        $first = ['publications' => array_fill(0, 100, $page['publications'][0]), 'totalCount' => 103];
        $second = ['publications' => $page['publications'], 'totalCount' => 103];

        $this->fakeBosa([
            self::SEARCH_URL => Http::sequence()->push($first)->push($second),
        ]);

        $all = iterator_to_array((new BosaClient)->publications(['cpvCodes' => ['45316000']]), false);

        $this->assertCount(103, $all);
        $this->assertSame(2, $this->sentCount('/api/sea/search/publications'));
        $this->assertSame(1, $this->sentCount('/auth/'));
        $this->assertSame(1, $this->sentCount('env.config.js'));

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SEARCH_URL && ($request['page'] ?? null) === 2);
    }

    public function test_publications_stops_when_total_count_is_reached_on_a_full_page(): void
    {
        $page = $this->fixture('search-page');
        $full = ['publications' => array_fill(0, 100, $page['publications'][0]), 'totalCount' => 100];

        $this->fakeBosa([self::SEARCH_URL => Http::response($full, 200)]);

        $all = iterator_to_array((new BosaClient)->publications([]), false);

        $this->assertCount(100, $all);
        $this->assertSame(1, $this->sentCount('/api/sea/search/publications'));
    }

    public function test_publications_stops_at_the_limit_without_fetching_further_pages(): void
    {
        $page = $this->fixture('search-page');
        $first = ['publications' => array_fill(0, 100, $page['publications'][0]), 'totalCount' => 500];

        $this->fakeBosa([self::SEARCH_URL => Http::response($first, 200)]);

        $all = iterator_to_array((new BosaClient)->publications([], 7), false);

        $this->assertCount(7, $all);
        $this->assertSame(1, $this->sentCount('/api/sea/search/publications'));
    }

    public function test_detail_issues_a_get_for_the_publication_workspace(): void
    {
        $this->fakeBosa();

        $detail = (new BosaClient)->detail('99ba0a3b-2f33-48dc-b39c-e18982050401');

        $this->assertSame('657097-2026', $detail['versions'][0]['notice']['publicationId']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://www.publicprocurement.be/api/dos/publication-workspaces/99ba0a3b-2f33-48dc-b39c-e18982050401'
            && $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer fixture-access-token'));
    }

    public function test_a_429_is_retried_and_then_succeeds(): void
    {
        $this->fakeBosa([
            self::SEARCH_URL => Http::sequence()
                ->push('', 429)
                ->push($this->fixture('search-page'), 200),
        ]);

        $result = (new BosaClient)->search([], 1);

        $this->assertCount(3, $result['publications']);
        $this->assertSame(2, $this->sentCount('/api/sea/search/publications'));
    }

    public function test_a_persistent_server_error_throws_after_the_attempts(): void
    {
        $this->fakeBosa([self::SEARCH_URL => Http::response('', 503)]);

        try {
            (new BosaClient)->search([], 1);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('BOSA search request failed with HTTP 503.', $exception->getMessage());
        }

        $this->assertSame(BosaClient::MAX_ATTEMPTS, $this->sentCount('/api/sea/search/publications'));
    }

    public function test_a_401_re_mints_the_token_once(): void
    {
        $this->fakeBosa([
            self::SEARCH_URL => Http::sequence()
                ->push('', 401)
                ->push($this->fixture('search-page'), 200),
        ]);

        $result = (new BosaClient)->search([], 1);

        $this->assertCount(3, $result['publications']);
        $this->assertSame(2, $this->sentCount('/auth/'));
        $this->assertSame(2, $this->sentCount('/api/sea/search/publications'));
    }

    public function test_a_second_401_is_not_retried_again(): void
    {
        $this->fakeBosa([self::SEARCH_URL => Http::response('', 401)]);

        try {
            (new BosaClient)->search([], 1);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('BOSA search request failed with HTTP 401.', $exception->getMessage());
        }

        $this->assertSame(2, $this->sentCount('/api/sea/search/publications'));
        $this->assertSame(2, $this->sentCount('/auth/'));
    }

    public function test_a_missing_secret_throws_and_no_search_request_is_made(): void
    {
        $withoutSecret = str_replace("  VITE_AUTH_CLIENTSECRET: 'fixture-not-a-real-secret',\n", '', $this->envConfig());

        $this->fakeBosa(['www.publicprocurement.be/env.config.js' => Http::response($withoutSecret, 200)]);

        try {
            (new BosaClient)->search([], 1);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('VITE_AUTH_CLIENTSECRET', $exception->getMessage());
        }

        $this->assertSame(0, $this->sentCount('/api/sea/search/publications'));
        $this->assertSame(0, $this->sentCount('/auth/'));
    }

    public function test_double_quoted_values_in_env_config_are_accepted(): void
    {
        $double = str_replace("'", '"', $this->envConfig());

        $this->fakeBosa(['www.publicprocurement.be/env.config.js' => Http::response($double, 200)]);

        (new BosaClient)->search([], 1);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::TOKEN_URL
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('frontend-public:fixture-not-a-real-secret')));
    }

    public function test_at_least_one_second_separates_consecutive_requests(): void
    {
        $this->fakeBosa();

        $client = new BosaClient;
        $client->search([], 1);
        $client->detail('99ba0a3b-2f33-48dc-b39c-e18982050401');

        // env.config, token, search, detail: three gaps, time is frozen so each is the full interval.
        $this->assertSame(4, Http::recorded()->count());
        Sleep::assertSleptTimes(3);
        Sleep::assertSlept(fn ($duration): bool => $duration->totalMilliseconds >= 1000, 3);
    }

    public function test_the_minimum_interval_is_configurable(): void
    {
        $this->fakeBosa();

        (new BosaClient(2500))->detail('x');

        Sleep::assertSlept(fn ($duration): bool => $duration->totalMilliseconds === 2500.0, 2);
    }

    private function envConfigWithAuthUrl(string $url): string
    {
        return str_replace('https://www.publicprocurement.be/auth', $url, $this->envConfig());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function offOriginAuthUrls(): array
    {
        return [
            'other host' => ['https://evil.example/auth'],
            'plain http' => ['http://www.publicprocurement.be/auth'],
            'lookalike host' => ['https://www.publicprocurement.be.evil.example/auth'],
            'userinfo trick' => ['https://www.publicprocurement.be@evil.example/auth'],
            'other port' => ['https://www.publicprocurement.be:8443/auth'],
        ];
    }

    #[DataProvider('offOriginAuthUrls')]
    public function test_an_auth_url_outside_the_approved_origin_throws_before_any_credential_is_sent(string $authUrl): void
    {
        $this->fakeBosa(['www.publicprocurement.be/env.config.js' => Http::response($this->envConfigWithAuthUrl($authUrl), 200)]);

        try {
            (new BosaClient)->search([], 1);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('VITE_AUTH_URL', $exception->getMessage());
            $this->assertStringNotContainsString('fixture-not-a-real-secret', $exception->getMessage());
        }

        Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization')
            || ! str_starts_with($request->url(), 'https://www.publicprocurement.be/'));
        $this->assertSame(0, $this->sentCount('/auth/'));
        $this->assertSame(0, $this->sentCount('/api/'));
    }

    public function test_redirects_are_disabled_on_the_config_and_token_requests(): void
    {
        $seen = [];

        Http::fake(function (Request $request, array $options) use (&$seen) {
            $seen[$request->url()] = $options['allow_redirects'] ?? null;

            return str_contains($request->url(), 'env.config.js')
                ? Http::response($this->envConfig(), 200)
                : (str_contains($request->url(), '/auth/')
                    ? Http::response($this->fixture('token'), 200)
                    : Http::response($this->fixture('search-page'), 200));
        });

        (new BosaClient)->search([], 1);

        $this->assertFalse($seen['https://www.publicprocurement.be/env.config.js']);
        $this->assertFalse($seen[self::TOKEN_URL]);
    }

    public function test_a_redirect_on_env_config_fails_and_is_not_followed(): void
    {
        $this->fakeBosa(['www.publicprocurement.be/env.config.js' => Http::response('', 302, ['Location' => 'https://evil.example/env.config.js'])]);

        try {
            (new BosaClient)->search([], 1);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('BOSA config request failed with HTTP 302.', $exception->getMessage());
        }

        $this->assertSame(0, $this->sentCount('/auth/'));
        $this->assertSame(0, $this->sentCount('evil.example'));
    }

    public function test_a_redirect_on_the_token_request_fails_and_is_not_followed(): void
    {
        $this->fakeBosa(['www.publicprocurement.be/auth/*' => Http::response('', 307, ['Location' => 'https://evil.example/token'])]);

        try {
            (new BosaClient)->search([], 1);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('BOSA token request failed with HTTP 307.', $exception->getMessage());
        }

        $this->assertSame(0, $this->sentCount('evil.example'));
        $this->assertSame(0, $this->sentCount('/api/'));
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: string}>
     */
    public static function failingSteps(): array
    {
        return [
            'config 500' => ['www.publicprocurement.be/env.config.js', 500, 'config'],
            'token 401' => ['www.publicprocurement.be/auth/*', 401, 'token'],
            'token 500' => ['www.publicprocurement.be/auth/*', 500, 'token'],
            'search 500' => [self::SEARCH_URL, 500, 'search'],
            'detail 500' => ['www.publicprocurement.be/api/dos/publication-workspaces/*', 500, 'detail'],
        ];
    }

    #[DataProvider('failingSteps')]
    public function test_a_failed_response_never_leaks_its_body_into_the_exception(string $url, int $status, string $step): void
    {
        $this->fakeBosa([$url => Http::response('{"echo":"client_secret=fixture-not-a-real-secret"}', $status)]);

        try {
            $client = new BosaClient;
            $step === 'detail' ? $client->detail('x') : $client->search([], 1);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame("BOSA {$step} request failed with HTTP {$status}.", $exception->getMessage());
            $this->assertNull($exception->getPrevious());
            $this->assertStringNotContainsString('fixture-not-a-real-secret', (string) $exception);
            $this->assertStringNotContainsString('fixture-not-a-real-secret', $exception->getMessage());
        }
    }

    public function test_an_interval_below_one_second_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BosaClient(500);
    }

    public function test_a_429_retry_is_spaced_at_least_one_second_from_the_failed_attempt(): void
    {
        $this->fakeBosa([
            self::SEARCH_URL => Http::sequence()->push('', 429)->push($this->fixture('search-page'), 200),
        ]);

        (new BosaClient)->search([], 1);

        // env.config, token, search #1, search #2: three gaps, each >= 1 s.
        Sleep::assertSlept(fn ($duration): bool => $duration->totalMilliseconds >= 1000, 3);
    }
}
