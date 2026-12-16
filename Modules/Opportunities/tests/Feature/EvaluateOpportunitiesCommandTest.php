<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Jobs\EvaluateOpportunityJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Scoring\OpportunityEvaluator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-727 (T3) — `opportunities:evaluate` is the only trigger that evaluates
 * opportunities. It is manual, bounded by a mandatory --limit (each evaluation
 * is a Gemini call) and refuses to run unless Gemini points at an EU Vertex AI
 * region (CLAUDE.md rule 16). No real Gemini call is made: jobs are faked, or
 * the evaluator is replaced.
 */
class EvaluateOpportunitiesCommandTest extends TestCase
{
    use RefreshDatabase;

    private const EU_URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/gemini-2.5-flash:generateContent';

    private const US_URL = 'https://us-central1-aiplatform.googleapis.com/v1/projects/p/locations/us-central1/publishers/google/models/gemini-2.5-flash:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.url' => self::EU_URL]);
    }

    private function source(string $namespace): OpportunitySource
    {
        return OpportunitySource::factory()->create(['namespace' => $namespace]);
    }

    private function opportunityWithNotice(OpportunitySource $source): Opportunity
    {
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create();

        return $opportunity;
    }

    private function evaluate(OpportunityNotice $notice): void
    {
        OpportunityEvaluation::create([
            'opportunity_id' => $notice->opportunity_id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v1',
            'parameters_snapshot' => [],
            'input_hash' => hash('sha256', uniqid('', true)),
            'tier' => EvaluationTier::Incomplete,
            'hard_filter' => [],
            'axes' => [],
            'flags' => [],
            'profitability_status' => ProfitabilityStatus::UnknownNeedsReview,
            'ai_status' => ExtractionStatus::Unavailable,
            'evaluated_at' => now(),
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function dispatchedOpportunityIds(): array
    {
        $ids = Bus::dispatchedSync(EvaluateOpportunityJob::class)
            ->map(static function (EvaluateOpportunityJob $job): int {
                $property = new ReflectionProperty($job, 'opportunityId');

                return $property->getValue($job);
            })
            ->all();

        return array_values($ids);
    }

    public function test_it_dispatches_one_job_per_opportunity_of_the_source_newest_first_honouring_the_limit(): void
    {
        Bus::fake();
        $bosa = $this->source('bosa');
        $first = $this->opportunityWithNotice($bosa);
        $second = $this->opportunityWithNotice($bosa);
        $third = $this->opportunityWithNotice($bosa);

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 2])
            ->expectsOutputToContain('evaluated: 2, skipped: 0, expired: 0, failed: 0')
            ->assertSuccessful();

        $this->assertSame([$third->id, $second->id], $this->dispatchedOpportunityIds());
        $this->assertNotContains($first->id, $this->dispatchedOpportunityIds());
    }

    public function test_other_sources_are_not_touched(): void
    {
        Bus::fake();
        $bosa = $this->source('bosa');
        $ted = $this->source('ted');
        $mine = $this->opportunityWithNotice($bosa);
        $this->opportunityWithNotice($ted);

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 50])->assertSuccessful();

        $this->assertSame([$mine->id], $this->dispatchedOpportunityIds());
    }

    public function test_an_unknown_source_fails_and_dispatches_nothing(): void
    {
        Bus::fake();
        $this->opportunityWithNotice($this->source('bosa'));

        $this->artisan('opportunities:evaluate', ['--source' => 'nope', '--limit' => 5])
            ->expectsOutputToContain('Unknown source [nope]')
            ->assertFailed();

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }

    public function test_a_missing_source_fails_and_dispatches_nothing(): void
    {
        Bus::fake();
        $this->opportunityWithNotice($this->source('bosa'));

        $this->artisan('opportunities:evaluate', ['--limit' => 5])
            ->expectsOutputToContain('Option --source is required')
            ->assertFailed();

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }

    #[DataProvider('invalidLimits')]
    public function test_a_missing_zero_or_oversized_limit_fails_and_dispatches_nothing(array $options, string $message): void
    {
        Bus::fake();
        $this->opportunityWithNotice($this->source('bosa'));

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', ...$options])
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }

    public static function invalidLimits(): array
    {
        return [
            'missing' => [[], 'Option --limit is required'],
            'zero' => [['--limit' => '0'], 'Option --limit must be a positive integer between 1 and 500'],
            'negative' => [['--limit' => '-3'], 'Option --limit must be a positive integer between 1 and 500'],
            'not a number' => [['--limit' => 'abc'], 'Option --limit must be a positive integer between 1 and 500'],
            'oversized' => [['--limit' => '501'], 'Option --limit must be a positive integer between 1 and 500'],
        ];
    }

    public function test_the_maximum_limit_is_accepted(): void
    {
        Bus::fake();
        $this->opportunityWithNotice($this->source('bosa'));

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 500])->assertSuccessful();

        $this->assertCount(1, $this->dispatchedOpportunityIds());
    }

    public function test_it_refuses_a_non_eu_gemini_endpoint_and_dispatches_nothing(): void
    {
        Bus::fake();
        config(['services.gemini.url' => self::US_URL]);
        $this->opportunityWithNotice($this->source('bosa'));

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5])
            ->expectsOutputToContain('europe-west1-aiplatform.googleapis.com')
            ->assertFailed();

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }

    public function test_it_refuses_a_missing_or_foreign_gemini_endpoint(): void
    {
        Bus::fake();
        $this->opportunityWithNotice($this->source('bosa'));

        foreach ([null, '', 'https://generativelanguage.googleapis.com/v1/models/x', 'https://evil.example/europe-west1-aiplatform.googleapis.com'] as $url) {
            config(['services.gemini.url' => $url]);

            $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5])->assertFailed();
        }

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }

    public function test_it_refuses_every_endpoint_that_is_not_exactly_the_europe_west1_https_host(): void
    {
        Bus::fake();
        $this->opportunityWithNotice($this->source('bosa'));
        $path = '/v1/projects/p/locations/europe-west1/publishers/google/models/gemini-2.5-flash:generateContent';

        foreach ([
            'https://europe-west2-aiplatform.googleapis.com'.$path,
            'https://europe-west6-aiplatform.googleapis.com'.$path,
            'https://europe-west12-aiplatform.googleapis.com'.$path,
            'http://europe-west1-aiplatform.googleapis.com'.$path,
            'https://user@europe-west1-aiplatform.googleapis.com'.$path,
            'https://user:pw@europe-west1-aiplatform.googleapis.com'.$path,
            'https://europe-west1-aiplatform.googleapis.com:8443'.$path,
            'https://europe-west1-aiplatform.googleapis.com.evil.example'.$path,
            'https://evil-europe-west1-aiplatform.googleapis.com'.$path,
        ] as $url) {
            config(['services.gemini.url' => $url]);

            $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5])->assertFailed();
        }

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }

    public function test_it_allows_europe_west1(): void
    {
        Bus::fake();
        $opportunity = $this->opportunityWithNotice($this->source('bosa'));

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5])->assertSuccessful();

        $this->assertSame([$opportunity->id], $this->dispatchedOpportunityIds());
    }

    public function test_only_pending_is_the_default_and_skips_already_evaluated_opportunities(): void
    {
        Bus::fake();
        $bosa = $this->source('bosa');
        $pending = $this->opportunityWithNotice($bosa);
        $done = $this->opportunityWithNotice($bosa);
        $this->evaluate($done->notices()->first());

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5])
            ->expectsOutputToContain('evaluated: 1, skipped: 1, expired: 0, failed: 0')
            ->assertSuccessful();

        $this->assertSame([$pending->id], $this->dispatchedOpportunityIds());
    }

    public function test_the_limit_counts_evaluations_not_skipped_opportunities(): void
    {
        Bus::fake();
        $bosa = $this->source('bosa');
        $oldPending = $this->opportunityWithNotice($bosa);
        $done = $this->opportunityWithNotice($bosa);
        $this->evaluate($done->notices()->first());

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 1, '--only-pending' => true])
            ->assertSuccessful();

        $this->assertSame([$oldPending->id], $this->dispatchedOpportunityIds());
    }

    public function test_a_newer_notice_without_evaluation_makes_the_opportunity_pending_again(): void
    {
        Bus::fake();
        $bosa = $this->source('bosa');
        $opportunity = $this->opportunityWithNotice($bosa);
        $this->evaluate($opportunity->notices()->first());
        OpportunityNotice::factory()->for($bosa, 'source')->for($opportunity)->create([
            'external_notice_id' => 'newer-revision',
            'observed_at' => now()->addDay(),
        ]);

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5])->assertSuccessful();

        $this->assertSame([$opportunity->id], $this->dispatchedOpportunityIds());
    }

    public function test_force_re_evaluates_already_evaluated_opportunities(): void
    {
        Bus::fake();
        $bosa = $this->source('bosa');
        $done = $this->opportunityWithNotice($bosa);
        $this->evaluate($done->notices()->first());

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5, '--force' => true])
            ->expectsOutputToContain('evaluated: 1, skipped: 0, expired: 0, failed: 0')
            ->assertSuccessful();

        $this->assertSame([$done->id], $this->dispatchedOpportunityIds());
    }

    public function test_an_opportunity_without_notices_is_skipped(): void
    {
        Bus::fake();
        $bosa = $this->source('bosa');
        Opportunity::factory()->for($bosa, 'source')->create();

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 5, '--force' => true])
            ->expectsOutputToContain('evaluated: 0, skipped: 1, expired: 0, failed: 0')
            ->assertSuccessful();

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }

    public function test_a_failing_job_does_not_stop_the_batch_and_is_reported_with_safe_fields_only(): void
    {
        $bosa = $this->source('bosa');
        $first = $this->opportunityWithNotice($bosa);
        $failing = $this->opportunityWithNotice($bosa);
        $last = $this->opportunityWithNotice($bosa);

        $seen = [];
        $failingNoticeId = $failing->notices()->first()->id;
        $evaluator = $this->mock(OpportunityEvaluator::class);
        $evaluator->shouldReceive('evaluate')->andReturnUsing(
            function (OpportunityNotice $notice) use (&$seen, $failingNoticeId) {
                $seen[] = $notice->opportunity_id;

                if ($notice->id === $failingNoticeId) {
                    throw new RuntimeException('secret-token-abc leaked in message');
                }

                return new OpportunityEvaluation;
            }
        );

        Log::spy();

        $this->artisan('opportunities:evaluate', ['--source' => 'bosa', '--limit' => 10])
            ->expectsOutputToContain('evaluated: 2, skipped: 0, expired: 0, failed: 1')
            ->assertFailed();

        $this->assertSame([$last->id, $failing->id, $first->id], $seen);
        Log::shouldHaveReceived('warning')->once()->withArgs(
            static fn (string $message, array $context): bool => $context === [
                'opportunity_id' => $failing->id,
                'exception' => RuntimeException::class,
            ] && ! str_contains($message, 'secret-token')
        );
    }

    /**
     * CLA-804 (S2) — frozen at 2026-12-08 23:30 UTC = 2026-12-09 00:30 in
     * Europe/Brussels, so "today" is 9 December in Brussels but still the 8th in UTC.
     */
    private function freezeBrusselsToday(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 23:30:00', 'UTC'));
    }

    private function opportunityWithDeadline(OpportunitySource $source, ?string $deadlineUtc): Opportunity
    {
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'submission_deadline_at' => $deadlineUtc,
        ]);

        return $opportunity;
    }

    public function test_expired_opportunities_are_skipped_and_do_not_consume_the_limit(): void
    {
        Bus::fake();
        $this->freezeBrusselsToday();
        $ted = $this->source('ted');
        $open1 = $this->opportunityWithDeadline($ted, '2026-12-20 10:00:00');
        $open2 = $this->opportunityWithDeadline($ted, '2026-12-25 10:00:00');
        $expired = [
            $this->opportunityWithDeadline($ted, '2026-12-01 10:00:00'),
            $this->opportunityWithDeadline($ted, '2026-12-05 10:00:00'),
            $this->opportunityWithDeadline($ted, '2026-12-08 12:00:00'), // 8 Dec in Brussels too: yesterday
        ];
        // Newest first: put the expired ones after the open ones so they are met first.
        $newest = $this->opportunityWithDeadline($ted, '2026-12-07 10:00:00');

        $this->artisan('opportunities:evaluate', ['--source' => 'ted', '--limit' => 2])
            ->expectsOutputToContain('Evaluation of [ted] finished — evaluated: 2, skipped: 0, expired: 4, failed: 0')
            ->assertSuccessful();

        $this->assertSame([$open2->id, $open1->id], $this->dispatchedOpportunityIds());
        $this->assertSame(0, OpportunityEvaluation::count());
        $this->assertSame(6, OpportunityNotice::count());
        $this->assertNotContains($newest->id, $this->dispatchedOpportunityIds());
        $this->assertCount(3, $expired);
    }

    public function test_null_deadline_and_deadline_today_in_brussels_are_evaluated(): void
    {
        Bus::fake();
        $this->freezeBrusselsToday();
        $ted = $this->source('ted');
        $nullDeadline = $this->opportunityWithDeadline($ted, null);
        // 00:10 UTC on the 9th = 01:10 Brussels on the 9th = today.
        $today = $this->opportunityWithDeadline($ted, '2026-12-09 00:10:00');
        $expired = $this->opportunityWithDeadline($ted, '2026-12-08 22:59:00'); // 23:59 on the 8th in Brussels

        $this->artisan('opportunities:evaluate', ['--source' => 'ted', '--limit' => 10])
            ->expectsOutputToContain('evaluated: 2, skipped: 0, expired: 1, failed: 0')
            ->assertSuccessful();

        $this->assertEqualsCanonicalizing([$nullDeadline->id, $today->id], $this->dispatchedOpportunityIds());
        $this->assertNotContains($expired->id, $this->dispatchedOpportunityIds());
    }

    public function test_expired_opportunities_make_no_gemini_call_and_leave_no_evaluation_or_usage_row(): void
    {
        $this->freezeBrusselsToday();
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });
        Http::fake();
        $ted = $this->source('ted');
        $this->opportunityWithDeadline($ted, '2026-11-01 10:00:00');
        $this->opportunityWithDeadline($ted, '2026-12-08 10:00:00');

        $this->artisan('opportunities:evaluate', ['--source' => 'ted', '--limit' => 5])
            ->expectsOutputToContain('evaluated: 0, skipped: 0, expired: 2, failed: 0')
            ->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, OpportunityEvaluation::count());
        $this->assertSame(0, AiUsageEvent::count());
        $this->assertSame(2, OpportunityNotice::count());
    }

    public function test_force_still_skips_expired_opportunities(): void
    {
        Bus::fake();
        $this->freezeBrusselsToday();
        $ted = $this->source('ted');
        $expired = $this->opportunityWithDeadline($ted, '2026-12-01 10:00:00');
        $this->evaluate($expired->notices()->first());
        $open = $this->opportunityWithDeadline($ted, '2026-12-20 10:00:00');
        $this->evaluate($open->notices()->first());

        $this->artisan('opportunities:evaluate', ['--source' => 'ted', '--limit' => 5, '--force' => true])
            ->expectsOutputToContain('Evaluation of [ted] finished — evaluated: 1, skipped: 0, expired: 1, failed: 0')
            ->assertSuccessful();

        $this->assertSame([$open->id], $this->dispatchedOpportunityIds());
        $this->assertSame(2, OpportunityEvaluation::count());
    }

    public function test_an_expired_and_already_evaluated_opportunity_counts_as_expired_not_skipped(): void
    {
        Bus::fake();
        $this->freezeBrusselsToday();
        $ted = $this->source('ted');
        $expired = $this->opportunityWithDeadline($ted, '2026-12-01 10:00:00');
        $this->evaluate($expired->notices()->first());
        $done = $this->opportunityWithDeadline($ted, '2026-12-20 10:00:00');
        $this->evaluate($done->notices()->first());

        $this->artisan('opportunities:evaluate', ['--source' => 'ted', '--limit' => 5, '--only-pending' => true])
            ->expectsOutputToContain('Evaluation of [ted] finished — evaluated: 0, skipped: 1, expired: 1, failed: 0')
            ->assertSuccessful();

        $this->assertSame([], $this->dispatchedOpportunityIds());
    }
}
