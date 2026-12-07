<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Mockery;
use Modules\Opportunities\Jobs\FetchBosaNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Services\BosaClient;
use Modules\Opportunities\Support\TedCpvScope;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-727 — FetchBosaNoticesJob end to end against fixtures (Http::fake only).
 * Demo-only and manual: it must never appear on the scheduler or be dispatched
 * from provider code.
 */
class FetchBosaNoticesJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/bosa';

    private const TED_WORKSPACE = '99ba0a3b-2f33-48dc-b39c-e18982050401';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);

        parent::tearDown();
    }

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    private function fakeBosa(?array $search = null): void
    {
        Http::fake([
            'www.publicprocurement.be/env.config.js' => Http::response(file_get_contents(self::FIXTURES.'/env.config.js'), 200),
            'www.publicprocurement.be/auth/*' => Http::response($this->fixture('token'), 200),
            'www.publicprocurement.be/api/sea/search/publications' => Http::response($search ?? $this->fixture('search-page'), 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response($this->fixture('detail-ted-published'), 200),
        ]);
    }

    private function run_job(?int $limit = null): void
    {
        (new FetchBosaNoticesJob(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-11-20'), $limit))
            ->handle(app(BosaClient::class));
    }

    private function createTedOpportunity(string $processId): Opportunity
    {
        $ted = OpportunitySource::create(['namespace' => 'ted', 'name' => 'TED', 'is_enabled' => true]);

        return Opportunity::create([
            'opportunity_source_id' => $ted->id,
            'external_process_id' => $processId,
            'first_observed_at' => now(),
            'last_observed_at' => now(),
        ]);
    }

    private function detailRequests(): int
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/api/dos/publication-workspaces/'))->count();
    }

    public function test_it_ingests_all_three_publications_when_no_ted_opportunity_exists(): void
    {
        $this->fakeBosa();

        $this->run_job();

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
        $this->assertTrue(OpportunitySource::where('namespace', 'bosa')->where('name', 'BOSA e-Procurement (demo)')->exists());
        // The TED-referenced publication (dedupe) and the E4 award (winner) need
        // their detail; the competition without references needs none.
        $this->assertSame(2, $this->detailRequests());

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/dos/publication-workspaces/'.self::TED_WORKSPACE));
    }

    public function test_the_search_filters_use_the_dates_and_the_full_cpv_scope_without_a_client_side_cpv_filter(): void
    {
        $this->fakeBosa();

        $this->run_job();

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/sea/search/publications')
            && $request['publicationDateFrom'] === '2026-09-01'
            && $request['publicationDateTo'] === '2026-11-20'
            && $request['cpvCodes'] === TedCpvScope::CODES);

        // [0] carries 50232100/50511000: not all are in scope and it is still ingested.
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'IB230926_pub01')->exists());
    }

    public function test_a_publication_already_in_ted_is_skipped_and_the_others_are_ingested(): void
    {
        $this->createTedOpportunity('657097-2026');
        $this->fakeBosa();

        $this->run_job();

        $this->assertFalse(OpportunityNotice::where('external_notice_id', 'IB230926_pub01')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'PPP01P-2958/6414/2026-646_006')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'Beliris-5.8.1.11_pub01')->exists());
        $this->assertSame(2, OpportunityNotice::where('opportunity_source_id', OpportunitySource::where('namespace', 'bosa')->value('id'))->count());
        // The skipped TED duplicate plus the E4 award's winner detail.
        $this->assertSame(2, $this->detailRequests());
    }

    public function test_a_matching_process_id_in_a_non_ted_source_does_not_cause_a_skip(): void
    {
        $other = OpportunitySource::create(['namespace' => 'nrw', 'name' => 'NRW', 'is_enabled' => true]);
        Opportunity::create([
            'opportunity_source_id' => $other->id,
            'external_process_id' => '657097-2026',
            'first_observed_at' => now(),
            'last_observed_at' => now(),
        ]);
        $this->fakeBosa();

        $this->run_job();

        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'IB230926_pub01')->exists());
    }

    public function test_a_non_matching_ted_opportunity_does_not_cause_a_skip(): void
    {
        $this->createTedOpportunity('999999-2026');
        $this->fakeBosa();

        $this->run_job();

        $this->assertSame(3, OpportunityNotice::count());
    }

    public function test_the_ted_reference_list_is_never_compared_directly(): void
    {
        // The BOSA reference "IB230926_pub01" is not a TED number: a TED
        // opportunity that happens to carry it as process id must not skip.
        $this->createTedOpportunity('IB230926_pub01');
        $this->fakeBosa();

        $this->run_job();

        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'IB230926_pub01')->exists());
    }

    public function test_running_twice_creates_no_new_rows(): void
    {
        $this->fakeBosa();

        $this->run_job();
        $this->run_job();

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
        $this->assertSame(3, OpportunitySource::where('namespace', 'bosa')->first()->opportunities()->count());
    }

    public function test_a_malformed_record_does_not_lose_the_batch_and_is_logged(): void
    {
        $search = $this->fixture('search-page');
        unset($search['publications'][1]['publicationWorkspaceId']);
        $this->fakeBosa($search);
        Log::spy();

        $this->run_job();

        $this->assertSame(2, OpportunityNotice::count());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'IB230926_pub01')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'Beliris-5.8.1.11_pub01')->exists());

        Log::shouldHaveReceived('warning')->once();
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context === [
            'fetched' => 3, 'ingested' => 2, 'skipped_ted_duplicate' => 0, 'failed' => 1,
        ])->once();
    }

    public function test_a_publication_with_no_cpv_in_the_ted_scope_is_still_ingested(): void
    {
        $search = $this->fixture('search-page');
        $search['publications'][2]['cpvMainCode'] = ['code' => '45200000-9', 'descriptions' => []];
        $search['publications'][2]['cpvAdditionalCodes'] = [];
        $this->assertNotContains('45200000', array_map(static fn (string $code): string => substr($code, 0, 8), TedCpvScope::CODES));
        $this->fakeBosa($search);

        $this->run_job();

        $notice = OpportunityNotice::where('external_notice_id', 'Beliris-5.8.1.11_pub01')->first();
        $this->assertNotNull($notice);
        $this->assertSame(3, OpportunityNotice::count());
    }

    public function test_a_failing_detail_logs_only_safe_fields(): void
    {
        Http::fake([
            'www.publicprocurement.be/env.config.js' => Http::response(file_get_contents(self::FIXTURES.'/env.config.js'), 200),
            'www.publicprocurement.be/auth/*' => Http::response($this->fixture('token'), 200),
            'www.publicprocurement.be/api/sea/search/publications' => Http::response($this->fixture('search-page'), 200),
            // The E4 award's winner detail succeeds so only the TED-referenced one fails.
            'www.publicprocurement.be/api/dos/publication-workspaces/e27193a2-b24e-426c-83df-2712cc328da9' => Http::response($this->fixture('detail-award-e4'), 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response('{"echo":"fixture-not-a-real-secret"}', 500),
        ]);
        Log::spy();

        $this->run_job();

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            $this->assertStringNotContainsString('fixture-not-a-real-secret', json_encode([$message, $context]));
            $this->assertSame(RuntimeException::class, $context['exception']);
            $this->assertArrayNotHasKey('message', $context);
            $this->assertSame(self::TED_WORKSPACE, $context['publicationWorkspaceId']);

            return true;
        })->once();
    }

    public function test_an_auth_failure_surfaces_only_the_sanitized_message_and_releases_the_lock(): void
    {
        Http::fake([
            'www.publicprocurement.be/env.config.js' => Http::response(file_get_contents(self::FIXTURES.'/env.config.js'), 200),
            'www.publicprocurement.be/auth/*' => Http::response('{"echo":"fixture-not-a-real-secret"}', 401),
        ]);

        try {
            $this->run_job();
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('BOSA token request failed with HTTP 401.', $exception->getMessage());
            $this->assertStringNotContainsString('fixture-not-a-real-secret', (string) $exception);
        }

        $lock = Cache::lock('opportunities:bosa-fetch', 10);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_a_held_lock_means_no_request_is_made(): void
    {
        $this->fakeBosa();
        $lock = Cache::lock('opportunities:bosa-fetch', 60);
        $this->assertTrue($lock->get());
        Log::spy();

        $this->run_job();

        Http::assertNothingSent();
        $this->assertSame(0, OpportunityNotice::count());
        Log::shouldHaveReceived('warning')->once();
        $lock->release();
    }

    public function test_the_lock_is_released_after_a_normal_run(): void
    {
        $this->fakeBosa();

        $this->run_job();

        $lock = Cache::lock('opportunities:bosa-fetch', 10);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_the_summary_counts_a_ted_duplicate(): void
    {
        $this->createTedOpportunity('657097-2026');
        $this->fakeBosa();
        Log::spy();

        $this->run_job();

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context === [
            'fetched' => 3, 'ingested' => 2, 'skipped_ted_duplicate' => 1, 'failed' => 0,
        ])->once();
    }

    public function test_the_limit_caps_the_publications_fetched(): void
    {
        $this->fakeBosa();

        $this->run_job(1);

        $this->assertSame(1, OpportunityNotice::count());
    }

    private const E4_WORKSPACE = 'e27193a2-b24e-426c-83df-2712cc328da9';

    private const COMPETITION_WORKSPACE = 'a7978cee-372c-46ed-8562-5fa3ac31a227';

    /**
     * @param  array<string, mixed>  $e4Detail
     */
    private function fakeBosaWithAwardDetail(array $e4Detail, ?array $search = null): void
    {
        Http::fake([
            'www.publicprocurement.be/env.config.js' => Http::response(file_get_contents(self::FIXTURES.'/env.config.js'), 200),
            'www.publicprocurement.be/auth/*' => Http::response($this->fixture('token'), 200),
            'www.publicprocurement.be/api/sea/search/publications' => Http::response($search ?? $this->fixture('search-page'), 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/'.self::E4_WORKSPACE => Http::response($e4Detail, 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response($this->fixture('detail-ted-published'), 200),
        ]);
    }

    private function e4Notice(): OpportunityNotice
    {
        return OpportunityNotice::where('external_notice_id', 'PPP01P-2958/6414/2026-646_006')->firstOrFail();
    }

    public function test_the_award_winner_is_read_from_the_detail_xml_at_creation(): void
    {
        $this->fakeBosaWithAwardDetail($this->fixture('detail-award-e4'));

        $this->run_job();

        $notice = $this->e4Notice();
        $this->assertSame('APK INFRA GROUP WEST', $notice->winner_name);
        $this->assertSame('BE 0427121088', $notice->winner_identifier);
        // Competitions never carry a winner.
        $this->assertNull(OpportunityNotice::where('external_notice_id', 'Beliris-5.8.1.11_pub01')->value('winner_name'));
    }

    public function test_no_contact_person_email_or_phone_is_stored_anywhere_on_the_notice(): void
    {
        $this->fakeBosaWithAwardDetail($this->fixture('detail-award-e4'));

        $this->run_job();

        $stored = json_encode(DB::table('opportunities_notices')->get()->all()).json_encode(DB::table('opportunities_buyers')->get()->all());
        $this->assertStringNotContainsString('contact-4@example.invalid', $stored);
        $this->assertStringNotContainsString('@example.invalid', $stored);
        $this->assertStringNotContainsString('+32 000 00 00 04', $stored);
        $this->assertStringNotContainsString('Redacted Contact', $stored);
        $this->assertStringNotContainsString('Wissenstraat', $stored);
    }

    public function test_a_competition_publication_makes_no_winner_detail_call(): void
    {
        $search = $this->fixture('search-page');
        $search['publications'] = [$search['publications'][2]];
        $this->fakeBosaWithAwardDetail($this->fixture('detail-award-e4'), $search);

        $this->run_job();

        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame(0, $this->detailRequests());
    }

    public function test_an_award_that_is_also_ted_referenced_fetches_its_detail_exactly_once(): void
    {
        $search = $this->fixture('search-page');
        $search['publications'] = [$search['publications'][1]];
        $search['publications'][0]['publicationReferenceNumbersTED'] = ['PPP01P-2958/6414/2026-646_006'];
        $this->fakeBosaWithAwardDetail($this->fixture('detail-award-e4'), $search);

        $this->run_job();

        $this->assertSame(1, $this->detailRequests());
        $this->assertSame('APK INFRA GROUP WEST', $this->e4Notice()->winner_name);
    }

    public function test_the_latest_version_xml_is_the_one_read(): void
    {
        $detail = $this->fixture('detail-award-e4');
        $old = $detail['versions'][0];
        $old['version'] = 1;
        $old['notice']['xmlContent'] = str_replace('APK INFRA GROUP WEST', 'OLD VERSION NV', $old['notice']['xmlContent']);
        $detail['versions'] = [$detail['versions'][0], $old];
        $this->fakeBosaWithAwardDetail($detail);

        $this->run_job();

        $this->assertSame('APK INFRA GROUP WEST', $this->e4Notice()->winner_name);
    }

    public static function unusableAwardDetails(): array
    {
        return [
            'garbled xml' => [static fn (array $d): array => array_replace_recursive($d, ['versions' => [0 => ['notice' => ['xmlContent' => '<broken><xml']]]])],
            'empty xml' => [static fn (array $d): array => array_replace_recursive($d, ['versions' => [0 => ['notice' => ['xmlContent' => '']]]])],
            'xml without a winner' => [static fn (array $d): array => array_replace_recursive($d, ['versions' => [0 => ['notice' => ['xmlContent' => '<a/>']]]])],
            'null xml' => [static fn (array $d): array => array_replace_recursive($d, ['versions' => [0 => ['notice' => ['xmlContent' => null]]]])],
            'no xml key' => [static function (array $d): array {
                unset($d['versions'][0]['notice']['xmlContent']);

                return $d;
            }],
            'no versions' => [static fn (array $d): array => [...$d, 'versions' => []]],
        ];
    }

    #[DataProvider('unusableAwardDetails')]
    public function test_a_missing_or_garbled_xml_still_creates_the_notice_with_null_winner_fields(\Closure $mutate): void
    {
        $this->fakeBosaWithAwardDetail($mutate($this->fixture('detail-award-e4')));
        Log::spy();

        $this->run_job();

        $notice = $this->e4Notice();
        $this->assertNull($notice->winner_name);
        $this->assertNull($notice->winner_identifier);
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context === [
            'fetched' => 3, 'ingested' => 3, 'skipped_ted_duplicate' => 0, 'failed' => 0,
        ])->once();
    }

    public function test_a_failing_winner_detail_still_creates_the_notice_and_logs_only_safe_fields(): void
    {
        Http::fake([
            'www.publicprocurement.be/env.config.js' => Http::response(file_get_contents(self::FIXTURES.'/env.config.js'), 200),
            'www.publicprocurement.be/auth/*' => Http::response($this->fixture('token'), 200),
            'www.publicprocurement.be/api/sea/search/publications' => Http::response($this->fixture('search-page'), 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/'.self::E4_WORKSPACE => Http::response('{"echo":"fixture-not-a-real-secret"}', 500),
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response($this->fixture('detail-ted-published'), 200),
        ]);
        Log::spy();

        $this->run_job();

        $this->assertNull($this->e4Notice()->winner_name);
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            $this->assertStringNotContainsString('fixture-not-a-real-secret', json_encode([$message, $context]));
            $this->assertSame(self::E4_WORKSPACE, $context['publicationWorkspaceId']);

            return true;
        })->once();
    }

    public function test_a_mapper_failure_logs_neither_the_exception_message_nor_its_text(): void
    {
        $this->fakeBosa();
        Log::spy();
        Opportunity::creating(static function (): void {
            throw new RuntimeException('secret-token-xyz');
        });

        $this->run_job();

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            $this->assertStringNotContainsString('secret-token-xyz', json_encode([$message, $context]));
            $this->assertArrayNotHasKey('message', $context);
            $this->assertSame(RuntimeException::class, $context['exception']);
            $this->assertArrayHasKey('publicationWorkspaceId', $context);

            return true;
        })->atLeast()->once();
    }

    public function test_a_winner_detail_failure_logs_neither_the_exception_message_nor_its_text(): void
    {
        Http::fake([
            'www.publicprocurement.be/env.config.js' => Http::response(file_get_contents(self::FIXTURES.'/env.config.js'), 200),
            'www.publicprocurement.be/auth/*' => Http::response($this->fixture('token'), 200),
            'www.publicprocurement.be/api/sea/search/publications' => Http::response($this->fixture('search-page'), 200),
            'www.publicprocurement.be/api/dos/publication-workspaces/'.self::E4_WORKSPACE => static fn () => throw new RuntimeException('secret-token-xyz'),
            'www.publicprocurement.be/api/dos/publication-workspaces/*' => Http::response($this->fixture('detail-ted-published'), 200),
        ]);
        Log::spy();

        $this->run_job();

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            $this->assertStringNotContainsString('secret-token-xyz', json_encode([$message, $context]));
            $this->assertArrayNotHasKey('message', $context);
            $this->assertSame(self::E4_WORKSPACE, $context['publicationWorkspaceId']);

            return true;
        })->once();
    }

    public function test_the_lock_ttl_covers_a_full_backfill_and_is_the_one_used(): void
    {
        $this->assertSame(6 * 3600, FetchBosaNoticesJob::LOCK_TTL_SECONDS);

        $this->fakeBosa();
        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('get')->once()->andReturn(true);
        $lock->shouldReceive('release')->once();
        Cache::shouldReceive('lock')->with('opportunities:bosa-fetch', 6 * 3600)->once()->andReturn($lock);

        $this->run_job();
    }

    public function test_winner_detail_calls_go_through_the_one_second_throttle(): void
    {
        // The client measures elapsed time with the real clock while Sleep is
        // faked, so on a slow run (the first test of a process) more than a
        // second really passes between requests and no wait is needed: the
        // count depended on machine speed (CLA-753 found it failing alone and
        // passing with its class). Frozen time makes every gap 0 ms.
        $this->freezeTime();
        $this->fakeBosaWithAwardDetail($this->fixture('detail-award-e4'));

        $this->run_job();

        // Baseline without winner details is 3 waits (BosaClientTest pins the
        // 1 s floor itself); the E4 winner detail adds exactly one more, so it
        // is paced like every other request.
        Sleep::assertSlept(fn ($duration): bool => $duration->totalMilliseconds >= 900, 4);
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'FetchBosaNoticesJob')
                || str_contains((string) $event->command, 'bosa'));

        $this->assertCount(0, $events);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('FetchBosaNoticesJob', $providerContents);
        $this->assertStringNotContainsString('::dispatch', $providerContents);
    }
}
