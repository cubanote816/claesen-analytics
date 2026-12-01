<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use App\Livewire\DatabaseNotificationsPerPanel;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Modules\Intelligence\Services\GeminiService;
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

    private function bertelsLead(): int
    {
        return (int) $this->postJson('/v1/website/consultations?site=electro-bertels', $this->payload())
            ->assertCreated()->json('data.id');
    }

    private function claesenLead(): int
    {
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
        $claesen = $this->claesenUser();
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
        $claesen = $this->claesenUser();
        $unassigned = User::factory()->create(['organization_id' => null, 'is_active' => true]);
        $superAdmin = $this->superAdmin();

        $this->claesenLead();

        $this->assertSame(1, $claesen->notifications()->count());
        $this->assertSame(1, $unassigned->notifications()->count());
        $this->assertSame(1, $superAdmin->notifications()->count());
        $this->assertSame(0, $bertels->notifications()->count());
    }

    public function test_a_lead_whose_site_has_no_panel_notifies_nobody(): void
    {
        $claesen = $this->claesenUser();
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
        $claesen = $this->claesenUser();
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
        $dutch = $this->claesenUser(['language' => 'nl']);
        $english = $this->claesenUser(['language' => 'en']);

        $this->claesenLead();

        $this->assertSame('Nieuwe Adviesaanvraag', $dutch->notifications()->first()->data['title']);
        $this->assertSame('Bell Visitor heeft een nieuwe aanvraag ingediend.', $dutch->notifications()->first()->data['body']);
        $this->assertSame('New Consultation Request', $english->notifications()->first()->data['title']);
        $this->assertSame('Bell Visitor has submitted a new request.', $english->notifications()->first()->data['body']);
    }
}
