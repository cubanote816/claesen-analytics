<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Modules\Core\Models\User;
use Modules\Intelligence\Filament\Pages\AiUsageCostsPage;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * CLA-741: the page is for an active super_admin only; everything else is refused, exactly.
 */
final class AiUsageCostsPageAccessTest extends AiUsageCostsTestCase
{
    private const URL = '/ai-usage-costs';

    public function test_active_super_admin_opens_the_page(): void
    {
        $this->actAs('super_admin');

        $this->get(self::URL)->assertOk();
        $this->assertTrue(AiUsageCostsPage::canAccess());
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenRoles(): iterable
    {
        foreach (['admin', 'financial_manager', 'hr_manager', 'viewer', 'technician'] as $role) {
            yield $role => [$role];
        }
    }

    #[DataProvider('forbiddenRoles')]
    public function test_other_panel_roles_get_403_and_no_navigation_item(string $role): void
    {
        $this->actAs($role);

        $this->assertFalse(AiUsageCostsPage::canAccess());
        $this->get(self::URL)->assertForbidden();
        $this->get('/')->assertDontSee(__('intelligence::ai_usage.navigation_label'));
    }

    /** @return iterable<string, array{string}> */
    public static function noPanelRoles(): iterable
    {
        yield 'project_manager' => ['project_manager'];
        yield 'client' => ['client'];
    }

    #[DataProvider('noPanelRoles')]
    public function test_roles_without_panel_access_are_sent_to_the_welcome_page(string $role): void
    {
        $this->actAs($role);

        $this->assertFalse(AiUsageCostsPage::canAccess());
        $this->get(self::URL)->assertRedirect(route('auth.no-access'));
    }

    public function test_inactive_super_admin_is_refused(): void
    {
        $this->actAs('super_admin', active: false);

        $this->assertFalse(AiUsageCostsPage::canAccess());
        $this->get(self::URL)->assertForbidden();
        Livewire::test(AiUsageCostsPage::class)->assertForbidden();
    }

    public function test_navigation_item_is_visible_for_super_admin_in_the_intelligence_hub(): void
    {
        $this->actAs('super_admin');

        $this->get('/')->assertOk()->assertSee(__('intelligence::ai_usage.navigation_label'));
        $this->assertSame(__('navigation.groups.intelligence_hub'), AiUsageCostsPage::getNavigationGroup());
    }

    public function test_livewire_rechecks_the_role_after_mount(): void
    {
        $user = $this->actAs('super_admin');
        $page = Livewire::test(AiUsageCostsPage::class)->assertOk();

        $user->syncRoles([]);

        $page->call('$refresh')->assertForbidden();
    }

    public function test_livewire_rechecks_is_active_after_mount(): void
    {
        $user = $this->actAs('super_admin');
        $page = Livewire::test(AiUsageCostsPage::class)->assertOk();

        $user->update(['is_active' => false]);

        $page->call('$refresh')->assertForbidden();
    }

    public function test_the_bertels_panel_does_not_register_the_page(): void
    {
        $this->actAs('super_admin');

        $bertels = Filament::getPanel('bertels');

        $this->assertNotContains(AiUsageCostsPage::class, $bertels->getPages());
        $this->assertFalse(collect(app('router')->getRoutes()->getRoutes())
            ->contains(fn ($route): bool => str_contains($route->uri(), 'ai-usage-costs') && str_starts_with((string) $route->getName(), 'filament.bertels.')));
        $this->assertTrue(collect(app('router')->getRoutes()->getRoutes())
            ->contains(fn ($route): bool => $route->getName() === 'filament.admin.pages.ai-usage-costs'));
    }

    public function test_the_page_has_an_english_and_a_dutch_label(): void
    {
        $this->actAs('super_admin');

        app()->setLocale('en');
        Livewire::test(AiUsageCostsPage::class)->assertSee('AI Usage & Costs')->assertSee('All companies');

        app()->setLocale('nl');
        Livewire::test(AiUsageCostsPage::class)->assertSee('AI-gebruik & kosten')->assertSee('Alle bedrijven');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(self::URL)->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_user_without_any_role_is_sent_to_the_welcome_page(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        $this->get(self::URL)->assertRedirect(route('auth.no-access'));
    }

    /** @return iterable<string, array{string}> */
    public static function knxRoles(): iterable
    {
        yield 'knx_office' => ['knx_office'];
        yield 'knx_field' => ['knx_field'];
    }

    #[DataProvider('knxRoles')]
    public function test_knx_roles_are_sent_to_the_welcome_page(string $role): void
    {
        $this->actAs($role);

        $this->assertFalse(AiUsageCostsPage::canAccess());
        $this->get(self::URL)->assertRedirect(route('auth.no-access'));
    }

    public function test_the_bertels_path_is_a_404_for_guests_and_for_super_admin(): void
    {
        $this->get('/bertels/ai-usage-costs')->assertNotFound();

        $this->actAs('super_admin');
        $this->get('/bertels/ai-usage-costs')->assertNotFound();
    }

    public function test_a_livewire_update_from_a_real_route_snapshot_is_denied_after_the_role_is_lost(): void
    {
        $user = $this->actAs('super_admin');

        $html = $this->get(self::URL)->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $snapshot = collect($matches[1])->map(fn (string $raw): string => html_entity_decode($raw, ENT_QUOTES))
            ->first(fn (string $json): bool => str_contains((string) data_get(json_decode($json, true), 'memo.name'), 'AiUsageCostsPage'));
        $this->assertNotNull($snapshot, 'page snapshot not found');

        $payload = ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]]]]];
        $uri = app(HandleRequests::class)->getUpdateUri();

        $this->postJson($uri, $payload, ['X-Livewire' => 'true'])->assertOk(); // still super_admin: accepted

        $user->syncRoles([]);

        $this->postJson($uri, $payload, ['X-Livewire' => 'true'])->assertForbidden();
    }

    public function test_navigation_label_and_group_are_closures_that_follow_the_request_locale(): void
    {
        $this->actAs('super_admin');
        $item = collect(AiUsageCostsPage::getNavigationItems())->sole();

        app()->setLocale('en');
        $this->assertSame('AI Usage & Costs', $item->getLabel());
        $this->assertSame('Intelligence Hub', $item->getGroup());

        app()->setLocale('nl'); // same item instance, evaluated again
        $this->assertSame('AI-gebruik & kosten', $item->getLabel());
        $this->assertSame('Intelligentie Hub', $item->getGroup());
    }
}
