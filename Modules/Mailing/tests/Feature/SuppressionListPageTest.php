<?php

declare(strict_types=1);

namespace Modules\Mailing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Mailing\Enums\SuppressionReason;
use Modules\Mailing\Filament\Pages\SuppressionListPage;
use Modules\Mailing\Models\Campaign;
use Modules\Mailing\Models\SuppressionEntry;
use Modules\Mailing\Services\SuppressionService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** S2a-S2f: manual suppression page. */
final class SuppressionListPageTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_admin_sees_existing_suppressed_emails(): void
    {
        $a = SuppressionEntry::factory()->hardBounce()->create(['email' => 'one@example.com']);
        $b = SuppressionEntry::factory()->create(['email' => 'two@example.com']);

        Livewire::actingAs($this->userWithRole('admin'))
            ->test(SuppressionListPage::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$a, $b])
            ->assertSee('one@example.com');
    }

    public function test_search_by_email_filters_table(): void
    {
        $a = SuppressionEntry::factory()->create(['email' => 'one@example.com']);
        $b = SuppressionEntry::factory()->create(['email' => 'two@example.com']);

        Livewire::actingAs($this->userWithRole('admin'))
            ->test(SuppressionListPage::class)
            ->searchTable('two@')
            ->assertCanSeeTableRecords([$b])
            ->assertCanNotSeeTableRecords([$a]);
    }

    public function test_campaign_is_shown_by_its_name_not_its_template(): void
    {
        $admin = $this->userWithRole('admin');
        $campaign = Campaign::factory()->create([
            'description' => 'Mailing relighting 2026 - Antwerpen',
            'template_name' => 'Overschakeling LED 2027',
        ]);
        SuppressionEntry::factory()->create(['email' => 'shown@example.com', 'source_campaign_id' => $campaign->id]);

        Livewire::actingAs($admin)
            ->test(SuppressionListPage::class)
            ->assertSee('Mailing relighting 2026 - Antwerpen')
            ->assertDontSee('Overschakeling LED 2027')
            ->mountAction('suppress')
            ->assertSee('Mailing relighting 2026 - Antwerpen')
            ->assertDontSee('Overschakeling LED 2027');
    }

    public function test_admin_suppresses_address_normalized(): void
    {
        $admin = $this->userWithRole('admin');
        $campaign = Campaign::factory()->create();

        Livewire::actingAs($admin)
            ->test(SuppressionListPage::class)
            ->callAction('suppress', data: [
                'email' => '  Bounce@Example.COM ',
                'reason' => 'hard_bounce',
                'source_campaign_id' => $campaign->id,
                'notes' => 'bounced on campaign',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified(__('mailing::suppression.notifications.suppressed'));

        $row = SuppressionEntry::query()->where('email', 'bounce@example.com')->firstOrFail();
        $this->assertSame(SuppressionReason::HARD_BOUNCE, $row->reason);
        $this->assertSame($campaign->id, $row->source_campaign_id);
        $this->assertSame('bounced on campaign', $row->notes);
        $this->assertSame($admin->id, $row->suppressed_by);
        $this->assertTrue(app(SuppressionService::class)->isSuppressed('bounce@example.com'));
    }

    public function test_invalid_email_is_rejected(): void
    {
        Livewire::actingAs($this->userWithRole('admin'))
            ->test(SuppressionListPage::class)
            ->callAction('suppress', data: ['email' => 'not-an-email', 'reason' => 'manual'])
            ->assertHasActionErrors(['email']);

        $this->assertSame(0, SuppressionEntry::query()->count());
    }

    public function test_downgrade_of_permanent_reason_is_blocked(): void
    {
        SuppressionEntry::factory()->hardBounce()->create(['email' => 'keep@example.com', 'notes' => 'original']);

        Livewire::actingAs($this->userWithRole('admin'))
            ->test(SuppressionListPage::class)
            ->callAction('suppress', data: ['email' => 'keep@example.com', 'reason' => 'manual', 'notes' => 'changed'])
            ->assertNotified(__('mailing::suppression.notifications.downgrade_blocked'));

        $row = SuppressionEntry::query()->where('email', 'keep@example.com')->firstOrFail();
        $this->assertSame(SuppressionReason::HARD_BOUNCE, $row->reason);
        $this->assertSame('original', $row->notes);
        $this->assertSame(1, SuppressionEntry::query()->count());
    }

    public function test_super_admin_can_access_and_other_roles_get_403(): void
    {
        Livewire::actingAs($this->userWithRole('super_admin'))
            ->test(SuppressionListPage::class)
            ->assertSuccessful();

        Livewire::actingAs($this->userWithRole('marketer'))
            ->test(SuppressionListPage::class)
            ->assertForbidden();
    }
}
