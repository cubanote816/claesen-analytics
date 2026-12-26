<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ListOpportunities;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 3 — the read-only table and infolist must display the
 * latest notice/evaluation (never a stale revision) and label AI-generated
 * evaluations per AI Act Art. 50.
 */
class OpportunityResourceDisplayTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    private function insertEvaluation(Opportunity $opportunity, OpportunityNotice $notice): void
    {
        DB::table('opportunities_evaluations')->insert([
            'opportunity_id' => $opportunity->id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v1',
            'parameters_snapshot' => json_encode([]),
            'input_hash' => hash('sha256', Str::random(16)),
            'tier' => 'needs_review',
            'hard_filter' => json_encode([]),
            'axes' => json_encode([]),
            'flags' => json_encode([]),
            'profitability_status' => 'unknown_needs_review',
            'ai_status' => 'succeeded',
            'evaluated_at' => now(),
            'created_at' => now(),
        ]);
    }

    private function opportunityWithFit(OpportunitySource $source, ?float $fit, ?int $deadlineInDays): Opportunity
    {
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'submission_deadline_at' => $deadlineInDays === null ? null : now()->addDays($deadlineInDays),
        ]);

        if ($fit !== null) {
            $this->insertEvaluation($opportunity, $notice);
            DB::table('opportunities_evaluations')->where('opportunity_id', $opportunity->id)->update(['fit_score' => $fit]);
        }

        return $opportunity;
    }

    public function test_the_list_is_ordered_by_fit_then_earliest_deadline_with_unscored_last(): void
    {
        // CLA-747: the review workspace had no order at all, so a calibrated
        // fit was invisible. Created out of order on purpose.
        $this->actingAs($this->superAdmin());
        $source = OpportunitySource::factory()->create();
        $highLate = $this->opportunityWithFit($source, 80.0, 30);
        $unscored = $this->opportunityWithFit($source, null, 1);
        $low = $this->opportunityWithFit($source, 50.0, 2);
        $highEarly = $this->opportunityWithFit($source, 80.0, 5);

        Livewire::test(ListOpportunities::class)
            ->assertCanSeeTableRecords([$highEarly, $highLate, $low, $unscored], inOrder: true);
    }

    public function test_the_list_shows_the_latest_notice_title_not_a_stale_one(): void
    {
        $this->actingAs($this->superAdmin());
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'title' => 'Stale title inserted first',
            'observed_at' => now()->subDays(10),
        ]);
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->revision()->create([
            'title' => 'Fresh title inserted second',
            'observed_at' => now(),
        ]);

        Livewire::test(ListOpportunities::class)
            ->assertSee('Fresh title inserted second')
            ->assertDontSee('Stale title inserted first');
    }

    public function test_the_view_page_lists_every_cpv_code_of_the_notice(): void
    {
        // Filament calls formatStateUsing once per item when the state is a
        // list, so a closure typed ?array crashed on any notice with CPV codes
        // (found on /opportunities/367 through the CLA-753 links; earlier tests
        // only used notices without codes).
        $this->actingAs($this->superAdmin());
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'cpv_codes' => ['45316110', '34928510'],
        ]);

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->assertOk()
            ->assertSee('45316110')
            ->assertSee('34928510');
    }

    public function test_the_view_page_shows_the_ai_disclosure_badge_when_evaluated(): void
    {
        $this->actingAs($this->superAdmin());
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create();
        $this->insertEvaluation($opportunity, $notice);

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->assertSee(__('opportunities::resource.opportunities.ai_disclosure'));
    }

    public function test_the_view_page_hides_the_evaluation_section_when_never_evaluated(): void
    {
        $this->actingAs($this->superAdmin());
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create();

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->assertDontSee(__('opportunities::resource.opportunities.ai_disclosure'));
    }
}
