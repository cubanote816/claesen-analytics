<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Opportunities\Database\Seeders\OpportunityScoringParameterSeeder;
use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers\CostAssessmentsRelationManager;
use Modules\Opportunities\Models\CostAssessment;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Scoring\OpportunityEvaluator;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-585 (OPP-016) — the write surface the economic axis never had.
 * CLA-582 measured that no opportunity could leave `needs_review` because
 * nothing in the application could create a CostAssessment.
 */
class CostAssessmentsRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function opportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function completeLines(): array
    {
        return [
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '30000', 'currency' => 'EUR'],
            ['category' => 'transport', 'applicability' => 'applies', 'amount' => '2500', 'currency' => 'EUR'],
            ['category' => 'lodging', 'applicability' => 'not_applicable', 'note' => 'Crew commutes daily.'],
            ['category' => 'per_diem', 'applicability' => 'applies', 'amount' => '900', 'currency' => 'EUR'],
        ];
    }

    private function relationManager(Opportunity $opportunity): Testable
    {
        return Livewire::test(CostAssessmentsRelationManager::class, [
            'ownerRecord' => $opportunity,
            'pageClass' => ViewOpportunity::class,
        ]);
    }

    public function test_a_super_admin_can_record_a_cost_assessment(): void
    {
        $user = $this->userWithRole('super_admin');
        $this->actingAs($user);
        $opportunity = $this->opportunity();

        $this->relationManager($opportunity)
            ->callTableAction('create', data: [
                'lines' => $this->completeLines(),
                'rationale' => 'Based on the supplier quote of 2026-09-20.',
                'evidence_locator' => 'quote-2026-09-20.pdf',
            ])
            ->assertHasNoTableActionErrors();

        $assessment = CostAssessment::query()->where('opportunity_id', $opportunity->id)->sole();

        $this->assertCount(4, $assessment->lines);
        $this->assertSame('Based on the supplier quote of 2026-09-20.', $assessment->rationale);
        $this->assertSame($user->id, $assessment->actor_user_id);
        $this->assertSame($user->id, $assessment->actor_user_id_snapshot);
        $this->assertNotNull($assessment->assessed_at);
    }

    /**
     * The model forbids an amount on a not_applicable line, and the form
     * keeps hidden fields in the payload, so the relation manager has to
     * strip them before saving or every mixed assessment would be rejected.
     */
    public function test_a_not_applicable_line_is_saved_without_amount_or_currency(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $opportunity = $this->opportunity();

        $lines = $this->completeLines();
        $lines[2]['amount'] = '0';
        $lines[2]['currency'] = 'EUR';

        $this->relationManager($opportunity)
            ->callTableAction('create', data: ['lines' => $lines])
            ->assertHasNoTableActionErrors();

        $stored = CostAssessment::query()->where('opportunity_id', $opportunity->id)->sole();
        $lodging = collect($stored->lines)->firstWhere('category', 'lodging');

        $this->assertSame('not_applicable', $lodging['applicability']);
        $this->assertArrayNotHasKey('amount', $lodging);
        $this->assertArrayNotHasKey('currency', $lodging);
        $this->assertSame('Crew commutes daily.', $lodging['note']);
    }

    /**
     * The seam this ticket exists to close: an assessment authored through
     * the form must satisfy what EconomicAttractivenessScorer requires (all
     * four required categories, applies lines in the threshold currency), so
     * the economic axis stops reporting `cost_assessment_required` — the flag
     * that kept 12 of CLA-582's 39 real evaluations out of `Scored`.
     */
    public function test_an_assessment_authored_in_the_form_satisfies_the_economic_scorer(): void
    {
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
                    'site_type' => ['value' => 'other', 'evidence' => 'Street lighting renewal'],
                    'mandatory_requirements' => [],
                    'services' => [],
                ])]]]]],
            ], 200),
        ]);

        $this->actingAs($this->userWithRole('super_admin'));
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'title' => 'Street lighting renewal',
            'description' => 'Street lighting renewal for the municipality.',
            'value_amount' => '90000.0000',
            'value_currency' => 'EUR',
            'submission_deadline_at' => now()->addDays(60),
        ]);

        $before = app(OpportunityEvaluator::class)->evaluate($notice);
        $this->assertSame(ProfitabilityStatus::UnknownNeedsReview, $before->profitability_status);
        $this->assertTrue(
            collect($before->flags)->contains(fn ($f) => $f['code'] === 'cost_assessment_required'),
            'Without a cost assessment the economic axis must say so.'
        );

        $this->relationManager($opportunity)
            ->callTableAction('create', data: ['lines' => $this->completeLines()])
            ->assertHasNoTableActionErrors();

        $after = app(OpportunityEvaluator::class)->evaluate($notice->refresh());

        $this->assertNotSame(ProfitabilityStatus::UnknownNeedsReview, $after->profitability_status);
        $this->assertFalse(
            collect($after->flags)->contains(fn ($f) => $f['code'] === 'cost_assessment_required'),
            'The form-authored assessment must satisfy the scorer, not merely persist.'
        );
    }

    /**
     * Same roles as the surrounding OpportunityResource. admin matters on
     * its own because only super_admin is waved through by the global
     * Gate::before, so without an explicit canCreate() the action would be
     * invisible for admin while the relation itself showed.
     */
    public function test_an_admin_can_record_a_cost_assessment(): void
    {
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin);
        $opportunity = $this->opportunity();

        $this->assertTrue(
            CostAssessmentsRelationManager::canViewForRecord($opportunity, ViewOpportunity::class)
        );

        $this->relationManager($opportunity)
            ->callTableAction('create', data: ['lines' => $this->completeLines()])
            ->assertHasNoTableActionErrors();

        $assessment = CostAssessment::query()->where('opportunity_id', $opportunity->id)->sole();

        $this->assertSame($admin->id, $assessment->actor_user_id);
    }

    public function test_a_super_admin_can_see_the_relation(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        $this->assertTrue(
            CostAssessmentsRelationManager::canViewForRecord($this->opportunity(), ViewOpportunity::class)
        );
    }

    public function test_a_user_with_neither_role_cannot_see_the_relation(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));

        $this->assertFalse(
            CostAssessmentsRelationManager::canViewForRecord($this->opportunity(), ViewOpportunity::class)
        );
    }

    /**
     * Append-only, like the other history relations on this resource: a
     * correction is a new assessment, so the superseded figures stay
     * auditable.
     */
    public function test_the_relation_offers_no_edit_or_delete_action(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $opportunity = $this->opportunity();

        CostAssessment::create([
            'opportunity_id' => $opportunity->id,
            'lines' => $this->completeLines(),
            'actor_user_id_snapshot' => auth()->id(),
            'assessed_at' => now(),
        ]);

        $this->relationManager($opportunity)
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');
    }
}
