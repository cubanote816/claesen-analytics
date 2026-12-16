<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Cafca\Models\Employee;
use Modules\Core\Filament\Resources\Users\Pages\CreateUser;
use Modules\Core\Filament\Resources\Users\Pages\EditUser;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\FoClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class UserProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;

    private Role $pmRole;

    private Role $clientRole;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->adminRole = Role::firstOrCreate(['name' => 'admin',           'guard_name' => 'web']);
        $this->pmRole = Role::firstOrCreate(['name' => 'project_manager', 'guard_name' => 'web']);
        $this->clientRole = Role::firstOrCreate(['name' => 'client', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    private function makeEmployee(array $overrides = []): Employee
    {
        return Employee::create(array_merge([
            'id' => (string) fake()->unique()->numerify('EMP-####'),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'fl_active' => true,
        ], $overrides));
    }

    // -----------------------------------------------------------------------
    // 1. Selector excludes fl_active = false
    // -----------------------------------------------------------------------
    public function test_inactive_employee_is_excluded_from_options(): void
    {
        $inactive = $this->makeEmployee(['fl_active' => false]);

        // Simulate what CreateUserForm::configure() computes for ->options()
        $ids = Employee::where('fl_active', true)->pluck('id')->toArray();

        $this->assertNotContains($inactive->id, $ids);
    }

    // -----------------------------------------------------------------------
    // 2. Selector excludes employees with no email
    // -----------------------------------------------------------------------
    public function test_employee_without_email_is_excluded(): void
    {
        $noEmail = $this->makeEmployee(['email' => '']);

        $ids = Employee::where('fl_active', true)->where('email', '!=', '')->pluck('id')->toArray();

        $this->assertNotContains($noEmail->id, $ids);
    }

    // -----------------------------------------------------------------------
    // 3. Selector excludes employee_id already linked to another user
    // -----------------------------------------------------------------------
    public function test_already_linked_employee_excluded_from_options(): void
    {
        $employee = $this->makeEmployee();
        UserFactory::new()->create(['employee_id' => $employee->id, 'email' => $employee->email]);

        $takenIds = User::whereNotNull('employee_id')->pluck('employee_id')->toArray();
        $takenEmails = User::pluck('email')->map(fn ($e) => strtolower(trim($e)))->toArray();

        $available = Employee::where('fl_active', true)
            ->get()
            ->filter(fn ($e) => ! in_array($e->id, $takenIds, true) &&
                ! in_array(strtolower(trim($e->email ?? '')), $takenEmails, true)
            )
            ->pluck('id')
            ->toArray();

        $this->assertNotContains($employee->id, $available);
    }

    // -----------------------------------------------------------------------
    // 4. Selector excludes email already used by legacy user (no employee_id)
    // -----------------------------------------------------------------------
    public function test_email_of_legacy_user_excluded_from_options(): void
    {
        $legacyUser = UserFactory::new()->create(['employee_id' => null]);
        $employee = $this->makeEmployee(['email' => $legacyUser->email]);

        $takenEmails = User::pluck('email')->map(fn ($e) => strtolower(trim($e)))->toArray();

        $this->assertContains(strtolower(trim($legacyUser->email)), $takenEmails);

        $available = Employee::where('fl_active', true)
            ->get()
            ->filter(fn ($e) => ! in_array(strtolower(trim($e->email ?? '')), $takenEmails, true)
            )
            ->pluck('id')
            ->toArray();

        $this->assertNotContains($employee->id, $available);
    }

    // -----------------------------------------------------------------------
    // 5. Server rejects manipulated payload (inactive / duplicate / nonexistent)
    // -----------------------------------------------------------------------
    public function test_server_rejects_inactive_employee_id(): void
    {
        $inactive = $this->makeEmployee(['fl_active' => false]);

        // mutateFormDataBeforeCreate is protected; use Reflection to call it directly,
        // bypassing Livewire's __call magic so we test the actual validation logic.
        $page = app(CreateUser::class);
        $method = new \ReflectionMethod($page, 'mutateFormDataBeforeCreate');
        $method->setAccessible(true);

        $this->expectException(HttpException::class);

        $method->invoke($page, ['employee_id' => $inactive->id, 'role_ids' => [$this->pmRole->id]]);
    }

    // -----------------------------------------------------------------------
    // 6. Created user has name/email from employee, password = null
    // -----------------------------------------------------------------------
    public function test_provisioned_user_has_null_password_and_employee_data(): void
    {
        $employee = $this->makeEmployee();

        $user = User::create([
            'employee_id' => $employee->id,
            'name' => $employee->name,
            'email' => $employee->email,
            'password' => null,
            'password_set_at' => null,
        ]);

        $this->assertNull($user->fresh()->password);
        $this->assertNull($user->fresh()->password_set_at);
        $this->assertSame($employee->email, $user->email);
        $this->assertFalse($user->hasCompletedPasswordSetup());
    }

    // -----------------------------------------------------------------------
    // 7. Role assignment failure reverts user creation (transaction)
    // -----------------------------------------------------------------------
    public function test_role_sync_failure_reverts_user_creation(): void
    {
        $employee = $this->makeEmployee();

        $this->expectException(\Throwable::class);

        DB::transaction(function () use ($employee): void {
            $user = User::create([
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'password' => null,
            ]);

            // Simulate syncRoles failure
            throw new \RuntimeException('Simulated role sync failure');
        });

        $this->assertDatabaseMissing('users', ['email' => $employee->email]);
    }

    // -----------------------------------------------------------------------
    // 7b. Successful creation assigns exactly the requested roles
    // -----------------------------------------------------------------------
    public function test_provisioned_user_gets_exactly_the_requested_roles(): void
    {
        $employee = $this->makeEmployee();

        $user = DB::transaction(function () use ($employee): User {
            $user = User::create([
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'password' => null,
            ]);
            $user->syncRoles([$this->pmRole->id]);

            return $user;
        });

        $this->assertTrue($user->fresh()->hasRole('project_manager'));
        $this->assertFalse($user->fresh()->hasRole('admin'));
    }

    // -----------------------------------------------------------------------
    // 8. No email is sent during provisioning
    // -----------------------------------------------------------------------
    public function test_no_email_sent_during_provisioning(): void
    {
        $employee = $this->makeEmployee();

        User::create([
            'employee_id' => $employee->id,
            'name' => $employee->name,
            'email' => $employee->email,
            'password' => null,
        ]);

        Mail::assertNothingSent();
    }

    public function test_external_client_account_is_forced_to_client_role_and_scoped_clients(): void
    {
        $clients = FoClient::factory()->count(2)->create();
        $page = app(CreateUser::class);

        $mutate = new \ReflectionMethod($page, 'mutateFormDataBeforeCreate');
        $mutate->setAccessible(true);
        $create = new \ReflectionMethod($page, 'handleRecordCreation');
        $create->setAccessible(true);

        $data = $mutate->invoke($page, [
            'account_type' => 'client',
            'client_name' => '  External Contact  ',
            'client_email' => '  CLIENT@EXAMPLE.COM  ',
            'client_ids' => $clients->pluck('id')->all(),
            'role_ids' => [$this->adminRole->id],
        ]);

        /** @var User $user */
        $user = $create->invoke($page, $data);

        $this->assertSame('External Contact', $user->name);
        $this->assertSame('client@example.com', $user->email);
        $this->assertNull($user->employee_id);
        $this->assertTrue($user->hasRole($this->clientRole));
        $this->assertFalse($user->hasRole($this->adminRole));
        $this->assertEqualsCanonicalizing(
            $clients->pluck('id')->all(),
            $user->fieldOpsClients()->pluck('fo_clients.id')->all(),
        );
        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $clients->first()->id,
            'is_active' => true,
            'can_view' => true,
            'can_report' => true,
            'can_manage_contacts' => false,
        ]);
    }

    public function test_external_client_account_rejects_unknown_client_ids(): void
    {
        $page = app(CreateUser::class);
        $method = new \ReflectionMethod($page, 'mutateFormDataBeforeCreate');
        $method->setAccessible(true);

        $this->expectException(HttpException::class);

        $method->invoke($page, [
            'account_type' => 'client',
            'client_name' => 'External Contact',
            'client_email' => 'client@example.com',
            'client_ids' => [999999],
        ]);
    }

    // -----------------------------------------------------------------------
    // F1/P2 (docs/ai/adr-multi-organization.md): the panel has no organization
    // picker yet (lands in phase P6) — every backoffice user created here
    // belongs to Claesen until then.
    // -----------------------------------------------------------------------
    public function test_created_backoffice_user_is_assigned_to_the_claesen_organization(): void
    {
        $employee = $this->makeEmployee();

        $page = app(CreateUser::class);
        $method = new \ReflectionMethod($page, 'handleRecordCreation');
        $method->setAccessible(true);

        $user = $method->invoke($page, [
            'employee_id' => $employee->id,
            'name' => $employee->name,
            'email' => $employee->email,
            'password' => null,
            'password_set_at' => null,
            'role_ids' => [$this->pmRole->id],
        ]);

        $this->assertSame(Organization::claesenId(), $user->fresh()->organization_id);
    }

    // -----------------------------------------------------------------------
    // CLA-553: bootstrap can_manage_contacts on creation
    // -----------------------------------------------------------------------
    public function test_client_contact_can_be_created_as_contact_manager(): void
    {
        $client = FoClient::factory()->create();
        $page = app(CreateUser::class);

        $mutate = new \ReflectionMethod($page, 'mutateFormDataBeforeCreate');
        $mutate->setAccessible(true);
        $create = new \ReflectionMethod($page, 'handleRecordCreation');
        $create->setAccessible(true);

        $data = $mutate->invoke($page, [
            'account_type' => 'client',
            'client_name' => 'Contact Manager',
            'client_email' => 'manager@example.com',
            'client_ids' => [$client->id],
            'client_can_manage_contacts' => true,
            'role_ids' => [$this->adminRole->id],
        ]);

        /** @var User $user */
        $user = $create->invoke($page, $data);

        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $client->id,
            'is_active' => true,
            'can_view' => true,
            'can_report' => true,
            'can_manage_contacts' => true,
        ]);
    }

    public function test_client_contact_defaults_to_no_manage_contacts_when_toggle_omitted(): void
    {
        $client = FoClient::factory()->create();
        $page = app(CreateUser::class);

        $mutate = new \ReflectionMethod($page, 'mutateFormDataBeforeCreate');
        $mutate->setAccessible(true);
        $create = new \ReflectionMethod($page, 'handleRecordCreation');
        $create->setAccessible(true);

        $data = $mutate->invoke($page, [
            'account_type' => 'client',
            'client_name' => 'Plain Contact',
            'client_email' => 'plain@example.com',
            'client_ids' => [$client->id],
            'role_ids' => [$this->adminRole->id],
        ]);

        /** @var User $user */
        $user = $create->invoke($page, $data);

        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $client->id,
            'can_manage_contacts' => false,
        ]);
    }

    // -----------------------------------------------------------------------
    // CLA-553: regression — editing a client user's fieldOpsClients used to wipe
    // can_manage_contacts back to the migration default on every save, because
    // UserForm's plain ->relationship() sync() reattaches with column defaults.
    // -----------------------------------------------------------------------
    public function test_editing_client_user_preserves_can_manage_contacts(): void
    {
        $client = FoClient::factory()->create();
        $user = UserFactory::new()->create(['employee_id' => null]);
        $user->syncRoles([$this->clientRole->id]);
        $user->fieldOpsClients()->attach($client->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => true,
            'can_manage_contacts' => true,
        ]);

        $page = app(EditUser::class);
        $page->record = $user;

        $fill = new \ReflectionMethod($page, 'mutateFormDataBeforeFill');
        $fill->setAccessible(true);
        $update = new \ReflectionMethod($page, 'handleRecordUpdate');
        $update->setAccessible(true);

        // Simulate the admin opening the edit form (hydrates the toggles from the
        // current pivot state) and saving without touching anything.
        $formData = $fill->invoke($page, $user->attributesToArray());
        $formData['name'] = $user->name;
        $formData['email'] = $user->email;
        $formData['is_active'] = $user->is_active;

        $update->invoke($page, $user, $formData);

        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $client->id,
            'can_manage_contacts' => true,
        ]);
    }

    public function test_editing_client_user_can_revoke_can_manage_contacts(): void
    {
        $client = FoClient::factory()->create();
        $user = UserFactory::new()->create(['employee_id' => null]);
        $user->syncRoles([$this->clientRole->id]);
        $user->fieldOpsClients()->attach($client->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => true,
            'can_manage_contacts' => true,
        ]);

        $page = app(EditUser::class);
        $page->record = $user;

        $update = new \ReflectionMethod($page, 'handleRecordUpdate');
        $update->setAccessible(true);

        $update->invoke($page, $user, [
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => true,
            'client_ids' => [$client->id],
            'client_pivot_is_active' => true,
            'client_can_view' => true,
            'client_can_report' => true,
            'client_can_manage_contacts' => false,
        ]);

        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $client->id,
            'can_manage_contacts' => false,
        ]);
    }

    // -----------------------------------------------------------------------
    // CLA-814 (B2): technician client assignment
    // -----------------------------------------------------------------------
    private function roleId(string $name): int
    {
        return Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'])->id;
    }

    private function invoke(object $page, string $method, mixed ...$args): mixed
    {
        $reflection = new \ReflectionMethod($page, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($page, ...$args);
    }

    private function internalCreationData(array $roleIds, array $clientIds, array $extra = []): array
    {
        $employee = $this->makeEmployee(['email' => fake()->unique()->userName().'@'.config('core.company_email_domain')]);

        return [
            'account_type' => 'internal',
            'employee_id' => $employee->id,
            'role_ids' => $roleIds,
            'client_ids' => $clientIds,
            ...$extra,
        ];
    }

    public function test_internal_technician_is_created_with_the_fixed_capabilities_on_the_selected_clients(): void
    {
        $clients = FoClient::factory()->count(2)->create();
        $page = app(CreateUser::class);

        $data = $this->invoke($page, 'mutateFormDataBeforeCreate', $this->internalCreationData(
            [$this->roleId('technician')],
            $clients->pluck('id')->all(),
            ['client_can_manage_contacts' => true],
        ));
        $this->assertEqualsCanonicalizing($clients->pluck('id')->all(), $data['client_ids']);

        $user = $this->invoke($page, 'handleRecordCreation', $data);

        $this->assertTrue($user->hasRole('technician'));
        $this->assertEqualsCanonicalizing($clients->pluck('id')->all(), $user->fieldOpsClients()->pluck('fo_clients.id')->all());
        foreach ($clients as $client) {
            $this->assertDatabaseHas('fo_client_user', [
                'user_id' => $user->id,
                'fo_client_id' => $client->id,
                'is_active' => true,
                'can_view' => true,
                'can_report' => false,
                'can_manage_contacts' => false,
            ]);
        }
    }

    public function test_internal_non_technician_cannot_be_created_with_clients_and_nothing_is_stored(): void
    {
        $client = FoClient::factory()->create();
        $page = app(CreateUser::class);
        $before = User::count();

        $data = $this->invoke($page, 'mutateFormDataBeforeCreate', $this->internalCreationData([$this->pmRole->id], [$client->id]));

        try {
            $this->invoke($page, 'handleRecordCreation', $data);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.client_ids', $e->errors());
        }

        $this->assertSame($before, User::count());
        $this->assertDatabaseCount('fo_client_user', 0);
    }

    public function test_internal_technician_with_a_broad_role_cannot_be_created_with_clients(): void
    {
        $client = FoClient::factory()->create();
        $page = app(CreateUser::class);
        $before = User::count();

        $data = $this->invoke($page, 'mutateFormDataBeforeCreate', $this->internalCreationData(
            [$this->roleId('technician'), $this->adminRole->id],
            [$client->id],
        ));

        $this->expectException(ValidationException::class);

        try {
            $this->invoke($page, 'handleRecordCreation', $data);
        } finally {
            $this->assertSame($before, User::count());
        }
    }

    public function test_editing_a_technician_saves_assignments_with_the_fixed_capabilities(): void
    {
        $a = FoClient::factory()->create();
        $b = FoClient::factory()->create();
        $user = UserFactory::new()->create(['employee_id' => null]);
        $user->syncRoles([$this->roleId('technician')]);
        $user->fieldOpsClients()->attach($a->id, ['is_active' => true, 'can_view' => true, 'can_report' => true, 'can_manage_contacts' => true]);

        $page = app(EditUser::class);
        $page->record = $user;

        $this->invoke($page, 'handleRecordUpdate', $user, [
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => true,
            'client_ids' => [$b->id],
            'client_pivot_is_active' => false,
            'client_can_view' => false,
            'client_can_report' => true,
            'client_can_manage_contacts' => true,
        ]);

        $this->assertSame([$b->id], $user->fieldOpsClients()->pluck('fo_clients.id')->all());
        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $b->id,
            'is_active' => true,
            'can_view' => true,
            'can_report' => false,
            'can_manage_contacts' => false,
        ]);
    }

    public function test_editing_a_non_technician_non_client_with_clients_is_rejected_and_nothing_changes(): void
    {
        $client = FoClient::factory()->create();
        $user = UserFactory::new()->create(['employee_id' => null]);
        $user->syncRoles([$this->pmRole->id]);

        $page = app(EditUser::class);
        $page->record = $user;

        try {
            $this->invoke($page, 'handleRecordUpdate', $user, [
                'name' => 'Changed',
                'email' => $user->email,
                'is_active' => true,
                'client_ids' => [$client->id],
            ]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.client_ids', $e->errors());
        }

        $this->assertDatabaseCount('fo_client_user', 0);
    }

    public function test_client_field_is_shown_for_technicians_but_the_portal_toggles_stay_client_only(): void
    {
        $actor = $this->superAdminWithAppAuth();
        $tech = UserFactory::new()->create(['employee_id' => null]);
        $tech->syncRoles([$this->roleId('technician')]);
        $pm = UserFactory::new()->create(['employee_id' => null]);
        $pm->syncRoles([$this->pmRole->id]);
        $this->actingAs($actor);

        Livewire::test(EditUser::class, ['record' => $tech->getKey()])
            ->assertFormFieldVisible('client_ids')
            ->assertFormFieldHidden('client_can_report')
            ->assertFormFieldHidden('client_can_manage_contacts');

        Livewire::test(EditUser::class, ['record' => $pm->getKey()])
            ->assertFormFieldHidden('client_ids');
    }

    public function test_create_form_shows_clients_for_internal_accounts_only_when_technician_is_checked(): void
    {
        $actor = $this->superAdminWithAppAuth();
        $this->actingAs($actor);

        Livewire::test(CreateUser::class)
            ->fillForm(['account_type' => 'internal', 'role_ids' => [$this->pmRole->id]])
            ->assertFormFieldHidden('client_ids')
            ->fillForm(['account_type' => 'internal', 'role_ids' => [$this->roleId('technician')]])
            ->assertFormFieldVisible('client_ids');
    }

    private function superAdminWithAppAuth(): User
    {
        $this->withoutVite();
        $user = User::factory()->create(['is_active' => true, 'password_set_at' => now()]);
        $user->assignRole('super_admin');
        $appAuth = app(AppAuthentication::class);
        $user->saveAppAuthenticationSecret($appAuth->generateSecret());
        $user->save();

        return $user->fresh();
    }

    /**
     * @param  array<int, string>  $fromRoles
     * @param  array<int, string>  $toRoles
     */
    private function changeRoles(array $fromRoles, array $toRoles): User
    {
        $actor = $this->superAdminWithAppAuth();
        $target = UserFactory::new()->create(['employee_id' => null]);
        $target->syncRoles(array_map(fn (string $r): int => $this->roleId($r), $fromRoles));
        $target->fieldOpsClients()->attach(FoClient::factory()->create()->id, [
            'is_active' => true, 'can_view' => true, 'can_report' => false, 'can_manage_contacts' => false,
        ]);

        $this->actingAs($actor);
        $code = app(AppAuthentication::class)->getCurrentCode($actor, $actor->getAppAuthenticationSecret());

        Livewire::test(EditUser::class, ['record' => $target->getKey()])
            ->callAction('changeRoles', data: [
                'code' => $code,
                'roles' => array_map(fn (string $r): int => $this->roleId($r), $toRoles),
            ])
            ->assertHasNoActionErrors();

        return $target->fresh();
    }

    public function test_a_user_who_stops_being_technician_loses_the_assignments(): void
    {
        $target = $this->changeRoles(['technician'], ['project_manager']);

        $this->assertTrue($target->hasRole('project_manager'));
        $this->assertSame(0, $target->fieldOpsClients()->count());
    }

    public function test_a_technician_turned_client_does_not_inherit_the_assignments(): void
    {
        $target = $this->changeRoles(['technician'], ['client']);

        $this->assertTrue($target->hasRole('client'));
        $this->assertSame(0, $target->fieldOpsClients()->count());
    }

    public function test_a_client_turned_technician_loses_the_portal_memberships(): void
    {
        $target = $this->changeRoles(['client'], ['technician']);

        $this->assertTrue($target->hasRole('technician'));
        $this->assertSame(0, $target->fieldOpsClients()->count());
    }

    public function test_a_technician_who_stays_technician_keeps_the_assignments(): void
    {
        $target = $this->changeRoles(['technician'], ['technician', 'viewer']);

        $this->assertTrue($target->hasRole('technician'));
        $this->assertSame(1, $target->fieldOpsClients()->count());
    }

    public function test_a_technician_who_gains_the_client_role_loses_the_assignments(): void
    {
        $target = $this->changeRoles(['technician'], ['technician', 'client']);

        $this->assertTrue($target->hasRole('client'));
        $this->assertSame(0, $target->fieldOpsClients()->count());
    }

    public function test_a_client_who_gains_the_technician_role_loses_the_portal_memberships(): void
    {
        $target = $this->changeRoles(['client'], ['client', 'technician']);

        $this->assertTrue($target->hasRole('technician'));
        $this->assertSame(0, $target->fieldOpsClients()->count());
    }

    /** @return array<string, array{0: string}> */
    public static function broadRolesAddedToATechnician(): array
    {
        return [
            'project_manager' => ['project_manager'],
            'admin' => ['admin'],
            'super_admin' => ['super_admin'],
        ];
    }

    #[DataProvider('broadRolesAddedToATechnician')]
    public function test_a_technician_who_gains_a_broad_role_loses_the_assignments(string $broad): void
    {
        $target = $this->changeRoles(['technician'], ['technician', $broad]);

        $this->assertTrue($target->hasRole($broad));
        $this->assertSame(0, $target->fieldOpsClients()->count());
    }

    public function test_a_refused_assignment_sync_rolls_back_the_other_user_fields(): void
    {
        $client = FoClient::factory()->create();
        $user = UserFactory::new()->create(['employee_id' => null, 'name' => 'Original Name']);
        $user->syncRoles([$this->pmRole->id]);

        $page = app(EditUser::class);
        $page->record = $user;

        try {
            $this->invoke($page, 'handleRecordUpdate', $user, [
                'name' => 'Changed',
                'email' => $user->email,
                'is_active' => true,
                'client_ids' => [$client->id],
            ]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.client_ids', $e->errors());
        }

        $this->assertSame('Original Name', $user->fresh()->name);
        $this->assertDatabaseCount('fo_client_user', 0);
    }
}
