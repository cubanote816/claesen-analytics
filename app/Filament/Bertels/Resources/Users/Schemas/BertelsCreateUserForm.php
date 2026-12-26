<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\Users\Schemas;

use App\Filament\Bertels\Resources\Users\BertelsUserResource;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * KNX-84 S3/S4: Claesen's create form (Modules\Core ... CreateUserForm), same fields and same
 * Account type methods, over the Electro Bertels organization: "Internal employee" picks an
 * active employee of the BertelsCafca mirror not linked to a user yet, plus the typed
 *
 * @electrobertels.be address (Microsoft account), "External worker" is any other address (local account + activation e-mail). The
 * client account type does not exist here: the client role is never given in this panel.
 */
class BertelsCreateUserForm
{
    public static function configure(Schema $schema): Schema
    {
        $domain = BertelsUserResource::microsoftEmailDomain() ?? '';

        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('account_type')
                            ->label(__('users/resource.fields.account_type'))
                            ->options([
                                'internal' => __('users/resource.fields.internal_account'),
                                'external' => __('users/resource.fields.external_account'),
                            ])
                            ->default('internal')
                            ->required()
                            ->live(),

                        Select::make('employee_id')
                            ->label(__('users/resource.fields.employee'))
                            ->helperText(__('users/resource.fields.employee_hint', ['domain' => $domain]))
                            ->options(fn (): array => collect(BertelsUserResource::availableEmployees())
                                ->map(fn ($employee): string => BertelsUserResource::employeeLabel($employee))
                                ->all())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                $employee = $state ? (BertelsUserResource::availableEmployees()[(int) $state] ?? null) : null;
                                // MAG-13 S2: without an employee, a chosen CAFCA user still names the person
                                $chosen = $employee === null ? ($get('cafca_login') ?: null) : null;
                                $set('name', $employee
                                    ? trim((string) ($employee->name ?: $employee->email))
                                    : BertelsUserResource::cafcaUserName($chosen));
                                // KNX-86 S3: suggest the CAFCASYSTEM user with the same name words, or none
                                $login = $employee ? BertelsUserResource::suggestedCafcaLogin($employee) : $chosen;
                                $set('cafca_login', $login);
                                // KNX-84 S8 + KNX-86 S3: the CAFCASYSTEM e-mail when a user is suggested, else the
                                // e-mail CAFCA has for this employee (editable)
                                $set('email', BertelsUserResource::prefilledEmail($employee, $login));
                            })
                            // MAG-13 S2: optional when a CAFCA user is chosen (at least one of the two)
                            ->required(fn (Get $get): bool => $get('account_type') === 'internal' && blank($get('cafca_login')))
                            ->visible(fn (Get $get): bool => $get('account_type') === 'internal'),

                        Select::make('cafca_login')
                            ->label(__('users/resource.fields.cafca_user'))
                            ->helperText(fn (Get $get): string => __('users/resource.fields.cafca_user_hint').' '
                                .BertelsUserResource::cafcaEmailsHint(
                                    BertelsUserResource::availableEmployees()[(int) $get('employee_id')] ?? null,
                                    $get('cafca_login') ?: null,
                                ))
                            ->options(fn (): array => collect(BertelsUserResource::availableCafcaUsers())
                                ->map(fn ($user): string => BertelsUserResource::cafcaUserLabel($user))
                                ->all())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                $employee = BertelsUserResource::availableEmployees()[(int) $get('employee_id')] ?? null;
                                if ($employee === null) {
                                    // MAG-13 S2: name and e-mail come from CAFCASYSTEM
                                    $set('name', BertelsUserResource::cafcaUserName($state ?: null));
                                }
                                $set('email', BertelsUserResource::prefilledEmail($employee, $state ?: null));
                            })
                            ->visible(fn (Get $get): bool => $get('account_type') === 'internal'),

                        TextInput::make('name')
                            ->label(__('users/resource.fields.name'))
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder(__('users/resource.fields.name_placeholder'))
                            ->visible(fn (Get $get): bool => $get('account_type') === 'internal'),

                        TextInput::make('email')
                            ->label(__('users/resource.fields.email'))
                            ->helperText(__('users/resource.fields.bertels_internal_email_hint', ['domain' => $domain]))
                            ->trim()
                            ->email()
                            ->maxLength(255)
                            ->required(fn (Get $get): bool => $get('account_type') === 'internal')
                            ->rules(fn (Get $get): array => $get('account_type') === 'internal' ? BertelsUserResource::internalEmailRules() : [])
                            ->visible(fn (Get $get): bool => $get('account_type') === 'internal'),

                        TextInput::make('external_name')
                            ->label(__('users/resource.fields.name'))
                            ->required(fn (Get $get): bool => $get('account_type') === 'external')
                            ->maxLength(255)
                            ->visible(fn (Get $get): bool => $get('account_type') === 'external'),

                        TextInput::make('external_email')
                            ->label(__('users/resource.fields.email'))
                            ->helperText(__('users/resource.fields.bertels_email_hint', ['domain' => $domain]))
                            ->email()
                            ->required(fn (Get $get): bool => $get('account_type') === 'external')
                            ->maxLength(255)
                            ->visible(fn (Get $get): bool => $get('account_type') === 'external'),

                        // role_ids: plain array so handleRecordCreation() can syncRoles() inside
                        // its transaction. Roles offered (and enforced server-side): every role
                        // but super_admin and client.
                        CheckboxList::make('role_ids')
                            ->label(__('users/resource.fields.roles'))
                            ->options(fn (): array => BertelsUserResource::assignableRoleOptions())
                            ->columns(2)
                            ->gridDirection('row')
                            ->required(),
                    ]),
            ]);
    }
}
