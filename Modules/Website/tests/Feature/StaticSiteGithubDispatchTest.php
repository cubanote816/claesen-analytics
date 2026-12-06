<?php

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Core\Models\Site;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Jobs\TriggerStaticSiteRebuildJob;
use Modules\Website\Models\PublicationState;
use Modules\Website\Services\StaticSitePublicationService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-790 S6 — per-site delivery driver: `webhook` (signed, unchanged) or `github_dispatch`.
 */
class StaticSiteGithubDispatchTest extends TestCase
{
    use RefreshDatabase;

    private const REPO = 'cubanote816/website-claesen-v2';

    private const URL = 'https://api.github.com/repos/cubanote816/website-claesen-v2/dispatches';

    private const TOKEN = 'test-token-SECRET-123';

    private StaticSitePublicationService $svc;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'static_site.enabled' => true,
            'static_site.driver' => 'webhook',
            'static_site.webhook_url' => 'http://fake-frontend:9000/rebuild',
            'static_site.webhook_secret' => 'test-secret',
            'static_site.webhook_timeout' => 3,
            'static_site.environment' => 'testing',
            'static_site.github_repo' => null,
            'static_site.github_token' => self::TOKEN,
        ]);

        $this->svc = new StaticSitePublicationService;
    }

    private function site(array $attrs): void
    {
        Site::query()->findOrFail(Site::claesenId())->update($attrs);
    }

    private function githubSite(): void
    {
        $this->site(['static_site_driver' => 'github_dispatch', 'static_site_github_repo' => self::REPO]);
    }

    private function state(string $key): PublicationState
    {
        \DB::table('website_publication_states')->truncate();
        $s = PublicationState::current();
        $s->markPending();
        $s->recordDispatch($key);

        return $s;
    }

    private function job(string $key, string $reason = 'manual', ?array $keys = null): TriggerStaticSiteRebuildJob
    {
        return new TriggerStaticSiteRebuildJob(Site::claesenId(), $key, $reason, false, $keys);
    }

    /** Runs the job like the queue would: handle(), then failed() once retries are exhausted. */
    private function runUntilFailed(TriggerStaticSiteRebuildJob $job): \Throwable
    {
        try {
            $job->handle($this->svc);
        } catch (\Throwable $e) {
            $job->failed($e);

            return $e;
        }

        $this->fail('The job was expected to throw.');
    }

    // ── Delivery ──────────────────────────────────────────────────────────────

    public function test_site_with_github_dispatch_posts_exact_request_and_marks_accepted(): void
    {
        $this->githubSite();
        $s = $this->state('K1');
        Http::fake(['*' => Http::response('', 204)]);

        $this->job('K1', 'manual')->handle($this->svc);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) {
            return $r->method() === 'POST'
                && $r->url() === self::URL
                && $r->header('Accept') === ['application/vnd.github+json']
                && $r->header('Authorization') === ['Bearer '.self::TOKEN]
                && $r->header('X-GitHub-Api-Version') === ['2022-11-28']
                && $r->header('User-Agent') !== []
                && ! str_contains($r->header('User-Agent')[0], '@')
                && $r->header('X-Webhook-Signature') === []
                && $r->body() === '{"event_type":"backend_update","client_payload":{"reason":"manual","keys":[]}}';
        });

        $s->refresh();
        $this->assertSame(PublicationStatus::ACCEPTED, $s->status);
        $this->assertNull($s->last_error);
    }

    public function test_keys_are_forwarded_in_client_payload(): void
    {
        $this->githubSite();
        $this->state('K2');
        Http::fake(['*' => Http::response('', 204)]);

        $this->job('K2', 'announcement', ['announcements'])->handle($this->svc);

        Http::assertSent(fn (Request $r) => $r->body() === '{"event_type":"backend_update","client_payload":{"reason":"announcement","keys":["announcements"]}}');
    }

    public function test_config_level_driver_works_without_site_override(): void
    {
        config(['static_site.driver' => 'github_dispatch', 'static_site.github_repo' => self::REPO]);
        $s = $this->state('K3');
        Http::fake(['*' => Http::response('', 204)]);

        $this->job('K3')->handle($this->svc);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === self::URL);
        $this->assertSame(PublicationStatus::ACCEPTED, $s->refresh()->status);
    }

    public function test_site_repo_overrides_config_repo(): void
    {
        config(['static_site.driver' => 'github_dispatch', 'static_site.github_repo' => 'other/repo']);
        $this->site(['static_site_github_repo' => self::REPO]);
        $this->state('K3b');
        Http::fake(['*' => Http::response('', 204)]);

        $this->job('K3b')->handle($this->svc);

        Http::assertSent(fn (Request $r) => $r->url() === self::URL);
    }

    public function test_site_webhook_driver_overrides_config_github_driver(): void
    {
        config(['static_site.driver' => 'github_dispatch', 'static_site.github_repo' => self::REPO]);
        $this->site(['static_site_driver' => 'webhook']);
        $this->state('K4');
        Http::fake(['*' => Http::response('', 202)]);

        $this->job('K4')->handle($this->svc);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://fake-frontend:9000/rebuild' && $r->header('X-Webhook-Signature') !== []);
    }

    public function test_site_github_driver_overrides_config_webhook_driver(): void
    {
        $this->githubSite();
        $this->state('K5');
        Http::fake(['*' => Http::response('', 204)]);

        $this->job('K5')->handle($this->svc);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === self::URL);
    }

    // ── Failures ──────────────────────────────────────────────────────────────

    #[DataProvider('failingStatuses')]
    public function test_non_204_follows_the_webhook_failure_path(int $status): void
    {
        $this->githubSite();
        $s = $this->state('F1');
        Http::fake(['*' => Http::response('{"message":"nope"}', $status)]);

        // Same retry semantics: handle() throws a RuntimeException and the state stays pending…
        $job = $this->job('F1');
        try {
            $job->handle($this->svc);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString("HTTP {$status}", $e->getMessage());
            $this->assertStringNotContainsString(self::TOKEN, $e->getMessage());
        }
        $this->assertSame(PublicationStatus::PENDING, $s->refresh()->status);

        // …and once retries are exhausted failed() marks the error state.
        $job->failed($e);
        $s->refresh();
        $this->assertSame(PublicationStatus::ERROR, $s->status);
        $this->assertStringContainsString("HTTP {$status}", $s->last_error);
        $this->assertStringNotContainsString(self::TOKEN, $s->last_error);
        $this->assertStringNotContainsString(self::TOKEN, json_encode(\DB::table('activity_log')->get()));
    }

    public static function failingStatuses(): array
    {
        return ['401' => [401], '422' => [422], '500' => [500], '202 is not success' => [202]];
    }

    public function test_connection_exception_follows_the_failure_path(): void
    {
        $this->githubSite();
        $this->state('F2');
        Http::fake(fn () => throw new ConnectionException('boom'));

        $e = $this->runUntilFailed($this->job('F2'));

        $this->assertInstanceOf(\RuntimeException::class, $e);
        $this->assertSame(PublicationStatus::ERROR, PublicationState::current()->status);
    }

    public function test_missing_token_sends_nothing_and_fails_closed(): void
    {
        $this->githubSite();
        config(['static_site.github_token' => null]);
        $this->state('M1');
        Http::fake();

        $e = $this->runUntilFailed($this->job('M1'));

        Http::assertNothingSent();
        $this->assertStringContainsString('token', strtolower($e->getMessage()));
        $this->assertSame(PublicationStatus::ERROR, PublicationState::current()->status);
    }

    #[DataProvider('badRepos')]
    public function test_invalid_or_missing_repo_sends_nothing_and_fails_closed(?string $repo): void
    {
        $this->site(['static_site_driver' => 'github_dispatch', 'static_site_github_repo' => $repo]);
        $this->state('M2');
        Http::fake();

        $e = $this->runUntilFailed($this->job('M2'));

        Http::assertNothingSent();
        $this->assertStringContainsString('repo', strtolower($e->getMessage()));
        $this->assertStringNotContainsString(self::TOKEN, $e->getMessage());
        $state = PublicationState::current();
        $this->assertSame(PublicationStatus::ERROR, $state->status);
        $this->assertStringNotContainsString(self::TOKEN, $state->last_error);
    }

    public static function badRepos(): array
    {
        return ['not a repo' => ['not a repo'], 'three parts' => ['a/b/c'], 'missing' => [null]];
    }

    public function test_unknown_driver_fails_closed(): void
    {
        $this->site(['static_site_driver' => 'carrier_pigeon']);
        $this->state('M3');
        Http::fake();

        $this->runUntilFailed($this->job('M3'));

        Http::assertNothingSent();
    }

    // ── Regression pin: the signed webhook is unchanged ──────────────────────

    public function test_default_driver_still_posts_the_signed_webhook_unchanged(): void
    {
        $s = $this->state('R1');
        Http::fake(['*' => Http::response('', 202)]);

        $this->job('R1', 'manual')->handle($this->svc);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) {
            $ts = $r->header('X-Webhook-Timestamp')[0] ?? '';
            $body = $r->body();

            return $r->method() === 'POST'
                && $r->url() === 'http://fake-frontend:9000/rebuild'
                && $body === '{"source":"backend","environment":"testing","reason":"manual","force":false}'
                && $r->header('Content-Type') === ['application/json']
                && ctype_digit($ts)
                && $r->header('X-Webhook-Signature') === ['sha256='.hash_hmac('sha256', $ts.'.'.$body, 'test-secret')]
                && $r->header('Authorization') === []
                && $r->header('X-GitHub-Api-Version') === [];
        });
        $this->assertSame(PublicationStatus::ACCEPTED, $s->refresh()->status);
    }

    public function test_driver_columns_are_never_serialized(): void
    {
        $this->githubSite();

        $array = Site::query()->findOrFail(Site::claesenId())->toArray();

        $this->assertArrayNotHasKey('static_site_driver', $array);
        $this->assertArrayNotHasKey('static_site_github_repo', $array);
        $this->assertArrayNotHasKey('static_site_webhook_secret', $array);
    }
}
