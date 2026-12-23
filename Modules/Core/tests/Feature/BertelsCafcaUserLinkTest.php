<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use App\Filament\Bertels\Resources\Users\Pages\CreateBertelsUser;
use App\Filament\Bertels\Resources\Users\Pages\EditBertelsUser;
use App\Filament\Bertels\Resources\Users\Pages\ListBertelsUsers;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * KNX-86 S3/S4: the "CAFCA user" select of the Bertels user form (create and edit) links a user
 * to a CAFCASYSTEM login (`users.cafca_login`), from the mirror of CAFCASYSTEM.CAFCA.[user].
 */
final class BertelsCafcaUserLinkTest extends TestCase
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

    private function employee(int $id, string $name, ?string $email = null, bool $active = true): void
    {
        BertelsMirrorEmployee::create(['id' => $id, 'name' => $name, 'email' => $email, 'fl_active' => $active]);
    }

    private function cafcaUser(int $id, string $name, string $login, ?string $email = null, bool $active = true): void
    {
        BertelsMirrorCafcaUser::create(['id' => $id, 'name' => $name, 'login' => $login, 'email' => $email, 'fl_active' => $active]);
    }

    private function roleId(string $name): int
    {
        return Role::findByName($name, 'web')->id;
    }

    /** @return array<int|string, string> */
    private function cafcaOptions(string $page, array $state = [], array $params = []): array
    {
        $options = [];
        Livewire::test($page, $params)->fillForm($state)
            ->assertFormFieldExists('cafca_login', 'form', function (Select $select) use (&$options): bool {
                $options = $select->getOptions();

                return true;
            });

        return $options;
    }

    private function create(array $state)
    {
        return Livewire::test(CreateBertelsUser::class)
            ->fillForm($state + ['account_type' => 'internal', 'role_ids' => [$this->roleId('seller')]])
            ->call('create');
    }

    // S3
    public function test_the_select_lists_active_unlinked_cafca_users_labelled_name_login_email(): void
    {
        $this->cafcaUser(1, 'Hanne Gys', 'HG', 'h.gys@electrobertels.be');
        $this->cafcaUser(2, 'No Mail', 'NM', null);
        $this->cafcaUser(3, 'Old One', 'OLD', 'old@electrobertels.be', false);
        $this->cafcaUser(4, 'Taken One', 'TK', 'tk@electrobertels.be');
        $this->bertelsFixtureUser($this->bertels, ['email' => 'tk@electrobertels.be', 'cafca_login' => 'TK']);

        $options = $this->cafcaOptions(CreateBertelsUser::class);

        $this->assertSame(['HG', 'NM'], array_map('strval', array_keys($options)));
        $this->assertSame('Hanne Gys · HG · h.gys@electrobertels.be', $options['HG']);
        $this->assertSame('No Mail · NM', $options['NM']);
        Livewire::test(CreateBertelsUser::class)
            ->assertFormFieldExists('cafca_login', fn (Select $s): bool => $s->getLabel() === 'CAFCA user' && ! $s->isRequired());
    }

    // S3
    public function test_a_unique_name_word_match_is_preselected_ignoring_order_case_and_accents(): void
    {
        $this->employee(1, 'José  DE-Smet');
        $this->cafcaUser(1, 'de smet, jose', 'JDS', 'jds@electrobertels.be');
        $this->cafcaUser(2, 'Someone Else', 'SE', 'se@electrobertels.be');

        Livewire::test(CreateBertelsUser::class)
            ->fillForm(['account_type' => 'internal', 'employee_id' => 1])
            ->assertFormSet(['cafca_login' => 'JDS', 'email' => 'jds@electrobertels.be']);
    }

    // S3
    public function test_ambiguous_or_no_match_leaves_the_select_empty_and_the_email_is_the_employees(): void
    {
        $this->employee(1, 'Twin Name', 'twin@gmail.com');
        $this->employee(2, 'Nobody Here', 'nobody@gmail.com');
        $this->employee(3, 'Taken Person', 'taken@gmail.com');
        $this->cafcaUser(1, 'Name Twin', 'T1', 't1@electrobertels.be');
        $this->cafcaUser(2, 'Twin Name', 'T2', 't2@electrobertels.be');
        $this->cafcaUser(3, 'Taken Person', 'TP', 'tp@electrobertels.be', false);

        foreach ([[1, 'twin@gmail.com'], [2, 'nobody@gmail.com'], [3, 'taken@gmail.com']] as [$id, $email]) {
            Livewire::test(CreateBertelsUser::class)
                ->fillForm(['account_type' => 'internal', 'employee_id' => $id])
                ->assertFormSet(['cafca_login' => null, 'email' => $email]);
        }
    }

    // S3: both e-mails are shown, the email is prefilled with the corporate one when chosen by hand
    public function test_both_emails_are_shown_and_choosing_a_cafca_user_prefills_the_corporate_email(): void
    {
        $this->employee(1, 'Hanne G', 'hanne@gmail.com');
        $this->cafcaUser(1, 'Hanne Gys', 'HG', 'H.Gys@electrobertels.be');
        $hint = null;

        $page = Livewire::test(CreateBertelsUser::class)
            ->fillForm(['account_type' => 'internal', 'employee_id' => 1])
            ->assertFormSet(['cafca_login' => null, 'email' => 'hanne@gmail.com'])
            ->fillForm(['cafca_login' => 'HG'])
            ->assertFormSet(['email' => 'h.gys@electrobertels.be'])
            ->assertFormFieldExists('cafca_login', function (Select $s) use (&$hint): bool {
                $hint = (string) $s->getChildSchema($s::BELOW_CONTENT_SCHEMA_KEY)?->getComponents()[0]?->getContent();

                return true;
            });
        $this->assertStringContainsString('hanne@gmail.com', $hint);
        $this->assertStringContainsString('h.gys@electrobertels.be', $hint);

        $page->fillForm(['cafca_login' => null])->assertFormSet(['email' => 'hanne@gmail.com']);
    }

    // S3, S4
    public function test_create_stores_the_linked_login_and_the_user_leaves_the_list(): void
    {
        $this->employee(1, 'Hanne Gys', 'hanne@gmail.com');
        $this->cafcaUser(1, 'Hanne Gys', 'HG', 'h.gys@electrobertels.be');

        $this->create(['employee_id' => 1, 'cafca_login' => 'HG', 'email' => 'h.gys@electrobertels.be'])->assertHasNoFormErrors();

        $user = User::where('email', 'h.gys@electrobertels.be')->firstOrFail();
        $this->assertSame('HG', $user->cafca_login);
        $this->assertSame(1, $user->bertels_employee_id);
        $this->assertSame([], $this->cafcaOptions(CreateBertelsUser::class));
    }

    // S3: optional
    public function test_create_without_a_cafca_user_stores_a_null_login(): void
    {
        $this->employee(1, 'Hanne Gys', 'hanne@electrobertels.be');

        $this->create(['employee_id' => 1, 'cafca_login' => null, 'email' => 'hanne@electrobertels.be'])->assertHasNoFormErrors();

        $this->assertNull(User::where('email', 'hanne@electrobertels.be')->firstOrFail()->cafca_login);
    }

    // S3: server-side re-check
    public function test_forged_inactive_unknown_or_linked_logins_are_refused_and_nothing_is_created(): void
    {
        $this->employee(1, 'Hanne Gys');
        $this->cafcaUser(1, 'Old One', 'OLD', null, false);
        $this->cafcaUser(2, 'Taken One', 'TK', null);
        $this->cafcaUser(3, 'Dup A', 'DUP');
        $this->cafcaUser(4, 'Dup B', 'DUP');
        $this->bertelsFixtureUser($this->bertels, ['email' => 'tk@electrobertels.be', 'cafca_login' => 'TK']);
        $before = User::count();

        foreach (['OLD', 'TK', 'NOPE', 'DUP'] as $login) {
            $this->create(['employee_id' => 1, 'cafca_login' => $login, 'email' => 'new@electrobertels.be'])
                ->assertHasFormErrors(['cafca_login']);
        }

        $this->assertSame($before, User::count());
    }

    // S3 edit
    public function test_edit_links_changes_and_clears_the_login(): void
    {
        $this->cafcaUser(1, 'Hanne Gys', 'HG', 'h@electrobertels.be');
        $this->cafcaUser(2, 'Piet Pols', 'PP', 'p@electrobertels.be');
        $user = $this->bertelsFixtureUser($this->bertels, ['email' => 'h@electrobertels.be', 'cafca_login' => 'HG']);

        // its own login stays offered, the others are the unlinked ones
        $this->assertEqualsCanonicalizing(['HG', 'PP'], array_map('strval', array_keys($this->cafcaOptions(EditBertelsUser::class, [], ['record' => $user->getKey()]))));

        Livewire::test(EditBertelsUser::class, ['record' => $user->getKey()])
            ->assertFormSet(['cafca_login' => 'HG'])
            ->fillForm(['cafca_login' => 'PP'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('PP', $user->fresh()->cafca_login);

        Livewire::test(EditBertelsUser::class, ['record' => $user->getKey()])
            ->fillForm(['cafca_login' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($user->fresh()->cafca_login);
    }

    // S3 edit: server-side re-check
    public function test_edit_refuses_inactive_linked_or_forged_logins(): void
    {
        $this->cafcaUser(1, 'Old One', 'OLD', null, false);
        $this->cafcaUser(2, 'Taken One', 'TK');
        $this->bertelsFixtureUser($this->bertels, ['email' => 'tk@electrobertels.be', 'cafca_login' => 'TK']);
        $user = $this->bertelsFixtureUser($this->bertels, ['email' => 'x@electrobertels.be']);

        foreach (['OLD', 'TK', 'NOPE'] as $login) {
            Livewire::test(EditBertelsUser::class, ['record' => $user->getKey()])
                ->fillForm(['cafca_login' => $login])->call('save')->assertHasFormErrors(['cafca_login']);
        }

        $this->assertNull($user->fresh()->cafca_login);
    }

    // S4
    public function test_the_login_column_is_nullable_unique_and_reversible(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'cafca_login'));
        $this->bertelsFixtureUser($this->bertels, ['email' => 'a@electrobertels.be', 'cafca_login' => 'HG']);
        $this->bertelsFixtureUser($this->bertels, ['email' => 'b@electrobertels.be']);
        $this->bertelsFixtureUser($this->bertels, ['email' => 'c@electrobertels.be']);

        try {
            $this->bertelsFixtureUser($this->bertels, ['email' => 'd@electrobertels.be', 'cafca_login' => 'HG']);
            $this->fail('A second user with the same login must be refused.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $migration = require base_path('database/migrations/2026_12_23_140000_add_cafca_login_to_users_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'cafca_login'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('users', 'cafca_login'));
    }

    // S3: the list
    public function test_the_users_table_shows_the_cafca_login(): void
    {
        $user = $this->bertelsFixtureUser($this->bertels, ['email' => 'a@electrobertels.be', 'cafca_login' => 'HG']);
        $other = $this->bertelsFixtureUser($this->bertels, ['email' => 'b@electrobertels.be']);

        Livewire::test(ListBertelsUsers::class)
            ->assertTableColumnExists('cafca_login')
            ->assertTableColumnStateSet('cafca_login', 'HG', $user)
            ->assertTableColumnStateSet('cafca_login', null, $other);
    }
}
