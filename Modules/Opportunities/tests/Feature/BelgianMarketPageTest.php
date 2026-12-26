<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Filament\Pages\BelgianMarketPage;
use Modules\Opportunities\Filament\Resources\OpportunityResource;
use Modules\Opportunities\Models\NoticeAccreditation;
use Modules\Opportunities\Models\NoticeTedReference;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Support\TedNoticeUrl;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-753 T2 — the read-only management page "Belgische markt", fed by
 * BelgianMarketSnapshot. Same access as the rest of Opportunities.
 */
class BelgianMarketPageTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function bosaNotice(array $overrides = []): OpportunityNotice
    {
        $source = OpportunitySource::firstOrCreate(['namespace' => 'bosa'], ['name' => 'BOSA', 'is_enabled' => true]);
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        return OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(array_merge([
            'country_code' => 'BE',
            'cpv_codes' => ['34928510'],
            'published_at' => now()->startOfYear()->addMonths(5),
            'observed_at' => now()->subDay(),
        ], $overrides));
    }

    public function test_only_super_admins_and_admins_can_open_it(): void
    {
        foreach (['super_admin' => true, 'admin' => true, 'project_manager' => false, 'viewer' => false] as $role => $allowed) {
            $this->actingAs($this->userWithRole($role));
            $this->assertSame($allowed, BelgianMarketPage::canAccess(), $role);
        }
    }

    public function test_it_sits_with_the_other_opportunity_screens_and_is_marked_beta(): void
    {
        $this->assertSame(__('navigation.groups.growth_acquisition'), BelgianMarketPage::getNavigationGroup());
        $this->assertSame('BETA', BelgianMarketPage::getNavigationBadge());
        $this->assertSame('warning', BelgianMarketPage::getNavigationBadgeColor());
        $this->assertNotSame('opportunities::resource.beta_tooltip', BelgianMarketPage::getNavigationBadgeTooltip());
        $this->assertNotSame('opportunities::belgian_market.navigation_label', BelgianMarketPage::getNavigationLabel());
    }

    public function test_it_shows_the_wins_the_open_list_and_the_honesty_note(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $this->bosaNotice([
            'title' => 'SOV Wevelgem - Sportterreinen',
            'source_status' => '30',
            'normalized_status' => OpportunityStatus::Complete,
            'winner_identifier' => '0413.993.228',
            'winner_name' => 'Claesen BVBA',
        ]);
        $open = $this->bosaNotice([
            'title' => 'Standaard lichtmasten',
            'normalized_status' => OpportunityStatus::Active,
            'submission_deadline_at' => now()->addDays(10),
        ]);
        NoticeAccreditation::create(['opportunity_notice_id' => $open->id, 'category' => 'P1', 'class' => 3, 'observed_at' => now()]);
        DB::table('opportunities_evaluations')->insert([
            'opportunity_id' => $open->opportunity_id,
            'opportunity_notice_id' => $open->id,
            'scoring_version' => 'v2',
            'parameters_snapshot' => json_encode([]),
            'input_hash' => hash('sha256', Str::random(16)),
            'tier' => 'needs_review',
            'hard_filter' => json_encode([]),
            'axes' => json_encode(['technical_fit' => ['known' => true, 'points' => 85, 'basis' => [
                ['code' => 'cpv_in_scope', 'params' => ['in_scope' => true, 'tier' => 'core'], 'evidence' => null],
            ]]]),
            'flags' => json_encode([]),
            'fit_score' => 85.0,
            'profitability_status' => 'unknown_needs_review',
            'ai_status' => 'succeeded',
            'evaluated_at' => now(),
            'created_at' => now(),
        ]);

        Livewire::test(BelgianMarketPage::class)
            ->assertOk()
            ->assertSee('SOV Wevelgem - Sportterreinen')
            ->assertSee(__('opportunities::belgian_market.wins.only_on_bosa'))
            ->assertSee('Standaard lichtmasten')
            ->assertSee(__('opportunities::belgian_market.open.class', ['category' => 'P1', 'class' => 3]))
            ->assertSee(__('opportunities::belgian_market.honesty'))
            ->assertSee(__('opportunities::belgian_market.kpi.not_on_ted'))
            ->assertDontSee('×');
    }

    public function test_wins_and_open_tenders_link_to_their_sources_and_to_kansen(): void
    {
        // CLA-753 T4: nothing on the page could be opened.
        $this->actingAs($this->userWithRole('super_admin'));
        $win = $this->bosaNotice([
            'title' => 'SOV Dilbeek - Voetbalveld Brusselweg',
            'source_status' => '30',
            'normalized_status' => OpportunityStatus::Complete,
            'winner_identifier' => '0413993228',
            'winner_name' => 'Claesen NV',
            'evidence_locator' => 'https://www.publicprocurement.be/publication-workspaces/ddb06c3c-b81d-4936-8c39-0fb2c8fb7977/general',
        ]);
        NoticeTedReference::create(['opportunity_notice_id' => $win->id, 'publication_number' => '379893-2026', 'observed_at' => now()]);
        $open = $this->bosaNotice([
            'title' => 'Standaard lichtmasten',
            'normalized_status' => OpportunityStatus::Active,
            'submission_deadline_at' => now()->addDays(10),
            'evidence_locator' => 'https://www.publicprocurement.be/publication-workspaces/3c94f0e9-93d4-4a0d-9502-d02b62efabd1/general',
        ]);

        Livewire::test(BelgianMarketPage::class)
            ->assertOk()
            ->assertSeeHtml('href="https://www.publicprocurement.be/publication-workspaces/ddb06c3c-b81d-4936-8c39-0fb2c8fb7977/general"')
            ->assertSeeHtml('href="'.e(TedNoticeUrl::detail('379893-2026')).'"')
            ->assertSeeHtml('href="'.e(OpportunityResource::getUrl('view', ['record' => $open->opportunity_id])).'"')
            ->assertSeeHtml('href="https://www.publicprocurement.be/publication-workspaces/3c94f0e9-93d4-4a0d-9502-d02b62efabd1/general"');
    }

    public function test_the_visibility_card_states_its_conclusion_and_competitors_open_their_awards(): void
    {
        // CLA-753 T5: both cards showed numbers without a conclusion and
        // nothing could be opened.
        $this->actingAs($this->userWithRole('super_admin'));
        $this->bosaNotice([
            'title' => 'Ledverlichting voor 4 voetballocaties',
            'source_status' => 'E4',
            'normalized_status' => OpportunityStatus::Complete,
            'winner_identifier' => '0123456789',
            'winner_name' => 'APK Infra West NV',
            'evidence_locator' => 'https://www.publicprocurement.be/publication-workspaces/e27193a2-b24e-426c-83df-2712cc328da9/general',
        ]);

        Livewire::test(BelgianMarketPage::class)
            ->assertOk()
            ->assertSee(__('opportunities::belgian_market.visibility.headline', ['without' => 1, 'total' => 1, 'percent' => 100]))
            ->assertSee('APK Infra West NV')
            ->assertSee('Ledverlichting voor 4 voetballocaties')
            ->assertSeeHtml('href="https://www.publicprocurement.be/publication-workspaces/e27193a2-b24e-426c-83df-2712cc328da9/general"');
    }

    public function test_an_empty_database_shows_explicit_empty_states(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(BelgianMarketPage::class)
            ->assertOk()
            ->assertSee(__('opportunities::belgian_market.wins.empty'))
            ->assertSee(__('opportunities::belgian_market.open.empty'))
            ->assertSee(__('opportunities::belgian_market.competitors.empty'));
    }
}
