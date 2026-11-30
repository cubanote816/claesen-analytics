<?php

declare(strict_types=1);

namespace Modules\Mailing\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\TextGeneration\Drivers\FakeTextGenerationDriver;
use Modules\Mailing\Filament\Pages\HotLeadsPage;
use Modules\Mailing\Models\CampaignMessage;
use Modules\Mailing\Models\EngagementScore;
use Modules\Mailing\Services\LeadSummaryService;
use Modules\Prospects\Models\ContactLog;
use Modules\Prospects\Models\Prospect;
use Modules\Prospects\Models\ProspectLocation;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CLA-715 (S9a-S9d): on-demand AI summary and draft follow-up for a hot lead. */
final class LeadSummaryTest extends TestCase
{
    use RefreshDatabase;

    private const ANSWER = [
        'summary' => 'The club clicked the homepage seven hours after the mail.',
        'next_step' => 'Call the club this week about LED conversion.',
        'email_subject' => 'Uw verlichting naar LED in 2027',
        'email_body' => "Beste,\n\nWe zagen uw interesse in LED-verlichting.",
    ];

    private FakeTextGenerationDriver $fake;

    protected function setUp(): void
    {
        parent::setUp();
        config(['intelligence.ai.default' => ['provider' => 'fake', 'model' => 'fake-model'], 'intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => null]]);
        $this->fake = app(FakeTextGenerationDriver::class);
    }

    private function lead(): EngagementScore
    {
        $prospect = Prospect::factory()->create([
            'name' => 'KFC Testclub',
            'language' => 'nl',
            'contact_person' => 'Jan Secretpersoon',
        ]);
        ProspectLocation::query()->where('prospect_id', $prospect->id)->update([
            'contact_name' => 'Marie Secretcontact',
            'email' => 'secret.person@club.example',
            'phone' => '+32 470 99 88 77',
        ]);
        CampaignMessage::factory()->sent()->create([
            'prospect_id' => $prospect->id,
            'email' => 'secret.person@club.example',
            'subject_snapshot' => 'Overschakeling LED 2027',
        ]);
        ContactLog::query()->create([
            'prospect_id' => $prospect->id,
            'contacted_at' => now()->subDays(20),
            'direction' => 'outbound',
            'method' => 'phone',
            'note' => 'SECRET NOTE about the chairman',
        ]);

        return EngagementScore::query()->create([
            'prospect_id' => $prospect->id,
            'score' => 13.8,
            'reasons' => ['1 human click', '1 active day'],
            'signals' => ['human_clicks' => 1, 'active_days' => 1],
            'rules_version' => '2026-11-29',
            'computed_at' => now(),
            'last_human_activity_at' => now()->subDays(3),
        ]);
    }

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_the_ai_gets_only_minimal_data_and_the_task_name(): void
    {
        $this->fake->queueJson(self::ANSWER);
        app()->setLocale('en');

        $result = app(LeadSummaryService::class)->summarize($this->lead());

        $this->assertSame(self::ANSWER, $result);
        $request = $this->fake->requests[0];
        $this->assertSame('lead_summary', $request->task);
        $sent = $request->prompt.$request->system;

        foreach (['KFC Testclub', '1 human click', 'Overschakeling LED 2027', 'phone', 'nl'] as $expected) {
            $this->assertStringContainsString($expected, $sent);
        }

        foreach (['secret.person@club.example', '+32 470 99 88 77', 'Jan Secretpersoon', 'Marie Secretcontact', 'SECRET NOTE'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $sent);
        }

        $this->assertSame(['summary', 'next_step', 'email_subject', 'email_body'], $request->jsonSchema['required']);
    }

    public function test_the_draft_follows_the_prospect_language_and_the_summary_the_user_language(): void
    {
        $this->fake->queueJson(self::ANSWER);
        app()->setLocale('fr');

        app(LeadSummaryService::class)->summarize($this->lead());

        $system = $this->fake->requests[0]->system;
        $this->assertStringContainsString('summary and next_step in French', $system);
        $this->assertStringContainsString('email_subject and email_body in Dutch', $system);
    }

    public function test_the_page_shows_the_result_without_storing_or_sending_anything(): void
    {
        $this->fake->queueJson(self::ANSWER);
        $row = $this->lead();

        Livewire::actingAs($this->admin())->test(HotLeadsPage::class)
            ->callAction(TestAction::make('ai_summary')->table($row))
            ->assertSet('aiSummary.prospect', 'KFC Testclub')
            ->assertSet('aiSummary.email_subject', self::ANSWER['email_subject'])
            ->assertSee(self::ANSWER['next_step'])
            ->assertSee(self::ANSWER['email_subject'])
            ->call('closeAiSummary')
            ->assertSet('aiSummary', null);

        $this->assertSame(1, count($this->fake->requests));
        $this->assertSame(1, EngagementScore::query()->count());
        $this->assertSame(1, ContactLog::query()->count());
    }

    public function test_an_ai_failure_shows_an_error_and_nothing_else(): void
    {
        $this->fake->queueFailure();
        $row = $this->lead();

        Livewire::actingAs($this->admin())->test(HotLeadsPage::class)
            ->callAction(TestAction::make('ai_summary')->table($row))
            ->assertNotified(__('mailing::hot_leads.notifications.ai_failed'))
            ->assertSet('aiSummary', null);
    }

    public function test_a_service_failure_is_a_typed_exception(): void
    {
        $this->fake->queueFailure();

        $this->expectException(TextGenerationException::class);

        app(LeadSummaryService::class)->summarize($this->lead());
    }

    public function test_only_super_admin_and_admin_reach_the_action(): void
    {
        Role::firstOrCreate(['name' => 'viewer', 'guard_name' => 'web']);
        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');

        Livewire::actingAs($viewer)->test(HotLeadsPage::class)->assertForbidden();
        $this->assertSame([], $this->fake->requests);
    }
}
