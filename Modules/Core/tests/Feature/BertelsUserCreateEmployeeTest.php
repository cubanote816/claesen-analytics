<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use App\Filament\Bertels\Resources\Users\BertelsUserResource;
use App\Filament\Bertels\Resources\Users\Pages\CreateBertelsUser;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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

    // S4
    public function test_the_employee_list_only_has_active_electro_bertels_employees_without_a_user(): void
    {
        $free = $this->mirror(1, 'Free Bertels', 'free@electrobertels.be');
        $this->mirror(2, 'Mixed Case', 'Mixed.Case@ElectroBertels.be');
        $this->mirror(3, 'Inactive', 'inactive@electrobertels.be', false);
        $this->mirror(4, 'Other Domain', 'someone@gmail.com');
        $this->mirror(5, 'Claesen Domain', 'someone@claesen-verlichting.be');
        $this->mirror(6, 'No Email', null);
        $this->mirror(7, 'Blank Email', '');
        $enabled = $this->mirror(8, 'Already Enabled', 'enabled@electrobertels.be');
        $this->bertelsFixtureUser($this->bertels, ['email' => 'ENABLED@electrobertels.be']);
        $this->mirror(9, 'Has Claesen Account', 'claesen.user@electrobertels.be');
        $this->claesenUser(['email' => 'claesen.user@electrobertels.be']);

        $options = $this->selectOptions(CreateBertelsUser::class, 'employee_id');

        $this->assertEqualsCanonicalizing([1, 2], array_map('intval', array_keys($options)));
        $this->assertSame('Free Bertels', $options[$free->id]);
        $this->assertNotContains('Already Enabled', $options);
        $this->assertArrayNotHasKey($enabled->id, $options);
    }

    // S4
    public function test_choosing_an_employee_fills_the_email_like_claesen(): void
    {
        $this->mirror(1, 'Free Bertels', 'free@electrobertels.be');

        Livewire::test(CreateBertelsUser::class)
            ->fillForm(['account_type' => 'internal', 'employee_id' => 1])
            ->assertFormSet(['email' => 'free@electrobertels.be']);
    }

    // S3, S4, S5
    public function test_creating_from_an_employee_makes_a_microsoft_account_in_bertels(): void
    {
        $this->mirror(1, 'Free Bertels', 'Free@ElectroBertels.be');

        Livewire::test(CreateBertelsUser::class)
            ->fillForm([
                'account_type' => 'internal',
                'employee_id' => 1,
                'role_ids' => [$this->roleId('seller'), $this->roleId('warehouse_worker')],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'free@electrobertels.be')->firstOrFail();
        $this->assertSame('Free Bertels', $user->name);
        $this->assertSame($this->bertels->id, $user->organization_id);
        $this->assertNull($user->employee_id);
        $this->assertNull($user->password);
        $this->assertEqualsCanonicalizing(['seller', 'warehouse_worker'], $user->getRoleNames()->all());
        Notification::assertNothingSent();

        // Enabled now: it leaves the list.
        $this->assertSame([], $this->selectOptions(CreateBertelsUser::class, 'employee_id'));
    }

    // S4: forged employee ids are refused server-side, nothing is created.
    public function test_the_server_refuses_employees_the_list_would_not_offer(): void
    {
        $this->mirror(3, 'Inactive', 'inactive@electrobertels.be', false);
        $this->mirror(4, 'Other Domain', 'someone@gmail.com');
        $this->mirror(8, 'Already Enabled', 'enabled@electrobertels.be');
        $this->bertelsFixtureUser($this->bertels, ['email' => 'enabled@electrobertels.be']);
        $before = User::count();

        foreach ([3, 4, 8, 999] as $id) {
            Livewire::test(CreateBertelsUser::class)
                ->fillForm(['account_type' => 'internal', 'employee_id' => $id, 'role_ids' => [$this->roleId('seller')]])
                ->call('create')
                ->assertHasFormErrors(['employee_id']);
        }

        $this->assertSame($before, User::count());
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
