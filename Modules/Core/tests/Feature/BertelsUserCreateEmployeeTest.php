<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use App\Filament\Bertels\Resources\Users\BertelsUserResource;
use App\Filament\Bertels\Resources\Users\Pages\CreateBertelsUser;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Cafca\Models\Employee;
use Modules\Core\Filament\Resources\Users\Pages\CreateUser;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Core\Notifications\AccountActivationNotification;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * KNX-84 (S2-S6): /bertels/users/create works like Claesen's /users/create — same Account type
 * methods, and "Internal employee" lists the Electro Bertels employees (BertelsCafca mirror)
 * with an @electrobertels.be address that have no user yet.
 */
final class BertelsUserCreateEmployeeTest extends TestCase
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

    private function mirror(int $id, string $name, ?string $email, bool $active = true): BertelsMirrorEmployee
    {
        return BertelsMirrorEmployee::create(['id' => $id, 'name' => $name, 'email' => $email, 'fl_active' => $active]);
    }

    private function roleId(string $name): int
    {
        return Role::findByName($name, 'web')->id;
    }

    /** @return array<int|string, string> the options of a Select in the create form */
    private function selectOptions(string $page, string $field, array $state = []): array
    {
        $options = [];
        Livewire::test($page)
            ->fillForm($state)
            ->assertFormFieldExists($field, 'form', function (Select $select) use (&$options): bool {
                $options = $select->getOptions();

                return true;
            });

        return $options;
    }

    // S3
    public function test_the_account_types_are_claesens_internal_and_external_methods(): void
    {
        $types = $this->selectOptions(CreateBertelsUser::class, 'account_type');

        $this->assertSame(['internal', 'external'], array_keys($types));
        $this->assertSame('Internal employee', $types['internal']);
        $this->assertSame('External worker (not in Cafca)', $types['external']);

        Livewire::test(CreateBertelsUser::class)
            ->assertFormSet(['account_type' => 'internal'])
            ->assertFormFieldIsVisible('employee_id')
            ->assertFormFieldIsHidden('external_name')
            ->fillForm(['account_type' => 'external'])
            ->assertFormFieldIsHidden('employee_id')
            ->assertFormFieldIsVisible('external_name')
            ->assertFormFieldIsVisible('external_email');
    }

    // S7
    public function test_the_employee_list_has_active_unlinked_employees_whatever_their_email(): void
    {
        $this->mirror(1, 'Free Bertels', 'free@electrobertels.be');
        $this->mirror(2, 'Personal Mail', 'someone@gmail.com');
        $this->mirror(3, 'No Email', null);
        $this->mirror(4, 'Blank Email', '');
        $this->mirror(5, 'Inactive', 'inactive@electrobertels.be', false);
        $this->mirror(6, 'Already Linked', null);
        $this->bertelsFixtureUser($this->bertels, ['email' => 'linked@electrobertels.be', 'bertels_employee_id' => 6]);
        BertelsMirrorEmployee::query()->whereKey(2)->update(['specialty' => 'Elektricien']);

        $options = $this->selectOptions(CreateBertelsUser::class, 'employee_id');

        $this->assertEqualsCanonicalizing([1, 2, 3, 4], array_map('intval', array_keys($options)));
        $this->assertSame('Free Bertels', $options[1]);
        $this->assertSame('Personal Mail · Elektricien', $options[2]);
        $this->assertSame(['Blank Email', 'Free Bertels', 'No Email', 'Personal Mail · Elektricien'], array_values($options));
    }

    // S7
    // S8: like Claesen, choosing an employee fills the e-mail CAFCA has (editable)
    public function test_choosing_an_employee_fills_the_name_and_the_email_from_cafca(): void
    {
        $this->mirror(1, 'Free Bertels', ' Free@Gmail.com ');
        $this->mirror(2, 'No Mail', null);

        Livewire::test(CreateBertelsUser::class)
            ->fillForm(['account_type' => 'internal', 'employee_id' => 2])
            ->assertFormSet(['name' => 'No Mail', 'email' => null]);

        Livewire::test(CreateBertelsUser::class)
            ->fillForm(['account_type' => 'internal', 'employee_id' => 1])
            ->assertFormSet(['name' => 'Free Bertels', 'email' => 'free@gmail.com'])
            ->assertFormFieldIsVisible('email')
            ->assertFormFieldIsEnabled('email')
            ->assertFormFieldIsDisabled('name');
    }

    // S7
    public function test_the_internal_email_is_required_valid_and_unique(): void
    {
        $this->mirror(1, 'Free Bertels', null);
        $this->bertelsFixtureUser($this->bertels, ['email' => 'taken@electrobertels.be']);
        $before = User::count();
        $base = ['account_type' => 'internal', 'employee_id' => 1, 'role_ids' => [$this->roleId('seller')]];

        foreach ([null, '', 'nope', 'TAKEN@ElectroBertels.be', ' taken@electrobertels.be '] as $email) {
            Livewire::test(CreateBertelsUser::class)
                ->fillForm($base + ['email' => $email])
                ->call('create')
                ->assertHasFormErrors(['email']);
        }

        $this->assertSame($before, User::count());
        $this->assertNull(User::where('name', 'Free Bertels')->first());
    }

    // S3, S4, S5, S7
    public function test_creating_from_an_employee_links_it_and_makes_a_microsoft_account_in_bertels(): void
    {
        $this->mirror(1, 'Free Bertels', 'old@gmail.com');

        Livewire::test(CreateBertelsUser::class)
            ->fillForm([
                'account_type' => 'internal',
                'employee_id' => 1,
                'email' => '  Free.Bertels@ElectroBertels.be ',
                'role_ids' => [$this->roleId('seller'), $this->roleId('warehouse_worker')],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'free.bertels@electrobertels.be')->firstOrFail();
        $this->assertSame('Free Bertels', $user->name);
        $this->assertSame(1, $user->bertels_employee_id);
        $this->assertSame($this->bertels->id, $user->organization_id);
        $this->assertNull($user->employee_id);
        $this->assertNull($user->password);
        $this->assertEqualsCanonicalizing(['seller', 'warehouse_worker'], $user->getRoleNames()->all());
        Notification::assertNothingSent();

        // Linked now: it leaves the list.
        $this->assertSame([], $this->selectOptions(CreateBertelsUser::class, 'employee_id'));
    }

    // S8 (user: "Precargar y aceptar el email de CAFCA tal cual"): a personal CAFCA e-mail is a
    // local account with the activation e-mail; it cannot use the warehouse app (Microsoft only).
    public function test_an_employee_with_a_personal_email_gets_a_local_account_and_the_activation_email(): void
    {
        $this->mirror(1, 'Piet Persoonlijk', 'piet@gmail.com');

        Livewire::test(CreateBertelsUser::class)
            ->fillForm(['account_type' => 'internal', 'employee_id' => 1, 'role_ids' => [$this->roleId('warehouse_worker')]])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'piet@gmail.com')->firstOrFail();
        $this->assertSame(1, $user->bertels_employee_id);
        $this->assertSame($this->bertels->id, $user->organization_id);
        Notification::assertSentToTimes($user, AccountActivationNotification::class, 1);
        $this->assertSame([], $this->selectOptions(CreateBertelsUser::class, 'employee_id'));
    }

    // S7: forged employee ids are refused server-side, nothing is created.
    public function test_the_server_refuses_employees_the_list_would_not_offer(): void
    {
        $this->mirror(3, 'Inactive', null, false);
        $this->mirror(8, 'Already Linked', null);
        $this->bertelsFixtureUser($this->bertels, ['email' => 'enabled@electrobertels.be', 'bertels_employee_id' => 8]);
        $before = User::count();

        foreach ([3, 8, 999] as $id) {
            Livewire::test(CreateBertelsUser::class)
                ->fillForm(['account_type' => 'internal', 'employee_id' => $id, 'email' => 'new@electrobertels.be', 'role_ids' => [$this->roleId('seller')]])
                ->call('create')
                ->assertHasFormErrors(['employee_id']);
        }

        $this->assertSame($before, User::count());
    }

    // S7: the migration is additive and reversible.
    public function test_the_employee_link_column_is_nullable_unique_and_reversible(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'bertels_employee_id'));
        $this->bertelsFixtureUser($this->bertels, ['email' => 'a@electrobertels.be', 'bertels_employee_id' => 5]);
        $this->bertelsFixtureUser($this->bertels, ['email' => 'b@electrobertels.be']);
        $this->bertelsFixtureUser($this->bertels, ['email' => 'c@electrobertels.be']);

        try {
            $this->bertelsFixtureUser($this->bertels, ['email' => 'd@electrobertels.be', 'bertels_employee_id' => 5]);
            $this->fail('A second user linked to the same employee must be refused.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $migration = require base_path('database/migrations/2026_12_23_130000_add_bertels_employee_id_to_users_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'bertels_employee_id'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('users', 'bertels_employee_id'));
    }

    // S3 (kept): the external method is a local account with the activation e-mail.
    public function test_an_external_worker_is_a_local_account_with_the_activation_email(): void
    {
        Livewire::test(CreateBertelsUser::class)
            ->fillForm([
                'account_type' => 'external',
                'external_name' => 'Luc Local',
                'external_email' => 'Luc@gmail.com',
                'role_ids' => [$this->roleId('viewer')],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'luc@gmail.com')->firstOrFail();
        $this->assertSame($this->bertels->id, $user->organization_id);
        $this->assertNull($user->employee_id);
        Notification::assertSentToTimes($user, AccountActivationNotification::class, 1);
    }

    // S3: an @electrobertels.be address must go through Internal employee.
    public function test_an_external_worker_cannot_use_the_corporate_domain(): void
    {
        $before = User::count();

        Livewire::test(CreateBertelsUser::class)
            ->fillForm([
                'account_type' => 'external',
                'external_name' => 'Luc Local',
                'external_email' => 'luc@electrobertels.be',
                'role_ids' => [$this->roleId('viewer')],
            ])
            ->call('create')
            ->assertHasFormErrors(['external_email']);

        $this->assertSame($before, User::count());
    }

    // S5
    public function test_the_new_roles_are_offered_with_their_labels(): void
    {
        $options = BertelsUserResource::assignableRoleOptions();

        $this->assertSame('Seller', $options[$this->roleId('seller')]);
        $this->assertSame('Warehouse worker', $options[$this->roleId('warehouse_worker')]);

        app()->setLocale('nl');
        $options = BertelsUserResource::assignableRoleOptions();
        $this->assertSame('Verkoper', $options[$this->roleId('seller')]);
        $this->assertSame('Magazijnier', $options[$this->roleId('warehouse_worker')]);
    }

    // S6: Claesen's form is untouched by the Bertels work.
    public function test_claesens_create_form_is_unchanged(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->mirror(1, 'Free Bertels', 'free@electrobertels.be');
        Employee::create(['id' => 'EMP-0001', 'name' => 'Claesen Person', 'email' => 'person@claesen-verlichting.be', 'fl_active' => true]);

        $types = $this->selectOptions(CreateUser::class, 'account_type');
        $this->assertSame(['internal', 'external', 'client'], array_keys($types));
        $this->assertSame(['EMP-0001' => 'Claesen Person'], $this->selectOptions(CreateUser::class, 'employee_id'));
    }
}
