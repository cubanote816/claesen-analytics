<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\Users\Schemas;

use App\Filament\Bertels\Resources\Users\BertelsUserResource;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Core\Filament\Resources\Users\Schemas\UserForm;

/**
 * CLA-704 S10: the very same fields as Claesen's edit form (name, editable unique email,
 * organization, active toggle, read-only roles) minus the FieldOps client fields, which
 * Bertels does not have. The Microsoft/local boundary of the e-mail is enforced
 * server-side by EditBertelsUser.
 */
class BertelsUserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        ...UserForm::commonComponents(),
                        // KNX-86 S3: the CAFCASYSTEM login that signs this user's writes to CAFCA
                        Select::make('cafca_login')
                            ->label(__('users/resource.fields.cafca_user'))
                            ->helperText(fn (?Model $record, Get $get): string => __('users/resource.fields.cafca_user_hint').' '
                                .BertelsUserResource::cafcaEmailsHint(
                                    $record?->bertels_employee_id ? BertelsMirrorEmployee::query()->find($record->bertels_employee_id) : null,
                                    $get('cafca_login') ?: null,
                                ))
                            ->options(fn (?Model $record): array => collect(BertelsUserResource::availableCafcaUsers($record?->cafca_login))
                                ->map(fn ($user): string => BertelsUserResource::cafcaUserLabel($user))
                                ->all())
                            ->searchable()
                            ->live(),
                    ]),
            ]);
    }
}
