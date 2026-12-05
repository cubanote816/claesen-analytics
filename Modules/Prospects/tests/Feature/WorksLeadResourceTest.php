<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Prospects\Filament\Resources\WorksLeads\Pages\ListWorksLeads;
use Modules\Prospects\Filament\Resources\WorksLeads\Pages\ViewWorksLead;
use Modules\Prospects\Filament\Resources\WorksLeads\RelationManagers\ProjectsRelationManager;
use Modules\Prospects\Filament\Resources\WorksLeads\WorksLeadResource;
use Modules\Prospects\Models\Prospect;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadProject;
use Modules\Prospects\Models\WorksLeadPromotion;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-613 (OPP-023) — the surface exists so the separation is visible, and so
 * someone can actually read the call list. Read-only by design: promoting a
 * lead is a deliberate act that belongs to its own step.
 */
class WorksLeadResourceTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_the_surface_is_read_only(): void
    {
        $lead = WorksLead::factory()->create();

        $this->assertFalse(WorksLeadResource::canCreate());
        $this->assertFalse(WorksLeadResource::canEdit($lead));
        $this->assertFalse(WorksLeadResource::canDelete($lead));
        $this->assertFalse(WorksLeadResource::canDeleteAny());
    }

    public function test_the_list_shows_the_company_with_how_many_contracts_it_won(): void
    {
        $lead = WorksLead::factory()->create(['company_name' => 'VORNDRAN Metallbau GmbH & Co. KG']);
        WorksLeadProject::factory()->count(2)->create(['works_lead_id' => $lead->id]);

        Livewire::actingAs($this->superAdmin())
            ->test(ListWorksLeads::class)
            ->assertCanSeeTableRecords([$lead]);
    }

    public function test_the_contract_history_is_visible_on_the_lead(): void
    {
        $lead = WorksLead::factory()->create();
        $project = WorksLeadProject::factory()->create([
            'works_lead_id' => $lead->id,
            'publication_number' => '417413-2026',
            'title' => 'Neubau einer zweizügigen Grundschule',
        ]);

        Livewire::actingAs($this->superAdmin())
            ->test(ProjectsRelationManager::class, [
                'ownerRecord' => $lead,
                'pageClass' => ViewWorksLead::class,
            ])
            ->assertCanSeeTableRecords([$project]);
    }

    public function test_the_promote_action_disappears_once_the_lead_is_in_the_crm(): void
    {
        // The button is the only write on this surface, and it must not be
        // offered for a company that is already a prospect.
        $lead = WorksLead::factory()->create();

        Livewire::actingAs($this->superAdmin())
            ->test(ViewWorksLead::class, ['record' => $lead->getRouteKey()])
            ->assertActionVisible('promoteToProspect');

        $prospect = Prospect::factory()->create();
        WorksLeadPromotion::create([
            'works_lead_id' => $lead->id,
            'prospect_id' => $prospect->id,
            'publication_number' => '417336-2026',
            'xml_observed_at' => now(),
            'promoted_at' => now(),
        ]);

        Livewire::actingAs($this->superAdmin())
            ->test(ViewWorksLead::class, ['record' => $lead->fresh()->getRouteKey()])
            ->assertActionHidden('promoteToProspect');
    }

    public function test_the_navigation_badge_says_beta_and_the_tooltip_carries_the_count(): void
    {
        // The badge cannot say two things: BETA is the label, and the count the
        // badge used to carry is already at the foot of the list.
        WorksLead::factory()->count(2)->create();

        $this->assertSame('BETA', WorksLeadResource::getNavigationBadge());
        $this->assertSame('warning', WorksLeadResource::getNavigationBadgeColor());
        $this->assertStringContainsString('2', WorksLeadResource::getNavigationBadgeTooltip());
    }

    public function test_every_contract_offers_a_way_to_read_it(): void
    {
        $lead = WorksLead::factory()->create();
        $project = WorksLeadProject::factory()->create([
            'works_lead_id' => $lead->id,
            'publication_number' => '417413-2026',
        ]);

        Livewire::actingAs($this->superAdmin())
            ->test(ProjectsRelationManager::class, [
                'ownerRecord' => $lead,
                'pageClass' => ViewWorksLead::class,
            ])
            ->assertTableActionExists('viewContract', null, $project->getKey())
            ->assertSee('417413-2026');
    }

    public function test_the_contract_details_show_the_whole_title_and_the_cpv_codes(): void
    {
        // Real award titles are paragraphs (~450 characters) and the table
        // truncates them, so this view is the only place the contract can
        // actually be read. The marker sits at the very end on purpose: it only
        // survives if nothing truncates the title.
        app()->setLocale('nl');

        $title = str_repeat('Sehr langer Vertragstitel ', 20).'ENDE-DES-TITELS';

        $project = WorksLeadProject::factory()->create([
            'publication_number' => '417413-2026',
            'title' => $title,
            'buyer_name' => 'Stadt Erwitte',
            'value_amount' => '125298348.0000',
            'value_currency' => 'EUR',
            'cpv_codes' => ['45210000', '71220000'],
            'published_at' => '2026-02-27 00:00:00',
            'observed_at' => '2026-09-27 19:00:00',
        ]);

        $this->view('prospects::filament.resources.works-leads.contract', ['project' => $project])
            ->assertSee($title)
            ->assertSee('417413-2026')
            ->assertSee('Stadt Erwitte')
            ->assertSee('125.298.348,00 EUR')
            ->assertSee('45210000, 71220000')
            // CLA-618 (OPP-027) — the origin. The user's argument was trust:
            // a publication number nobody can look up is a claim, a link is
            // evidence. The URL shape was verified live against TED.
            ->assertSee('https://ted.europa.eu/nl/notice/-/detail/417413-2026')
            ->assertSee('Bekijk deze opdracht op TED');
    }

    public function test_a_lead_can_be_opened(): void
    {
        $lead = WorksLead::factory()->create(['company_name' => 'STRABAG AG']);

        Livewire::actingAs($this->superAdmin())
            ->test(ViewWorksLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee('STRABAG AG');
    }
}
