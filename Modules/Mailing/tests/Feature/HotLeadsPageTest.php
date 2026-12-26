<?php

declare(strict_types=1);

namespace Modules\Mailing\Tests\Feature;

use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Mailing\Filament\Pages\HotLeadsPage;
use Modules\Mailing\Models\EngagementScore;
use Modules\Prospects\Models\ContactLog;
use Modules\Prospects\Models\Prospect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CLA-713 (S7a-S7d): hot leads list for management. */
final class HotLeadsPageTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activity = CarbonImmutable::parse('2026-11-20 10:00:00');
        $this->travelTo($this->activity->addDays(2));
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function lead(float $score, ?CarbonImmutable $lastActivity = null, array $prospect = []): Prospect
    {
        $model = Prospect::factory()->create($prospect);
        EngagementScore::query()->create([
            'prospect_id' => $model->id,
            'score' => $score,
            'reasons' => ['1 human click', '2 active days'],
            'signals' => ['human_clicks' => 1],
            'rules_version' => '2026-11-29',
            'computed_at' => now(),
            'last_human_activity_at' => $lastActivity ?? $this->activity,
        ]);

        return $model;
    }

    private function contact(Prospect $prospect, CarbonImmutable $at): void
    {
        ContactLog::query()->create(['prospect_id' => $prospect->id, 'contacted_at' => $at, 'direction' => 'outbound', 'method' => 'phone']);
    }

    private function page()
    {
        return Livewire::actingAs($this->userWithRole('admin'))->test(HotLeadsPage::class);
    }

    private function scoreRow(Prospect $prospect): EngagementScore
    {
        return EngagementScore::query()->where('prospect_id', $prospect->id)->sole();
    }

    public function test_only_super_admin_and_admin_can_access(): void
    {
        foreach (['super_admin' => true, 'admin' => true, 'financial_manager' => false, 'viewer' => false, 'technician' => false] as $role => $allowed) {
            $this->actingAs($this->userWithRole($role));
            $this->assertSame($allowed, HotLeadsPage::canAccess(), "role {$role}");
        }

        Livewire::actingAs($this->userWithRole('viewer'))->test(HotLeadsPage::class)->assertForbidden();
    }

    public function test_leads_are_listed_by_score_with_their_reasons(): void
    {
        $low = $this->lead(4.5, prospect: ['name' => 'Low Club']);
        $high = $this->lead(13.8, prospect: ['name' => 'High Club']);

        $this->page()
            ->assertCanSeeTableRecords([$this->scoreRow($high), $this->scoreRow($low)], inOrder: true)
            ->assertSee('High Club')
            ->assertSee('1 human click');
    }

    public function test_a_contact_after_the_last_activity_hides_the_lead_and_new_activity_brings_it_back(): void
    {
        $contactedAfter = $this->lead(10, $this->activity);
        $this->contact($contactedAfter, $this->activity->addHour());

        $contactedBefore = $this->lead(9, $this->activity);
        $this->contact($contactedBefore, $this->activity->subDay());

        $this->page()
            ->assertCanNotSeeTableRecords([$this->scoreRow($contactedAfter)])
            ->assertCanSeeTableRecords([$this->scoreRow($contactedBefore)]);

        $this->scoreRow($contactedAfter)->update(['last_human_activity_at' => $this->activity->addDay()]);

        $this->page()->assertCanSeeTableRecords([$this->scoreRow($contactedAfter)]);
    }

    public function test_last_contact_is_shown(): void
    {
        $lead = $this->lead(10, $this->activity);
        $this->contact($lead, $this->activity->subDays(3));

        $this->page()->assertTableColumnStateSet('last_contacted_at', $this->activity->subDays(3)->toDateTimeString(), $this->scoreRow($lead));
    }

    public function test_minimum_score_filter(): void
    {
        $low = $this->lead(4);
        $high = $this->lead(12);

        $this->page()
            ->filterTable('min_score', ['min_score' => 10])
            ->assertCanSeeTableRecords([$this->scoreRow($high)])
            ->assertCanNotSeeTableRecords([$this->scoreRow($low)]);
    }

    public function test_marking_as_contacted_logs_the_contact_and_removes_the_lead(): void
    {
        $lead = $this->lead(10);
        $row = $this->scoreRow($lead);

        $this->page()
            ->callAction(TestAction::make('mark_contacted')->table($row), data: [
                'contacted_at' => now()->toDateTimeString(),
                'direction' => 'outbound',
                'method' => 'phone',
                'note' => 'Called the chairman',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertCanNotSeeTableRecords([$row]);

        $log = ContactLog::query()->where('prospect_id', $lead->id)->sole();
        $this->assertSame('Called the chairman', $log->note);
        $this->assertNotNull($log->user_id);
    }

    public function test_marking_as_contacted_rejects_a_future_date_and_stores_nothing(): void
    {
        $row = $this->scoreRow($this->lead(10));

        $this->page()
            ->callAction(TestAction::make('mark_contacted')->table($row), data: [
                'contacted_at' => now()->addDay()->toDateTimeString(),
                'direction' => 'outbound',
                'method' => 'phone',
            ])
            ->assertHasFormErrors(['contacted_at']);

        $this->assertSame(0, ContactLog::query()->count());
    }
}
