<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use App\Filament\Bertels\Resources\Users\Pages\CreateBertelsUser;
use App\Filament\Bertels\Resources\Users\Pages\EditBertelsUser;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Core\Notifications\AccountActivationNotification;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * MAG-13 S2-S5: an internal Bertels user can be created from a CAFCASYSTEM user alone (no employee
 * record in CAFCA Bertels): name and e-mail come from CAFCASYSTEM, `bertels_employee_id` stays null.
 */
final class BertelsUserCafcaOnlyTest extends TestCase
{
    use InteractsWithOrganizationFixtures;
    use RefreshDatabase;

    private Organization $bertels;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        app()->setLocale('en');

        foreach (['super_admin', 'admin', 'viewer', 'client', 'technician', 'seller', 'warehouse_worker'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->bertels = $this->bertelsFixtureOrganization(['slug' => 'electro-bertels', 'name' => 'Electro Bertels']);
        $this->bertelsFixtureSite($this->bertels, ['key' => 'electro-bertels']);

        $superAdmin = $this->claesenUser(['is_active' => true, 'password_set_at' => now()]);
        $superAdmin->assignRole('super_admin');
        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('bertels'));
    }

    private function cafcaUser(int $id, string $name, string $login, ?string $email = null, bool $active = true): void
    {
        BertelsMirrorCafcaUser::create(['id' => $id, 'name' => $name, 'login' => $login, 'email' => $email, 'fl_active' => $active]);
    }

    private function roleId(string $name): int
    {
        return Role::findByName($name, 'web')->id;
    }

    private function create(array $state)
    {
        return Livewire::test(CreateBertelsUser::class)
            ->fillForm($state + ['account_type' => 'internal', 'role_ids' => [$this->roleId('seller')]])
            ->call('create');
    }

    // S2: choosing only a CAFCA user fills the name and the e-mail from CAFCASYSTEM
    public function test_choosing_a_cafca_user_without_employee_fills_name_and_email(): void
    {
        $this->cafcaUser(1, 'Hilde Maes', 'HM', ' Hilde.Maes@ElectroBertels.be ');

        Livewire::test(CreateBertelsUser::class)
            ->fillForm(['account_type' => 'internal', 'cafca_login' => 'HM'])
            ->assertFormSet(['name' => 'Hilde Maes', 'email' => 'hilde.maes@electrobertels.be', 'employee_id' => null])
            ->assertFormFieldIsEnabled('email')
            ->fillForm(['cafca_login' => null])
            ->assertFormSet(['name' => '', 'email' => null]);
    }

    // S2: the employee is optional when a CAFCA user is chosen, required otherwise
    public function test_the_employee_field_is_optional_only_with_a_cafca_user(): void
    {
        Livewire::test(CreateBertelsUser::class)
            ->assertFormFieldExists('employee_id', fn (Select $s): bool => $s->isRequired())
            ->fillForm(['cafca_login' => 'HM'])
            ->assertFormFieldExists('employee_id', fn (Select $s): bool => ! $s->isRequired());
    }

    // S2/S3/S5: corporate e-mail → Microsoft account, no activation mail
    public function test_create_with_only_a_cafca_user_and_corporate_email_is_a_microsoft_account(): void
    {
        $this->cafcaUser(1, 'Hilde Maes', 'HM', 'hilde.maes@electrobertels.be');

        $this->create([
            'cafca_login' => 'HM',
            'email' => 'Hilde.Maes@ElectroBertels.be',
            'role_ids' => [$this->roleId('seller'), $this->roleId('warehouse_worker')],
        ])->assertHasNoFormErrors();

        $user = User::where('email', 'hilde.maes@electrobertels.be')->firstOrFail();
        $this->assertSame('Hilde Maes', $user->name);
        $this->assertSame('HM', $user->cafca_login);
        $this->assertNull($user->bertels_employee_id);
        $this->assertNull($user->employee_id);
        $this->assertSame($this->bertels->id, $user->organization_id);
        $this->assertNull($user->password);
        $this->assertEqualsCanonicalizing(['seller', 'warehouse_worker'], $user->getRoleNames()->all());
        Notification::assertNothingSent();
    }

    // S3/S5: non-corporate e-mail → local account + activation mail
    public function test_create_with_only_a_cafca_user_and_another_domain_gets_the_activation_email(): void
    {
        $this->cafcaUser(1, 'Piet Pols', 'PP', 'piet@gmail.com');

        $this->create(['cafca_login' => 'PP', 'email' => 'piet@gmail.com'])->assertHasNoFormErrors();

        $user = User::where('email', 'piet@gmail.com')->firstOrFail();
        $this->assertSame('Piet Pols', $user->name);
        $this->assertSame('PP', $user->cafca_login);
        $this->assertNull($user->bertels_employee_id);
        $this->assertSame($this->bertels->id, $user->organization_id);
        $this->assertNull($user->password);
        Notification::assertSentToTimes($user, AccountActivationNotification::class, 1);
    }

    // S2/S5: neither employee nor CAFCA user
    public function test_neither_employee_nor_cafca_user_is_refused(): void
    {
        $before = User::count();

        $this->create(['email' => 'nobody@electrobertels.be'])->assertHasFormErrors(['employee_id']);
        $this->create(['employee_id' => null, 'cafca_login' => '', 'email' => 'nobody@electrobertels.be'])->assertHasFormErrors(['employee_id']);

        $this->assertSame($before, User::count());
        Notification::assertNothingSent();
    }

