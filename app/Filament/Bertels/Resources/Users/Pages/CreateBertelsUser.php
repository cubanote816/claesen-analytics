<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\Users\Pages;

use App\Filament\Bertels\Resources\Users\BertelsUserResource;
use App\Filament\Bertels\Resources\Users\Schemas\BertelsCreateUserForm;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Core\Services\PasswordResetService;
use Spatie\Permission\Models\Role;

/**
 * CLA-704 S2-S4, KNX-84 S3/S4/S7. Two account types (Claesen's Account type methods), both without
 * a password and always inside the Bertels organization:
 *  - internal: an active Electro Bertels employee (BertelsCafca mirror) not linked to a user yet
 *    and/or (MAG-13) a CAFCASYSTEM user alone, which then supplies the name, plus a typed @electrobertels.be address; signs in with Microsoft, no e-mail.
 *  - external: any address outside the corporate domain; gets the activation e-mail with a
 *    /bertels reset link.
 * The type/domain split, the employee rules, the forbidden roles and the organization are all
 * decided here, server-side, never by what the form happened to offer.
 */
class CreateBertelsUser extends CreateRecord
{
    protected static string $resource = BertelsUserResource::class;

    public function form(Schema $schema): Schema
    {
        return BertelsCreateUserForm::configure($schema);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Fail closed: no Bertels organization (or no configured domain) → nothing is created.
        abort_if(BertelsUserResource::organizationId() === null, 403);
        $domain = BertelsUserResource::microsoftEmailDomain();
        abort_if($domain === null, 403);

        $type = $data['account_type'] ?? null;
        $employeeId = null;
        $cafcaLogin = null;
        $this->refuseIf(! in_array($type, ['internal', 'external'], true), 'account_type', 'Invalid account type.');

        if ($type === 'internal') {
            // MAG-13 S3: the employee is optional, but then a CAFCA user is required.
            $rawEmployee = $data['employee_id'] ?? null;
            $cafcaLogin = trim((string) ($data['cafca_login'] ?? '')) ?: null;
            $this->refuseIf(
                blank($rawEmployee) && $cafcaLogin === null,
                'employee_id', 'Choose an employee or a CAFCA user.'
            );

            // KNX-86 S3: the CAFCASYSTEM user must be one the list would offer (active, not linked yet)
            $cafcaUser = $cafcaLogin !== null ? (BertelsUserResource::availableCafcaUsers()[$cafcaLogin] ?? null) : null;
            $this->refuseIf(
                $cafcaLogin !== null && $cafcaUser === null,
                'cafca_login', 'This CAFCA user is not available: it must be active and not linked to a user yet.'
            );

            $employee = null;
            if (! blank($rawEmployee)) {
                // The employee must be one the list would offer (active, not linked to a user yet).
                $employee = BertelsUserResource::availableEmployees()[(int) $rawEmployee] ?? null;
                $this->refuseIf($employee === null, 'employee_id', 'This employee is not available: it must be an active employee without a user yet.');
                $name = trim((string) ($employee->name ?: $employee->email));
                $employeeId = (int) $employee->id;
            } else {
                // No employee: the name is the CAFCASYSTEM one, else refuse.
                $name = trim((string) $cafcaUser?->name);
                $this->refuseIf($name === '', 'cafca_login', 'This CAFCA user has no name in CAFCASYSTEM, so it cannot be used without an employee.');
            }

            $email = strtolower(trim((string) ($data['email'] ?? '')));
            $this->refuseIf(! filter_var($email, FILTER_VALIDATE_EMAIL), 'email', 'Invalid email address.');
            // KNX-84 S8: a personal CAFCA address is accepted as is (local account, activation e-mail)
        } else {
            $name = trim((string) ($data['external_name'] ?? ''));
            $this->refuseIf($name === '', 'external_name', 'A name is required.');

            $email = strtolower(trim((string) ($data['external_email'] ?? '')));
            $this->refuseIf(! filter_var($email, FILTER_VALIDATE_EMAIL), 'external_email', 'Invalid email address.');
            $this->refuseIf(str_ends_with($email, '@'.$domain), 'external_email', "Use the Internal employee type for @{$domain} addresses.");
        }

        $field = $type === 'internal' ? 'email' : 'external_email';
        $this->refuseIf(
            User::whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists(),
            $field, 'A user with this email already exists.'
        );

        $roleIds = collect($data['role_ids'] ?? [])->filter()->unique()->values()->all();
        $this->refuseIf($roleIds === [], 'role_ids', 'At least one role is required.');
        $this->refuseIf(
            Role::query()->whereKey($roleIds)->count() !== count($roleIds),
            'role_ids', 'One or more selected roles do not exist.'
        );
        $this->refuseIf(
            Role::query()->whereKey($roleIds)->whereIn('name', BertelsUserResource::forbiddenRoleNames())->exists(),
            'role_ids', 'Bertels accounts cannot have the Super Admin or Client role.'
        );

        // Only these keys ever reach the model: forged attributes are dropped here. employee_id
        // (a Claesen Cafca id) is never stored; the BertelsCafca link goes to bertels_employee_id.
        return [
            'account_type' => $type,
            'name' => $name,
            'email' => $email,
            'bertels_employee_id' => $employeeId,
            'cafca_login' => $cafcaLogin,
            'password' => null,
            'password_set_at' => null,
            'role_ids' => $roleIds,
        ];
    }

    private function refuseIf(bool $condition, string $field, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['data.'.$field => $message]);
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        $roleIds = $data['role_ids'];
        unset($data['role_ids'], $data['account_type']);

        return DB::transaction(function () use ($data, $roleIds): User {
            $data['organization_id'] = BertelsUserResource::organizationId();
            abort_if($data['organization_id'] === null, 403);

            $user = User::create($data);
            $user->syncRoles($roleIds);     // failure here rolls back the User::create

            return $user;
        });
    }

    /**
     * A local account (external worker, or an internal employee with a non-corporate address) is
     * e-mailed its activation link (to /bertels); an @domain employee signs in with Microsoft. Deferred to the commit so a rolled-back creation
     * never e-mails anyone.
     */
    protected function afterCreate(): void
    {
        $user = $this->getRecord();

        if (! $user instanceof User) {
            return;
        }
        // External worker, or an internal employee whose address is not corporate (KNX-84 S8):
        // a local account, so it needs the activation link; @domain signs in with Microsoft.
        $domain = BertelsUserResource::microsoftEmailDomain();
        $corporate = $domain !== null && str_ends_with(strtolower($user->email), '@'.$domain);
        if (($this->data['account_type'] ?? null) !== 'external' && $corporate) {
            return;
        }

        DB::afterCommit(fn () => app(PasswordResetService::class)->sendActivationEmail($user, 'bertels'));
    }
}
