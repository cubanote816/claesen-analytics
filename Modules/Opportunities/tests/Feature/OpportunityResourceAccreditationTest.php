<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ListOpportunities;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use Modules\Opportunities\Models\NoticeAccreditation;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-750 T2 (S4) — Kansen shows the erkenning the latest notice requires, in
 * the list and on the record, with an explicit "none" state.
 */
class OpportunityResourceAccreditationTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    private function accredit(OpportunityNotice $notice, string $category, int $class): void
    {
        NoticeAccreditation::create([
            'opportunity_notice_id' => $notice->id,
            'category' => $category,
            'class' => $class,
            'observed_at' => now(),
        ]);
    }

    /**
     * @return array{0: Opportunity, 1: OpportunityNotice}
     */
    private function opportunity(): array
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create();

        return [$opportunity, $notice];
    }

    public function test_the_list_shows_the_required_erkenning_sorted_by_category(): void
    {
        app()->setLocale('nl');
        $this->actingAs($this->superAdmin());
        [, $notice] = $this->opportunity();
        $this->accredit($notice, 'P1', 3);
        $this->accredit($notice, 'D18', 1);

        Livewire::test(ListOpportunities::class)
            ->assertSee(__('opportunities::resource.opportunities.fields.required_accreditation'))
            ->assertSeeInOrder(['D18 · klasse 1', 'P1 · klasse 3'])
            ->assertDontSee(__('opportunities::resource.opportunities.no_accreditation'));
    }

    public function test_the_list_shows_an_explicit_placeholder_when_the_notice_has_none(): void
    {
        app()->setLocale('nl');
        $this->actingAs($this->superAdmin());
        $this->opportunity();

        Livewire::test(ListOpportunities::class)
            ->assertSee('Geen vereist of niet vermeld');
    }

    public function test_only_the_latest_notice_counts(): void
    {
        app()->setLocale('nl');
        $this->actingAs($this->superAdmin());
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $stale = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(['observed_at' => now()->subDays(10)]);
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->revision()->create(['observed_at' => now()]);
        $this->accredit($stale, 'P2', 7);

        Livewire::test(ListOpportunities::class)
            ->assertDontSee('P2 · klasse 7')
            ->assertSee('Geen vereist of niet vermeld');
    }

    public function test_the_view_page_shows_the_required_erkenning(): void
    {
        app()->setLocale('nl');
        $this->actingAs($this->superAdmin());
        [$opportunity, $notice] = $this->opportunity();
        $this->accredit($notice, 'P1', 3);

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->assertSee('Vereiste erkenning')
            ->assertSee('P1 · klasse 3');
    }

    public function test_the_view_page_shows_the_placeholder_when_none(): void
    {
        app()->setLocale('nl');
        $this->actingAs($this->superAdmin());
        [$opportunity] = $this->opportunity();

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->assertSee('Geen vereist of niet vermeld');
    }

    public function test_the_class_word_follows_the_language(): void
    {
        $this->actingAs($this->superAdmin());
        [, $notice] = $this->opportunity();
        $this->accredit($notice, 'P1', 3);

        foreach (['en' => 'P1 · class 3', 'fr' => 'P1 · classe 3', 'de' => 'P1 · Klasse 3'] as $locale => $expected) {
            app()->setLocale($locale);

            Livewire::test(ListOpportunities::class)->assertSee($expected);
        }
    }

    public function test_the_list_does_not_query_accreditations_per_row(): void
    {
        app()->setLocale('nl');
        $this->actingAs($this->superAdmin());
        foreach (range(1, 4) as $i) {
            [, $notice] = $this->opportunity();
            $this->accredit($notice, 'P1', $i);
        }

        \DB::enableQueryLog();
        Livewire::test(ListOpportunities::class)->assertSee('P1 · klasse 4');
        $queries = collect(\DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'opportunities_notice_accreditations'));
        \DB::disableQueryLog();

        $this->assertSame(1, $queries->count());
    }
}
