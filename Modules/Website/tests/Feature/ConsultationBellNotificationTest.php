<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use App\Livewire\DatabaseNotificationsPerPanel;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Modules\Intelligence\Services\GeminiService;
use Modules\Website\Models\ConsultationReminder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-761: the "New Consultation Request" bell notification reaches only the
 * users of the lead's own panel, links into that panel, shows only in that
 * panel's bell and is rendered in each recipient's language.
 */
final class ConsultationBellNotificationTest extends TestCase
{
    use InteractsWithOrganizationFixtures;
    use RefreshDatabase;

    private Organization $bertelsOrg;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->mock(GeminiService::class, function ($mock): void {
            $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => []]);
        });
        Http::fake();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->bertelsOrg = Organization::factory()->create(['slug' => 'electro-bertels']);
        Site::factory()->create(['organization_id' => $this->bertelsOrg->id, 'key' => 'electro-bertels']);
    }

    private function superAdmin(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['is_active' => true], $attributes));
        $user->assignRole('super_admin');

        return $user;
    }

    private function withRole(User $user, string $role): User
    {
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }

    /** Role grants in the setup notify other admins; only the lead notifications are under test. */
    private function dropSetupNotifications(): void
    {
        DatabaseNotification::query()->whereNull('data->viewData->panel')->delete();
    }

    private function bertelsLead(): int
    {
        $this->dropSetupNotifications();

        return (int) $this->postJson('/v1/website/consultations?site=electro-bertels', $this->payload())
            ->assertCreated()->json('data.id');
    }

    private function claesenLead(): int
    {
        $this->dropSetupNotifications();

        return (int) $this->postJson('/v1/website/consultations', $this->payload())
            ->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'name' => 'Bell Visitor',
            'email' => 'bell-visitor@example.test',
            'message' => 'Graag meer info.',
            'consent' => true,
        ];
    }

    private function viewUrl(User $user): ?string
    {
        return $user->notifications()->first()?->data['actions'][0]['url'] ?? null;
    }

    public function test_a_bertels_lead_notifies_only_bertels_org_users_and_super_admin(): void
    {
        $bertels = $this->bertelsFixtureUser($this->bertelsOrg);
        $inactiveBertels = $this->bertelsFixtureUser($this->bertelsOrg, ['is_active' => false]);
        $claesen = $this->withRole($this->claesenUser(), 'viewer');
        $superAdmin = $this->superAdmin();

        $this->bertelsLead();

        $this->assertSame(1, $bertels->notifications()->count());
        $this->assertSame(1, $superAdmin->notifications()->count());
        $this->assertSame(0, $claesen->notifications()->count());
        $this->assertSame(0, $inactiveBertels->notifications()->count());
    }

    public function test_a_claesen_lead_notifies_only_claesen_users_and_super_admin(): void
    {
        $bertels = $this->bertelsFixtureUser($this->bertelsOrg);
        $claesen = $this->withRole($this->claesenUser(), 'viewer');
        $unassigned = $this->withRole(User::factory()->create(['organization_id' => null, 'is_active' => true]), 'admin');
        $roleless = $this->claesenUser();
        $technician = $this->withRole($this->claesenUser(), 'technician');
        $projectManager = $this->withRole($this->claesenUser(), 'project_manager');
        $superAdmin = $this->superAdmin();

        $this->claesenLead();

        $this->assertSame(1, $claesen->notifications()->count());
        $this->assertSame(1, $unassigned->notifications()->count());
        $this->assertSame(0, $roleless->notifications()->count());
        $this->assertSame(0, $technician->notifications()->count());
        $this->assertSame(0, $projectManager->notifications()->count());
        $this->assertSame(1, $superAdmin->notifications()->count());
        $this->assertSame(0, $bertels->notifications()->count());
    }

    /**
     * With organization enforcement on, EnsureUserBelongsToPanelSite returns 403 to a
     * non-super-admin whose organization is not the panel site's (a null-organization
     * admin included). Every notified recipient must be able to open the stored link.
     */
    public function test_with_enforcement_on_every_recipient_can_open_the_link(): void
    {
        config(['organizations.enforce' => true]);
        $claesen = $this->withRole($this->claesenUser(), 'viewer');
        $unassigned = $this->withRole(User::factory()->create(['organization_id' => null, 'is_active' => true]), 'admin');
        $superAdmin = $this->superAdmin();

        $this->claesenLead();

        $this->assertSame(0, $unassigned->notifications()->count());
        foreach ([$claesen, $superAdmin] as $user) {
            $this->assertSame(1, $user->notifications()->count());
            $this->actingAs($user)->get(parse_url($this->viewUrl($user), PHP_URL_PATH))->assertOk();
        }
    }

    public function test_a_lead_whose_site_has_no_panel_notifies_nobody(): void
    {
        $claesen = $this->withRole($this->claesenUser(), 'viewer');
        $superAdmin = $this->superAdmin();
        config(['organizations.panel_sites' => []]);

        $this->claesenLead();

        $this->assertSame(0, $claesen->notifications()->count());
        $this->assertSame(0, $superAdmin->notifications()->count());
    }

    public function test_the_bertels_view_link_targets_the_bertels_panel_and_opens(): void
    {
        $bertels = $this->bertelsFixtureUser($this->bertelsOrg);
        $superAdmin = $this->superAdmin();

        $id = $this->bertelsLead();

        foreach ([$bertels, $superAdmin] as $user) {
            $url = $this->viewUrl($user);
            $this->assertSame(url("/bertels/website/consultation-requests/{$id}"), $url);
            $this->actingAs($user)->get(parse_url($url, PHP_URL_PATH))->assertOk();
        }
    }

    public function test_the_claesen_view_link_targets_the_admin_panel_and_opens(): void
    {
        $claesen = $this->claesenUser();
        $claesen->assignRole(Role::findOrCreate('admin', 'web'));
        $this->claesenLead();

        $url = $this->viewUrl($claesen);
        $this->assertStringNotContainsString('/bertels/', $url);
        $this->actingAs($claesen)->get(parse_url($url, PHP_URL_PATH))->assertOk();
    }

    public function test_each_bell_lists_only_its_own_panel_and_unread_counts_match(): void
    {
        $superAdmin = $this->superAdmin(['language' => 'en']);
        $this->bertelsLead();

        Notification::make()->title('AI alert')->sendToDatabase($superAdmin);

        $this->actingAs($superAdmin);

        Filament::setCurrentPanel('bertels');
        $bertelsBell = Livewire::test(DatabaseNotificationsPerPanel::class);
        $this->assertSame(1, $bertelsBell->instance()->getUnreadNotificationsCount());
        $this->assertSame(
            ['New Consultation Request'],
            $bertelsBell->instance()->getNotificationsQuery()->get()->map(fn ($n) => $n->data['title'])->all(),
        );

        Filament::setCurrentPanel('admin');
        $adminBell = Livewire::test(DatabaseNotificationsPerPanel::class);
        $this->assertSame(1, $adminBell->instance()->getUnreadNotificationsCount());
        $this->assertSame(
            ['AI alert'],
            $adminBell->instance()->getNotificationsQuery()->get()->map(fn ($n) => $n->data['title'])->all(),
        );
    }

    public function test_a_claesen_lead_shows_in_the_admin_bell(): void
    {
        $claesen = $this->withRole($this->claesenUser(), 'viewer');
        $this->claesenLead();

        $this->actingAs($claesen);
        Filament::setCurrentPanel('admin');

        $this->assertSame(1, Livewire::test(DatabaseNotificationsPerPanel::class)->instance()->getUnreadNotificationsCount());
    }

    public function test_the_bertels_panel_has_a_bell_wired_to_the_per_panel_component(): void
    {
        foreach (['admin', 'bertels'] as $id) {
            $panel = Filament::getPanel($id);
            $this->assertTrue($panel->hasDatabaseNotifications());
            $this->assertSame(DatabaseNotificationsPerPanel::class, $panel->getDatabaseNotificationsLivewireComponent());
        }
    }

    public function test_title_and_body_are_rendered_in_each_recipients_language(): void
    {
        $dutch = $this->withRole($this->claesenUser(['language' => 'nl']), 'viewer');
        $english = $this->withRole($this->claesenUser(['language' => 'en']), 'viewer');
        $unsupported = $this->withRole($this->claesenUser(['language' => 'xx']), 'viewer');
        $none = $this->withRole($this->claesenUser(['language' => '']), 'viewer');
        config(['app.locale' => 'en']);

        $this->claesenLead();

        foreach ([$unsupported, $none] as $user) {
            $this->assertSame('New Consultation Request', $user->notifications()->first()->data['title']);
        }

        $this->assertSame('Nieuwe Adviesaanvraag', $dutch->notifications()->first()->data['title']);
        $this->assertSame('Bell Visitor heeft een nieuwe aanvraag ingediend.', $dutch->notifications()->first()->data['body']);
        $this->assertSame('New Consultation Request', $english->notifications()->first()->data['title']);
        $this->assertSame('Bell Visitor has submitted a new request.', $english->notifications()->first()->data['body']);
    }

    public function test_bertels_roleless_org_user_is_notified_but_null_org_user_is_not(): void
    {
        $bertelsRoleless = $this->bertelsFixtureUser($this->bertelsOrg);
        $nullOrg = $this->withRole(User::factory()->create(['organization_id' => null, 'is_active' => true]), 'admin');
        $bertelsAdminOfClaesenLead = $this->withRole($this->bertelsFixtureUser($this->bertelsOrg), 'admin');

        $this->bertelsLead();
        $this->assertSame(1, $bertelsRoleless->notifications()->count());
        $this->assertSame(0, $nullOrg->notifications()->count());

        $this->claesenLead();
        $this->assertSame(0, $bertelsAdminOfClaesenLead->notifications()->where('data->viewData->panel', 'admin')->count());
    }

    public function test_viewer_and_admin_of_each_org_are_notified(): void
    {
        $users = [
            $this->withRole($this->claesenUser(), 'admin'),
            $this->withRole($this->claesenUser(), 'viewer'),
        ];
        $bertels = [
            $this->withRole($this->bertelsFixtureUser($this->bertelsOrg), 'admin'),
            $this->withRole($this->bertelsFixtureUser($this->bertelsOrg), 'viewer'),
        ];

        $this->claesenLead();
        $this->bertelsLead();

        foreach ($users as $u) {
            $this->assertSame(1, $u->notifications()->count());
        }
        foreach ($bertels as $u) {
            $this->assertSame(1, $u->notifications()->count());
        }
    }

    public function test_the_other_panels_bell_never_lists_counts_or_mutates_a_notification(): void
    {
        $superAdmin = $this->superAdmin(['language' => 'en']);
        $this->bertelsLead();
        $this->claesenLead();
        $bertelsId = $superAdmin->notifications()->where('data->viewData->panel', 'bertels')->value('id');
        $adminId = $superAdmin->notifications()->where('data->viewData->panel', 'admin')->value('id');
        $this->actingAs($superAdmin);

        Filament::setCurrentPanel('bertels');
        $bertelsBell = Livewire::test(DatabaseNotificationsPerPanel::class);
        $this->assertSame([$bertelsId], $bertelsBell->instance()->getNotificationsQuery()->pluck('id')->all());
        $this->assertSame(1, $bertelsBell->instance()->getUnreadNotificationsCount());
        $bertelsBell->instance()->markNotificationAsRead($adminId);
        $bertelsBell->instance()->removeNotification($adminId);
        $this->assertNotNull($superAdmin->notifications()->whereKey($adminId)->first());
        $this->assertNull($superAdmin->notifications()->whereKey($adminId)->first()->read_at);

        Filament::setCurrentPanel('admin');
        $adminBell = Livewire::test(DatabaseNotificationsPerPanel::class);
        $this->assertSame([$adminId], $adminBell->instance()->getNotificationsQuery()->pluck('id')->all());
        $adminBell->instance()->markNotificationAsRead($bertelsId);
        $adminBell->instance()->removeNotification($bertelsId);
        $this->assertNotNull($superAdmin->notifications()->whereKey($bertelsId)->first());
        $this->assertNull($superAdmin->notifications()->whereKey($bertelsId)->first()->read_at);
    }

    public function test_a_bell_never_lists_another_users_notifications(): void
    {
        $owner = $this->superAdmin();
        $other = $this->superAdmin();
        $this->bertelsLead();
        $otherId = $other->notifications()->value('id');
        $this->actingAs($owner);
        Filament::setCurrentPanel('bertels');

        $bell = Livewire::test(DatabaseNotificationsPerPanel::class)->instance();
        $this->assertNotContains($otherId, $bell->getNotificationsQuery()->pluck('id')->all());
        $bell->clearNotifications();
        $this->assertNotNull($other->notifications()->whereKey($otherId)->first());
    }

    public function test_a_reminder_for_a_bertels_lead_lands_in_the_bertels_bell_only(): void
    {
        $user = $this->superAdmin(['language' => 'nl']);
        $id = $this->bertelsLead();
        $user->notifications()->delete();
        ConsultationReminder::factory()->due()->create(['user_id' => $user->id, 'consultation_request_id' => $id, 'title' => 'Bel terug']);

        $this->artisan('website:process-reminders')->assertSuccessful();

        $row = $user->notifications()->first();
        $this->assertSame('bertels', $row->data['viewData']['panel']);
        $this->assertSame('Herinnering vervallen', $row->data['title']);
        $this->assertSame(url("/bertels/website/consultation-requests/{$id}"), $row->data['actions'][0]['url']);
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');
        $this->assertSame(0, Livewire::test(DatabaseNotificationsPerPanel::class)->instance()->getUnreadNotificationsCount());
        Filament::setCurrentPanel('bertels');
        $this->assertSame(1, Livewire::test(DatabaseNotificationsPerPanel::class)->instance()->getUnreadNotificationsCount());
    }

    public function test_a_reminder_for_a_claesen_lead_stays_in_the_admin_bell(): void
    {
        $user = $this->superAdmin();
        $id = $this->claesenLead();
        $user->notifications()->delete();
        ConsultationReminder::factory()->due()->create(['user_id' => $user->id, 'consultation_request_id' => $id]);

        $this->artisan('website:process-reminders')->assertSuccessful();

        $this->assertSame('admin', $user->notifications()->first()->data['viewData']['panel']);
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');
        $this->assertSame(1, Livewire::test(DatabaseNotificationsPerPanel::class)->instance()->getUnreadNotificationsCount());
    }

    public function test_the_failure_log_carries_no_exception_message(): void
    {
        $this->superAdmin();
        Log::spy();
        Event::listen(
            NotificationSending::class,
            fn () => throw new \RuntimeException('SECRET Bell Visitor'),
        );

        $id = $this->claesenLead();

        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context = []): bool => ! str_contains($message.json_encode($context), 'SECRET')
                && ($context['consultation_request_id'] ?? null) === $id
                && ($context['exception'] ?? null) === \RuntimeException::class,
        )->once();
    }
}
