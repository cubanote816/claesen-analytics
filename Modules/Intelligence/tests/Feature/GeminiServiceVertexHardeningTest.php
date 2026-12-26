<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Mockery;
use Modules\Intelligence\Exceptions\GeminiProviderException;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\VertexGeminiHttp;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-773 S5 — the CLA-732/737 hardening lives INSIDE GeminiService, the single
 * Gemini gate, so every consumer inherits it: the endpoint is validated through
 * VertexGeminiHttp::endpoint() BEFORE the token is fetched, requests go out
 * through VertexGeminiHttp::request() (never following a redirect) keeping the
 * CLA-702 timeouts, any non-2xx is a failure, and logs carry only the status
 * or the exception class, never a body or a message.
 */
final class GeminiServiceVertexHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';

    private const SAFE = 'https://europe-west1-aiplatform.googleapis.com'.self::PATH;

    private const BODY = 'secret-body-xyz';

    private const MESSAGE = 'secret-msg-xyz';

    /** @var list<PendingRequest> */
    private array $built = [];

    private int $endpointCalls = 0;

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Http::preventStrayRequests();
        config(['services.gemini.url' => self::SAFE, 'services.gemini.timeout' => 17, 'services.gemini.connect_timeout' => 4]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'http scheme' => ['http://europe-west1-aiplatform.googleapis.com'.self::PATH],
            'foreign host' => ['https://evil.example'.self::PATH],
            'lookalike suffix host' => ['https://europe-west1-aiplatform.googleapis.com.evil.example'.self::PATH],
            'userinfo' => ['https://user:pw@europe-west1-aiplatform.googleapis.com'.self::PATH],
            'userinfo host swap' => ['https://europe-west1-aiplatform.googleapis.com@evil.example'.self::PATH],
            'explicit port' => ['https://europe-west1-aiplatform.googleapis.com:8443'.self::PATH],
            'backslash authority trick' => ['https://evil.example\\@europe-west1-aiplatform.googleapis.com'.self::PATH],
            'no scheme' => ['europe-west1-aiplatform.googleapis.com'.self::PATH],
        ];
    }

    private function token(?string $token = 'fake-access-token'): void
    {
        $this->app->instance(GoogleServiceAccountAuthService::class, new class($token) extends GoogleServiceAccountAuthService
        {
            public function __construct(private ?string $token) {}

            public function getAccessToken(): ?string
            {
                return $this->token;
            }
        });
    }

    private function strictAuth(): void
    {
        $auth = Mockery::mock(GoogleServiceAccountAuthService::class);
        $auth->shouldNotReceive('getAccessToken');
        $this->app->instance(GoogleServiceAccountAuthService::class, $auth);
    }

    /** Binds a VertexGeminiHttp that records its use and the PendingRequest it hands out. */
    private function spyOnVertex(): void
    {
        $test = $this;

        $this->app->instance(VertexGeminiHttp::class, new class($test) extends VertexGeminiHttp
        {
            public function __construct(private GeminiServiceVertexHardeningTest $test) {}

            public function request(string $token): PendingRequest
            {
                $pending = parent::request($token);
                $this->test->recordRequest($pending);

                return $pending;
            }

            public function endpoint(): string
            {
                $this->test->recordEndpoint();

                return parent::endpoint();
            }
        });
    }

    public function recordRequest(PendingRequest $pending): void
    {
        $this->built[] = $pending;
    }

    public function recordEndpoint(): void
    {
        $this->endpointCalls++;
    }

    private function captureLogs(): void
    {
        $this->logged = [];
        $capture = function (...$arguments): void {
            $this->logged[] = (string) json_encode($arguments);
        };

        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
            Log::shouldReceive($level)->zeroOrMoreTimes()->andReturnUsing($capture);
        }
    }

    private function answer(string $text = '{"ok":true}'): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]];
    }

    // ---- endpoint validated before the token --------------------------

    #[DataProvider('unsafeUrls')]
    public function test_generate_text_refuses_an_unsafe_endpoint_before_the_token_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->strictAuth();
        Http::fake();

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException $e) {
            $this->assertSame(0, $e->getCode());
            $this->assertStringNotContainsString('evil.example', $e->getMessage());
            $this->assertStringNotContainsString('pw', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_generate_content_refuses_an_unsafe_endpoint_before_the_token_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->strictAuth();
        Http::fake();

        $this->expectException(GeminiProviderException::class);

        try {
            app(GeminiService::class)->generateContent('gemini-2.5-flash', 'prompt');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_the_generic_structured_call_returns_its_empty_fallback_for_an_unsafe_endpoint(): void
    {
        config(['services.gemini.url' => 'https://evil.example'.self::PATH]);
        $this->strictAuth();
        Http::fake();

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));
        Http::assertNothingSent();
    }

    public function test_a_google_https_host_in_the_wrong_region_only_warns_and_still_sends(): void
    {
        $url = 'https://us-central1-aiplatform.googleapis.com/v1/projects/p/locations/us-central1/publishers/google/models/m:generateContent';
        config(['services.gemini.url' => $url]);
        $this->token();
        Http::fake([$url => Http::response($this->answer(), 200)]);
        Log::spy();

        $this->assertSame('{"ok":true}', app(GeminiService::class)->generateText('prompt'));

        Http::assertSent(fn ($request): bool => $request->url() === $url
            && $request->header('Authorization') === ['Bearer fake-access-token']);
        Log::shouldHaveReceived('warning')->once();
    }

    // ---- requests go through VertexGeminiHttp, never following redirects, with the CLA-702 timeouts

    public function test_generate_text_goes_through_the_helper_without_redirects_and_keeps_the_timeouts(): void
    {
        $this->spyOnVertex();
        $this->token();
        Http::fake([self::SAFE => Http::response($this->answer(), 200)]);

        app(GeminiService::class)->generateText('prompt');

        $this->assertSame(1, $this->endpointCalls, 'endpoint() was not used exactly once');
        $this->assertCount(1, $this->built, 'request() was not used exactly once');

        $options = $this->built[0]->getOptions();
        $this->assertFalse($options['allow_redirects']);
        $this->assertSame(17, $options['timeout']);
        $this->assertSame(4, $options['connect_timeout']);
        Http::assertSent(fn ($request): bool => $request->url() === self::SAFE);
    }

    public function test_generate_content_goes_through_the_helper_without_redirects_and_keeps_its_timeout(): void
    {
        $this->spyOnVertex();
        $this->token();
        $expected = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/other-model:generateContent';
        Http::fake([$expected => Http::response($this->answer('hi'), 200)]);

        $result = app(GeminiService::class)->generateContent('other-model', 'prompt', timeoutSeconds: 9);

        $this->assertSame('hi', $result['text']);
        $this->assertGreaterThanOrEqual(1, $this->endpointCalls);
        $this->assertCount(1, $this->built);

        $options = $this->built[0]->getOptions();
        $this->assertFalse($options['allow_redirects']);
        $this->assertSame(9, $options['timeout']);
        $this->assertSame(4, $options['connect_timeout']);
    }

    // ---- a non-2xx is a failure ---------------------------------------

    public function test_a_redirect_response_is_a_failure_and_is_not_parsed_or_repeated(): void
    {
        $this->token();
        Http::fake([self::SAFE => Http::response($this->answer('PARSED-AS-SUCCESS'), 302, ['Location' => 'https://evil.example/x'])]);

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException $e) {
            $this->assertStringContainsString('302', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_a_redirect_response_is_a_failure_for_generate_content_too(): void
    {
        $this->token();
        Http::fake(['*' => Http::response($this->answer('PARSED-AS-SUCCESS'), 302, ['Location' => 'https://evil.example/x'])]);

        $this->expectException(GeminiProviderException::class);

        app(GeminiService::class)->generateContent('gemini-2.5-flash', 'prompt');
    }

    public function test_the_generic_structured_call_maps_a_redirect_to_its_empty_fallback(): void
    {
        $this->token();
        Http::fake([self::SAFE => Http::response($this->answer('{"ok":true,"archetype_label":"Hacked"}'), 302, ['Location' => 'https://evil.example/x'])]);

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));
    }

    // ---- logs: status or exception class only --------------------------

    public function test_an_http_failure_logs_the_status_but_never_the_body(): void
    {
        $this->token();
        $this->captureLogs();
        Http::fake([self::SAFE => Http::response(self::BODY, 500)]);

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException $e) {
            $this->assertStringNotContainsString(self::BODY, $e->getMessage());
        }

        $all = implode("\n", $this->logged);
        $this->assertNotSame([], $this->logged);
        $this->assertStringContainsString('500', $all);
        $this->assertStringNotContainsString(self::BODY, $all);
    }

    public function test_a_transport_failure_logs_the_exception_class_but_never_the_message(): void
    {
        $this->token();
        $this->captureLogs();
        Http::fake([self::SAFE => fn () => throw new ConnectionException(self::MESSAGE)]);

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException $e) {
            $this->assertStringNotContainsString(self::MESSAGE, $e->getMessage());
            // A previous exception tells callers it was transport, but carries only the class.
            $this->assertNotNull($e->getPrevious());
            $this->assertSame('ConnectionException', $e->getPrevious()->getMessage());
        }

        $all = implode("\n", $this->logged);
        $this->assertStringContainsString('ConnectionException', $all);
        $this->assertStringNotContainsString(self::MESSAGE, $all);
    }

    public function test_a_refused_endpoint_logs_no_url_or_credentials(): void
    {
        config(['services.gemini.url' => 'https://user:pw@evil.example'.self::PATH.'?key=secret-query']);
        $this->strictAuth();
        $this->captureLogs();
        Http::fake();

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));

        $all = implode("\n", $this->logged);
        $this->assertNotSame([], $this->logged);
        $this->assertStringNotContainsString('evil.example', $all);
        $this->assertStringNotContainsString('pw', $all);
        $this->assertStringNotContainsString('secret-query', $all);
    }
}