    // S3/S5: the CAFCA user is re-checked server-side
    public function test_unavailable_linked_inactive_or_shared_cafca_users_are_refused(): void
    {
        $this->cafcaUser(1, 'Old One', 'OLD', 'old@electrobertels.be', false);
        $this->cafcaUser(2, 'Taken One', 'TK', 'tk@electrobertels.be');
        $this->cafcaUser(3, 'Dup A', 'DUP');
        $this->cafcaUser(4, 'Dup B', 'DUP');
        $this->bertelsFixtureUser($this->bertels, ['email' => 'taken@electrobertels.be', 'cafca_login' => 'TK']);
        $before = User::count();

        foreach (['OLD', 'TK', 'DUP', 'NOPE'] as $login) {
            $this->create(['cafca_login' => $login, 'email' => 'new@electrobertels.be'])
                ->assertHasFormErrors(['cafca_login']);
        }

        $this->assertSame($before, User::count());
        Notification::assertNothingSent();
    }

    // S3: no employee and no name in CAFCASYSTEM → refused
    public function test_a_cafca_user_without_a_name_is_refused(): void
    {
        $this->cafcaUser(1, '  ', 'NN', 'nn@electrobertels.be');
        $before = User::count();

        $this->create(['cafca_login' => 'NN', 'email' => 'nn@electrobertels.be'])->assertHasFormErrors(['cafca_login']);

        $this->assertSame($before, User::count());
    }

    // S3: e-mail, roles and forged fields keep their guarantees
    public function test_email_roles_and_forged_fields_are_still_enforced(): void
    {
        $this->cafcaUser(1, 'Hilde Maes', 'HM', 'hilde.maes@electrobertels.be');
        $this->bertelsFixtureUser($this->bertels, ['email' => 'taken@electrobertels.be']);
        $before = User::count();

        foreach ([null, 'nope', ' TAKEN@electrobertels.be '] as $email) {
            $this->create(['cafca_login' => 'HM', 'email' => $email])->assertHasFormErrors(['email']);
        }
        $this->create(['cafca_login' => 'HM', 'email' => 'hilde.maes@electrobertels.be', 'role_ids' => []])
            ->assertHasFormErrors(['role_ids']);
        $this->create(['cafca_login' => 'HM', 'email' => 'hilde.maes@electrobertels.be', 'role_ids' => [$this->roleId('super_admin')]])
            ->assertHasFormErrors();
        $this->assertSame($before, User::count());

        $this->create([
            'cafca_login' => 'HM',
            'email' => 'hilde.maes@electrobertels.be',
            'name' => 'Forged Name',
            'password' => 'forged-password',
            'organization_id' => 999,
        ])->assertHasNoFormErrors();

        $user = User::where('email', 'hilde.maes@electrobertels.be')->firstOrFail();
        $this->assertSame('Hilde Maes', $user->name);
        $this->assertNull($user->password);
        $this->assertSame($this->bertels->id, $user->organization_id);
    }

    // S2: with an employee nothing changes — the name stays the employee's, the CAFCA user is optional
    public function test_with_an_employee_the_name_is_the_employees_and_the_cafca_user_stays_optional(): void
    {
        BertelsMirrorEmployee::create(['id' => 1, 'name' => 'Emma Employee', 'email' => null, 'fl_active' => true]);
        $this->cafcaUser(1, 'Different Name', 'DN', 'dn@electrobertels.be');

        $this->create(['employee_id' => 1, 'cafca_login' => 'DN', 'email' => 'emma@electrobertels.be'])->assertHasNoFormErrors();

        $user = User::where('email', 'emma@electrobertels.be')->firstOrFail();
        $this->assertSame('Emma Employee', $user->name);
        $this->assertSame(1, $user->bertels_employee_id);
        $this->assertSame('DN', $user->cafca_login);
    }

    // S4: a user without employee can be edited and keeps a working CAFCA user select
    public function test_a_user_without_employee_can_be_edited_and_relinked(): void
    {
        $this->cafcaUser(1, 'Hilde Maes', 'HM', 'hilde.maes@electrobertels.be');
        $this->cafcaUser(2, 'Piet Pols', 'PP', 'pp@electrobertels.be');
        $user = $this->bertelsFixtureUser($this->bertels, ['email' => 'hilde.maes@electrobertels.be', 'cafca_login' => 'HM', 'bertels_employee_id' => null]);
        $options = [];

        Livewire::test(EditBertelsUser::class, ['record' => $user->getKey()])
            ->assertFormSet(['cafca_login' => 'HM'])
            ->assertFormFieldExists('cafca_login', 'form', function (Select $s) use (&$options): bool {
                $options = $s->getOptions();

                return true;
            })
            ->fillForm(['cafca_login' => 'PP'])->call('save')->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(['HM', 'PP'], array_map('strval', array_keys($options)));
        $user->refresh();
        $this->assertSame('PP', $user->cafca_login);
        $this->assertNull($user->bertels_employee_id);
    }
}
