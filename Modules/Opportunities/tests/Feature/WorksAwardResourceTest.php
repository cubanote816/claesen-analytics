<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Opportunities\Filament\Resources\WorksAwardResource;
use Modules\Opportunities\Filament\Resources\WorksAwards\Pages\ListWorksAwards;
use Modules\Opportunities\Filament\Resources\WorksAwards\Pages\ViewWorksAward;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\WorksAward;
use Modules\Prospects\Models\WorksLeadProject;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-623 (OPP-032) — the works awards are readable on their own screen.
 *
 * They exist to decide not to import 4,638 of them, and that decision is only
 * useful if the data can still be looked at. Separate from the lighting notices
 * on purpose: they are not tenders to bid on.
 */
class WorksAwardResourceTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function award(array $overrides = []): WorksAward
    {
        // A bare `OpportunityNotice::factory()` pairs ids a composite foreign key
        // rejects, so the source and the opportunity come first.
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'ted'],
            ['name' => 'TED (Tenders Electronic Daily)', 'is_enabled' => true],
        );
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $notice = OpportunityNotice::factory()
            ->for($source, 'source')
            ->for($opportunity)
            ->create(array_merge([
                'external_notice_id' => '417413-2026',
                'title' => 'Neubau einer Grundschule — Rohbauarbeiten',
                'winner_name' => 'VORNDRAN Metallbau GmbH & Co. KG',
                'winner_identifier' => 'DE815357197',
                'country_code' => 'DE',
                'value_amount' => '125298348.0000',
                'value_currency' => 'EUR',
                'cpv_codes' => ['45210000', '71220000'],
                'published_at' => '2026-09-01 00:00:00',
            ], $overrides));

        return WorksAward::create([
            'opportunity_notice_id' => $notice->id,
            'observed_at' => now(),
        ]);
    }

    public function test_the_surface_is_read_only(): void
    {
        // Same criterion as OpportunityResource (CLA-418) and the lead list
        // (CLA-613): a works award is a snapshot of something TED published.
        $this->assertFalse(WorksAwardResource::canCreate());
        $this->assertFalse(WorksAwardResource::canEdit(new WorksAward));
        $this->assertFalse(WorksAwardResource::canDelete(new WorksAward));
        $this->assertFalse(WorksAwardResource::canDeleteAny());
    }

    public function test_the_list_shows_the_award_with_its_winner(): void
    {
        $award = $this->award();

        Livewire::actingAs($this->superAdmin())
            ->test(ListWorksAwards::class)
            ->assertCanSeeTableRecords([$award])
            ->assertSee('417413-2026')
            ->assertSee('VORNDRAN Metallbau');
    }

    public function test_an_award_without_a_winner_says_so_instead_of_looking_empty(): void
    {
        // ~8% of award notices publish no winner. That is a fact about TED, not
        // a hole in the data, and the screen should not imply otherwise.
        $award = $this->award(['winner_name' => null]);

        Livewire::actingAs($this->superAdmin())
            ->test(ListWorksAwards::class)
            ->assertCanSeeTableRecords([$award])
            ->assertSee(__('opportunities::resource.works_award.no_winner'));
    }

    public function test_an_award_can_be_opened(): void
    {
        $award = $this->award();

        Livewire::actingAs($this->superAdmin())
            ->test(ViewWorksAward::class, ['record' => $award->getKey()])
            ->assertSee('417413-2026')
            ->assertSee('DE815357197');
    }

    public function test_the_country_filter_narrows_the_list(): void
    {
        $german = $this->award(['external_notice_id' => '111111-2026', 'country_code' => 'DE']);
        $dutch = $this->award(['external_notice_id' => '222222-2026', 'country_code' => 'NL']);

        Livewire::actingAs($this->superAdmin())
            ->test(ListWorksAwards::class)
            ->filterTable('country', ['country' => 'NL'])
            ->assertCanSeeTableRecords([$dutch])
            ->assertCanNotSeeTableRecords([$german]);
    }

    public function test_the_month_filter_narrows_by_publication_month(): void
    {
        $july = $this->award(['external_notice_id' => '111111-2026', 'published_at' => '2026-07-15 00:00:00']);
        $august = $this->award(['external_notice_id' => '222222-2026', 'published_at' => '2026-08-15 00:00:00']);

        Livewire::actingAs($this->superAdmin())
            ->test(ListWorksAwards::class)
            ->filterTable('month', ['month' => '2026-08'])
            ->assertCanSeeTableRecords([$august])
            ->assertCanNotSeeTableRecords([$july]);
    }

    public function test_the_winner_filter_separates_the_awards_that_published_one(): void
    {
        $with = $this->award(['external_notice_id' => '111111-2026']);
        $without = $this->award(['external_notice_id' => '222222-2026', 'winner_name' => null]);

        Livewire::actingAs($this->superAdmin())
            ->test(ListWorksAwards::class)
            ->filterTable('winner', ['winner' => 'no'])
            ->assertCanSeeTableRecords([$without])
            ->assertCanNotSeeTableRecords([$with]);
    }

    public function test_the_imported_filter_answers_which_awards_became_leads(): void
    {
        // The question the user has just answered by hand, now answerable from
        // the screen: 4,638 of the 90 days never became leads, on purpose.
        $imported = $this->award(['external_notice_id' => '111111-2026']);
        $leftAlone = $this->award(['external_notice_id' => '222222-2026']);

        WorksLeadProject::factory()->create(['publication_number' => '111111-2026']);

        Livewire::actingAs($this->superAdmin())
            ->test(ListWorksAwards::class)
            ->filterTable('imported', ['imported' => 'yes'])
            ->assertCanSeeTableRecords([$imported])
            ->assertCanNotSeeTableRecords([$leftAlone]);
    }

    public function test_it_registers_exactly_two_routes(): void
    {
        $routes = collect(Route::getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'works-awards'))
            ->values();

        $this->assertCount(2, $routes, 'The awards screen grew a write route.');
        $this->assertStringContainsString('works-awards', $routes[0]->uri());
    }

    public function test_the_screen_is_marked_as_beta(): void
    {
        $this->assertSame('BETA', WorksAwardResource::getNavigationBadge());
        $this->assertSame('warning', WorksAwardResource::getNavigationBadgeColor());
        $this->assertNotSame(
            'opportunities::resource.beta_tooltip',
            WorksAwardResource::getNavigationBadgeTooltip(),
        );
    }
}
