<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Opportunities\Database\Seeders\OpportunityScoringParameterSeeder;
use Modules\Opportunities\Jobs\EvaluateOpportunityJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Scoring\OpportunityEvaluator;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 4 — EvaluateOpportunityJob evaluates the latest observed
 * notice revision of one opportunity end to end against fixtures. It is
 * dispatchable but provably not wired into any automatic trigger.
 */
class EvaluateOpportunityJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new OpportunityScoringParameterSeeder)->run();

        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });

        Http::fake([
            '*aiplatform.googleapis.com*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'site_type' => ['value' => 'other', 'evidence' => null],
                    'brands' => [],
                    'mandatory_requirements' => [],
                    'services' => [],
                ])]]]]],
            ], 200),
        ]);
    }

    public function test_dispatching_the_job_evaluates_the_latest_notice(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'observed_at' => now()->subDay(),
        ]);
        $latest = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'external_notice_id' => 'notice-latest',
            'observed_at' => now(),
        ]);

        (new EvaluateOpportunityJob($opportunity->id))->handle(app(OpportunityEvaluator::class));

        $this->assertSame(1, OpportunityEvaluation::count());
        $this->assertSame($latest->id, OpportunityEvaluation::first()->opportunity_notice_id);
    }

    public function test_an_opportunity_without_any_notice_is_skipped_without_error(): void
    {
        $opportunity = Opportunity::factory()->create();

        (new EvaluateOpportunityJob($opportunity->id))->handle(app(OpportunityEvaluator::class));

        $this->assertSame(0, OpportunityEvaluation::count());
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'EvaluateOpportunityJob'));

        $this->assertCount(0, $events);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('EvaluateOpportunityJob', $providerContents);
    }
}
