<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource;
use App\Filament\Bertels\Resources\KnxStaff\Pages\CreateKnxStaff;
use App\Filament\Bertels\Resources\KnxStaff\Pages\EditKnxStaff;
use App\Filament\Bertels\Resources\KnxStaff\Pages\ListKnxStaff;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Modules\Knx\Models\KnxEmployee;
use Modules\Knx\Services\KnxAuthService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * KNX-75 (S1-S9): the «KNX staff» section of the Electro Bertels panel.
 */
final class BertelsKnxStaffTest extends TestCase
{
    use InteractsWithOrganizationFixtures;
    use RefreshDatabase;

    private Organization $bertels;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();

        foreach (['super_admin', 'admin', 'viewer', 'knx_office', 'knx_field'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->bertels = $this->bertelsFixtureOrganization(['slug' => 'electro-bertels', 'name' => 'Electro Bertels']);
        $this->bertelsFixtureSite($this->bertels, ['key' => 'electro-bertels']);

        $this->superAdmin = $this->claesenUser(['is_active' => true, 'password_set_at' => now()]);
        $this->superAdmin->assignRole('super_admin');
        $this->superAdmin->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
        $this->superAdmin->save();
        $this->superAdmin = $this->superAdmin->fresh();

        $this->actingAs($this->superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('bertels'));
    }

    private function bertelsUser(string $role = 'knx_office', array $attributes = []): User
    {
        $user = $this->bertelsFixtureUser($this->bertels, array_merge([
            'password' => Hash::make('Secret1234!'),
            'is_active' => true,
        ], $attributes));
        $user->assignRole($role);

        return $user;
    }

    private function staff(array $attributes = []): KnxEmployee
    {
        return KnxEmployee::factory()->office()->forOrganization($this->bertels)->create(array_merge([
            'name' => 'Lien Smet',
        ], $attributes));
    }

    private function mirror(int $id, bool $active = true, string $name = 'Jan Peeters'): BertelsMirrorEmployee
    {
        return BertelsMirrorEmployee::create([
            'id' => $id, 'name' => $name, 'specialty' => 'Electrician', 'email' => null, 'fl_active' => $active,
        ]);
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Lien Smet',
            'initials' => 'LS',
            'kind' => KnxEmployee::KIND_OFFICE,
            'knx_role' => 'lead',
            'active' => true,
            'user_id' => null,
            'cafca_employee_id' => null,
        ], $overrides);
    }

    // S2
    public function test_super_admin_opens_the_section(): void
    {
        $this->assertTrue(KnxStaffResource::canAccess());
        $this->get('/bertels/knx-staff')->assertSuccessful();
        $this->get('/bertels/knx-staff/create')->assertSuccessful();
    }

    // S2
    public function test_nobody_but_super_admin_gets_in(): void
    {
        $admin = $this->bertelsFixtureUser($this->bertels);
        $admin->assignRole('admin');
        $target = $this->staff();

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('bertels'));

        $this->assertFalse(KnxStaffResource::canAccess());
        $this->assertFalse(KnxStaffResource::canCreate());
        $this->get('/bertels/knx-staff')->assertForbidden();
        $this->get('/bertels/knx-staff/create')->assertForbidden();
        $this->get("/bertels/knx-staff/{$target->getKey()}/edit")->assertForbidden();
    }

    // S2
    public function test_a_row_of_another_organization_is_a_404(): void
    {
        $other = KnxEmployee::factory()->office()->forOrganization($this->bertelsFixtureOrganization())->create();
        $own = $this->staff();

        $this->get("/bertels/knx-staff/{$other->getKey()}/edit")->assertNotFound();
        $this->get("/bertels/knx-staff/{$own->getKey()}/edit")->assertSuccessful();
    }

    // S2
    public function test_without_a_bertels_site_the_section_is_unavailable(): void
    {
        Site::query()->where('key', 'electro-bertels')->delete();

        $this->assertFalse(KnxStaffResource::canAccess());
        $this->get('/bertels/knx-staff')->assertForbidden();
        $this->get('/bertels/knx-staff/create')->assertForbidden();
    }

    // S2
    public function test_the_list_shows_only_bertels_rows(): void
    {
        $own = $this->staff();
        $other = KnxEmployee::factory()->office()->forOrganization($this->bertelsFixtureOrganization())->create();

        Livewire::test(ListKnxStaff::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other]);
    }

    // S8
    public function test_the_section_is_visible_with_knx_disabled(): void
    {
        config(['knx.enabled' => false]);

        $this->assertTrue(KnxStaffResource::canAccess());
        $this->assertTrue(KnxStaffResource::shouldRegisterNavigation());
        $this->get('/bertels/knx-staff')->assertSuccessful();
    }

    // S1, S3
    public function test_create_stores_the_bertels_organization_and_initials_without_an_account(): void
    {
        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['name' => 'Jan Van Dyck', 'initials' => 'JV', 'kind' => 'field', 'knx_role' => 'technician']))
            ->call('create')
            ->assertHasNoFormErrors();

        $row = KnxEmployee::query()->where('name', 'Jan Van Dyck')->firstOrFail();
        $this->assertSame($this->bertels->id, $row->organization_id);
        $this->assertSame('JV', $row->initials);
        $this->assertSame('field', $row->kind);
        $this->assertNull($row->user_id);
        $this->assertNull($row->cafca_employee_id);
        $this->assertTrue($row->active);
    }

    // S3
    public function test_initials_are_filled_from_the_name_when_empty(): void
    {
        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['name' => 'Mira Claes', 'initials' => '']))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('MC', KnxEmployee::query()->where('name', 'Mira Claes')->value('initials'));
    }

    // S3
    public function test_initials_prefill_from_the_name_in_the_form_and_stay_editable(): void
    {
        Livewire::test(CreateKnxStaff::class)
            ->fillForm(['name' => 'Lien Smet', 'kind' => 'office'])
            ->assertFormSet(['initials' => 'LS'])
            ->fillForm(['initials' => 'LSM'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('LSM', KnxEmployee::query()->where('name', 'Lien Smet')->value('initials'));
    }

    // S3
    public function test_required_fields_and_the_initials_length_are_validated(): void
    {
        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['name' => '', 'kind' => null, 'initials' => 'TOOLONGINITIALS']))
            ->call('create')
            ->assertHasFormErrors(['name', 'kind', 'initials']);

        $this->assertSame(0, KnxEmployee::count());
    }

    // S5
    public function test_a_user_of_another_organization_is_rejected(): void
    {
        $foreign = $this->bertelsFixtureUser($this->bertelsFixtureOrganization(), ['password' => Hash::make('x-Secret1234!')]);
        $foreign->assignRole('knx_office');

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['user_id' => $foreign->id]))
            ->call('create')
            ->assertHasFormErrors(['user_id']);

        $this->assertSame(0, KnxEmployee::count());
    }

    // S5
    public function test_a_user_already_linked_to_another_row_is_rejected(): void
    {
        $user = $this->bertelsUser();
        $this->staff(['user_id' => $user->id]);

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['name' => 'Second Person', 'initials' => 'SP', 'user_id' => $user->id]))
            ->call('create')
            ->assertHasFormErrors(['user_id']);

        $this->assertSame(1, KnxEmployee::count());
    }

    // S5
    public function test_a_role_that_does_not_match_the_kind_fails_and_nothing_is_saved(): void
    {
        $fieldUser = $this->bertelsUser('knx_field');

        $page = Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['kind' => 'office', 'user_id' => $fieldUser->id]))
            ->call('create')
            ->assertHasFormErrors(['user_id']);

        $this->assertSame(0, KnxEmployee::count());
        $this->assertTrue($fieldUser->fresh()->hasRole('knx_field'), 'roles are never changed by this screen');
        $this->assertFalse($fieldUser->fresh()->hasRole('knx_office'));

        $errors = $page->errors()->get('data.user_id');
        $this->assertStringContainsString('knx_office', $errors[0]);
    }

    // S5
    public function test_a_user_with_no_knx_role_is_rejected_for_a_field_row(): void
    {
        $viewer = $this->bertelsUser('viewer');

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['kind' => 'field', 'knx_role' => 'technician', 'user_id' => $viewer->id]))
            ->call('create')
            ->assertHasFormErrors(['user_id']);

        $this->assertSame(0, KnxEmployee::count());
    }

    // S5 (server side, even if the form is bypassed)
    public function test_the_save_path_validates_even_when_the_form_state_is_forced(): void
    {
        $foreign = $this->bertelsFixtureUser($this->bertelsFixtureOrganization());
        $foreign->assignRole('knx_office');

        Livewire::test(CreateKnxStaff::class)
            ->set('data', $this->form(['user_id' => $foreign->id]))
            ->call('create')
            ->assertHasErrors();

        $this->assertSame(0, KnxEmployee::count());
    }

    // S5 / editing keeps the same rules
    public function test_editing_to_a_mismatching_kind_is_refused(): void
    {
        $user = $this->bertelsUser('knx_office');
        $row = $this->staff(['user_id' => $user->id]);

        Livewire::test(EditKnxStaff::class, ['record' => $row->getKey()])
            ->fillForm(['kind' => 'field'])
            ->call('save')
            ->assertHasFormErrors(['user_id']);

        $this->assertSame('office', $row->fresh()->kind);
    }

    // S7
    public function test_the_same_cafca_employee_cannot_be_in_two_rows(): void
    {
        $this->mirror(77);
        $this->staff(['cafca_employee_id' => 77]);

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['name' => 'Second Person', 'initials' => 'SP', 'cafca_employee_id' => 77]))
            ->call('create')
            ->assertHasFormErrors(['cafca_employee_id']);

        $this->assertSame(1, KnxEmployee::count());
    }

    // S7
    public function test_the_cafca_link_is_stored_and_the_column_is_unique_per_organization(): void
    {
        $this->mirror(78);

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['cafca_employee_id' => 78]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(78, KnxEmployee::query()->value('cafca_employee_id'));
        $this->assertTrue(Schema::hasColumn('knx_employees', 'cafca_employee_id'));

        // Another organization may reuse the same CAFCA id; the same organization may not.
        KnxEmployee::factory()->office()->forOrganization($this->bertelsFixtureOrganization())->create(['cafca_employee_id' => 78]);
        $this->expectException(QueryException::class);
        $this->staff(['name' => 'Dup Person', 'cafca_employee_id' => 78]);
    }

    // S7
    public function test_an_unknown_cafca_employee_is_rejected(): void
    {
        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['cafca_employee_id' => 999]))
            ->call('create')
            ->assertHasFormErrors(['cafca_employee_id']);

        $this->assertSame(0, KnxEmployee::count());
    }

    // S4
    public function test_there_is_no_delete_action_anywhere(): void
    {
        $row = $this->staff();

        $this->assertFalse(KnxStaffResource::canDelete($row));
        $this->assertFalse(KnxStaffResource::canDeleteAny());

        Livewire::test(EditKnxStaff::class, ['record' => $row->getKey()])
            ->assertActionDoesNotExist('delete');

        Livewire::test(ListKnxStaff::class)
            ->assertTableActionDoesNotExist('delete')
            ->assertTableBulkActionDoesNotExist('delete');

        $this->assertNotNull($row->fresh());
    }

    // S4
    public function test_deactivating_works_from_the_edit_form(): void
    {
        $row = $this->staff();

        Livewire::test(EditKnxStaff::class, ['record' => $row->getKey()])
            ->fillForm(['active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($row->fresh()->active);
    }

    // S4 / S5: deactivating must still work when the linked account no longer has its role
    public function test_deactivating_works_even_if_the_linked_account_lost_its_role(): void
    {
        $user = $this->bertelsUser('knx_office');
        $row = $this->staff(['user_id' => $user->id]);
        $user->syncRoles(['viewer']);

        Livewire::test(EditKnxStaff::class, ['record' => $row->getKey()])
            ->fillForm(['active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($row->fresh()->active);
    }

    // S6
    public function test_a_microsoft_account_can_be_linked_and_the_screen_warns(): void
    {
        $microsoft = $this->bertelsUser('knx_office', ['password' => null, 'email' => 'marie@electrobertels.be']);

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['user_id' => $microsoft->id]))
            ->assertSee(__('knx_staff.warnings.no_password'))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified(__('knx_staff.warnings.no_password_title'));

        $this->assertSame($microsoft->id, KnxEmployee::query()->value('user_id'));
    }

    // S6
    public function test_the_list_flags_a_linked_account_without_password(): void
    {
        $microsoft = $this->bertelsUser('knx_office', ['password' => null]);
        $this->staff(['user_id' => $microsoft->id]);

        Livewire::test(ListKnxStaff::class)->assertSee(__('knx_staff.warnings.no_password_short'));
    }

    // S7
    public function test_an_inactive_cafca_employee_can_be_linked_and_the_screen_warns(): void
    {
        $this->mirror(90, false, 'Gone Person');

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['cafca_employee_id' => 90]))
            ->assertSee(__('knx_staff.warnings.cafca_inactive'))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified(__('knx_staff.warnings.cafca_inactive_title'));

        $this->assertSame(90, KnxEmployee::query()->value('cafca_employee_id'));
    }

    // S7
    public function test_the_list_shows_the_cafca_employee_and_flags_an_inactive_one(): void
    {
        $this->mirror(91, false, 'Gone Person');
        $this->staff(['cafca_employee_id' => 91]);

        Livewire::test(ListKnxStaff::class)
            ->assertSee('Gone Person')
            ->assertSee(__('knx_staff.warnings.cafca_inactive_short'));
    }

    // S3
    public function test_the_list_filters_by_kind_and_active(): void
    {
        $office = $this->staff(['name' => 'Office One']);
        $field = KnxEmployee::factory()->field()->forOrganization($this->bertels)->create(['name' => 'Field One']);
        $off = $this->staff(['name' => 'Off Duty', 'active' => false]);

        Livewire::test(ListKnxStaff::class)
            ->filterTable('kind', 'field')
            ->assertCanSeeTableRecords([$field])
            ->assertCanNotSeeTableRecords([$office, $off])
            ->removeTableFilter('kind')
            ->filterTable('active', false)
            ->assertCanSeeTableRecords([$off])
            ->assertCanNotSeeTableRecords([$office, $field]);
    }

    // S9
    public function test_a_row_created_on_the_screen_gets_in_through_knx_auth_and_stops_when_deactivated(): void
    {
        $user = $this->bertelsUser('knx_office');
        $auth = app(KnxAuthService::class);
        $this->assertNull($auth->authorizeOffice($user), 'no row yet');

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['user_id' => $user->id]))
            ->call('create')
            ->assertHasNoFormErrors();

        $row = KnxEmployee::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($row->id, $auth->authorizeOffice($user->fresh())?->id);

        Livewire::test(EditKnxStaff::class, ['record' => $row->getKey()])
            ->fillForm(['active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($auth->authorizeOffice($user->fresh()));
    }

    // S9 (field profile)
    public function test_a_field_row_with_a_field_account_passes_authorize_field(): void
    {
        $user = $this->bertelsUser('knx_field');

        Livewire::test(CreateKnxStaff::class)
            ->fillForm($this->form(['kind' => 'field', 'knx_role' => 'technician', 'user_id' => $user->id]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNotNull(app(KnxAuthService::class)->authorizeField($user->fresh()));
    }
}
