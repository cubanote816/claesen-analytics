<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\Users;

use App\Filament\Bertels\Resources\Users\Pages\CreateBertelsUser;
use App\Filament\Bertels\Resources\Users\Pages\EditBertelsUser;
use App\Filament\Bertels\Resources\Users\Pages\ListBertelsUsers;
use App\Filament\Bertels\Resources\Users\Schemas\BertelsUserForm;
use App\Filament\Bertels\Resources\Users\Tables\BertelsUsersTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Core\Filament\Resources\Users\Schemas\CreateUserForm;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Spatie\Permission\Models\Role;

/**
 * CLA-704: the Users section of the Electro Bertels panel — only for `super_admin`,
 * and only ever over the Bertels organization's users.
 *
 * The boundary is explicit and independent of ORGANIZATIONS_ENFORCE (off in production):
 * every query and every record lookup carries `organization_id = <Bertels>`, so a Claesen
 * user's id in the URL is a 404, and users are only created inside that organization.
 * Fail-closed: with no Bertels site/organization the section is unavailable and matches
 * nothing; it never falls back to Claesen (same rule as ScopedToPanelSite).
 */
class BertelsUserResource extends Resource
{
    protected static ?string $model = User::class;

    // Same path as Claesen's Users resource, in the other panel.
    protected static ?string $slug = 'users';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'name';

    /** The organization that owns the panel's site, or null when that site does not exist. */
    public static function organizationId(): ?int
    {
        return Site::forPanel('bertels')?->organization_id;
    }

    /** E-mail domain whose addresses are Microsoft accounts, or null when none is configured. */
    public static function microsoftEmailDomain(): ?string
    {
        $domain = config('organizations.microsoft_email_domains.'.config('organizations.panel_sites.bertels'));

        return is_string($domain) && $domain !== '' ? strtolower($domain) : null;
    }

    /**
     * S10/L9: the roles a Bertels user can never be given — the very list Claesen applies
     * to its External workers (every role but super_admin and client).
     *
     * @return array<int, string>
     */
    public static function forbiddenRoleNames(): array
    {
        return CreateUserForm::EXTERNAL_FORBIDDEN_ROLES;
    }

    /**
     * Names of the roles that can be assigned (everything not forbidden): the server-side
     * allowlist of change-roles.
     *
     * @return array<int, string>
     */
    public static function assignableRoleNames(): array
    {
        return Role::query()->whereNotIn('name', self::forbiddenRoleNames())->pluck('name')->all();
    }

    /**
     * Checkbox options: Claesen's External worker list, same order. KNX-84: the two Bertels
     * roles carry a translated display name instead of the headline of their key.
     *
     * @return array<int, string> role id => display name
     */
    public static function assignableRoleOptions(): array
    {
        $labelled = Role::query()->whereIn('name', ['seller', 'warehouse_worker'])->pluck('name', 'id');

        return collect(CreateUserForm::roleOptions('external', withBertelsRoles: true))
            ->map(fn (string $label, int $id): string => isset($labelled[$id])
                ? __('users/resource.role_labels.'.$labelled[$id])
                : $label)
            ->all();
    }

    /**
     * KNX-84 S7: the Electro Bertels employees "Internal employee" offers — the active ones of the
     * BertelsCafca mirror, whatever their e-mail, that are not linked to a user yet
     * (`users.bertels_employee_id`), ordered by name. The create page asks this same list
     * server-side.
     *
     * @return array<int, BertelsMirrorEmployee> keyed by employee id
     */
    public static function availableEmployees(): array
    {
        return BertelsMirrorEmployee::query()
            ->where('fl_active', true)
            ->whereNotIn('id', User::query()->whereNotNull('bertels_employee_id')->select('bertels_employee_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->keyBy('id')
            ->all();
    }

    /** Select label: the name, plus the specialty when there is one ("Jan Peeters · Elektricien"). */
    public static function employeeLabel(BertelsMirrorEmployee $employee): string
    {
        $name = trim((string) ($employee->name ?: $employee->email ?: '#'.$employee->id));
        $specialty = trim((string) $employee->specialty);

        return $specialty !== '' ? $name.' · '.$specialty : $name;
    }

    /**
     * KNX-86 S3: the CAFCASYSTEM users the "CAFCA user" select offers — active ones of the
     * bertels_mirror_cafca_users mirror whose login is not linked to a user yet (`users.cafca_login`)
     * and is not shared by two active CAFCASYSTEM users (it could not tell who signs). The create
     * and edit pages ask this same list server-side. $keepLogin (the edited user's own login) stays
     * in, whatever its mirror state, so the form can show it.
     *
     * @return array<string, BertelsMirrorCafcaUser> keyed by login
     */
    public static function availableCafcaUsers(?string $keepLogin = null): array
    {
        $active = BertelsMirrorCafcaUser::query()
            ->where('fl_active', true)
            ->whereNotNull('login')->where('login', '!=', '')
            ->whereNotIn('login', User::query()->whereNotNull('cafca_login')->select('cafca_login'))
            ->orderBy('name')->orderBy('id')
            ->get();
        $shared = $active->groupBy('login')->filter(fn ($rows) => $rows->count() > 1)->keys()->all();
        $available = $active->reject(fn ($user) => in_array($user->login, $shared, true))->keyBy('login')->all();

        if ($keepLogin !== null && $keepLogin !== '' && ! isset($available[$keepLogin])) {
            $own = BertelsMirrorCafcaUser::query()->where('login', $keepLogin)->orderByDesc('fl_active')->first();
            $available[$keepLogin] = $own ?? new BertelsMirrorCafcaUser(['login' => $keepLogin, 'name' => '', 'fl_active' => false]);
        }

        return $available;
    }

    /** Select label: "Name · LOGIN · email" (the e-mail only when CAFCASYSTEM has one). */
    public static function cafcaUserLabel(BertelsMirrorCafcaUser $user): string
    {
        return collect([trim((string) $user->name), trim((string) $user->login), trim((string) $user->email)])
            ->filter(fn (string $part): bool => $part !== '')
            ->implode(' · ');
    }

    /** MAG-13: the CAFCASYSTEM name of an offered login ('' when none). */
    public static function cafcaUserName(?string $login): string
    {
        $user = $login ? (static::availableCafcaUsers()[$login] ?? null) : null;

        return trim((string) $user?->name);
    }

    /** Name words, accent/case/punctuation-insensitive and order-insensitive, as one comparable string. */
    public static function nameWords(?string $name): string
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii((string) $name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($words);

        return implode(' ', $words);
    }

    /** KNX-86 S3: the login of the one offered CAFCASYSTEM user whose name has the employee's words, else null. */
    public static function suggestedCafcaLogin(?BertelsMirrorEmployee $employee): ?string
    {
        $words = $employee ? static::nameWords($employee->name) : '';
        if ($words === '') {
            return null;
        }

        $matches = collect(static::availableCafcaUsers())
            ->filter(fn (BertelsMirrorCafcaUser $user): bool => static::nameWords($user->name) === $words);

        return $matches->count() === 1 ? (string) $matches->keys()->first() : null;
    }

    /** Both e-mails of one person: the CAFCA employee's and the CAFCASYSTEM user's. */
    public static function cafcaEmailsHint(?BertelsMirrorEmployee $employee, ?string $login): string
    {
        $user = $login ? BertelsMirrorCafcaUser::query()->where('login', $login)->orderByDesc('fl_active')->first() : null;

        return __('users/resource.fields.cafca_emails_hint', [
            'employee' => strtolower(trim((string) $employee?->email)) ?: '—',
            'user' => strtolower(trim((string) $user?->email)) ?: '—',
        ]);
    }

    /** The e-mail the form prefills: the CAFCASYSTEM (corporate) one when a user is linked, else the employee's. */
    public static function prefilledEmail(?BertelsMirrorEmployee $employee, ?string $login): ?string
    {
        $user = $login ? (static::availableCafcaUsers()[$login] ?? null) : null;
        $email = strtolower(trim((string) ($user?->email ?: $employee?->email)));

        return $email !== '' ? $email : null;
    }

    /**
     * Rules of the corporate address typed for an internal employee: valid, on the Microsoft
     * domain (case-insensitive) and unique among users (lower/trim).
     *
     * @return array<int, \Closure>
     */
    public static function internalEmailRules(): array
    {
        return [
            function (string $attribute, mixed $value, \Closure $fail): void {
                $domain = static::microsoftEmailDomain();
                $email = strtolower(trim((string) $value));

                // KNX-84 S8: any valid address (CAFCA has personal ones); @domain → Microsoft account,
                // anything else → local account with the activation e-mail
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $fail(__('validation.email', ['attribute' => $attribute]));
                } elseif ($domain === null) {
                    $fail(__('users/resource.fields.internal_email_domain', ['domain' => '']));
                } elseif (User::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists()) {
                    $fail(__('validation.unique', ['attribute' => $attribute]));
                }
            },
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return $query->where($query->getModel()->qualifyColumn('organization_id'), static::organizationId() ?? 0);
    }

    public static function canAccess(): bool
    {
        return (auth()->user()?->hasRole('super_admin') ?? false) && static::organizationId() !== null;
    }

    // Every ability collapses into canAccess(): nothing in this section is usable by anyone else.
    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess();
    }

    // S10: delete exactly like Claesen, but only ever over this organization's users.
    public static function canDelete(Model $record): bool
    {
        return static::canAccess()
            && $record->getAttribute('organization_id') === static::organizationId();
    }

    public static function canDeleteAny(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.user_management');
    }

    public static function getModelLabel(): string
    {
        return __('users/resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('users/resource.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return BertelsUserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BertelsUsersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBertelsUsers::route('/'),
            'create' => CreateBertelsUser::route('/create'),
            'edit' => EditBertelsUser::route('/{record}/edit'),
        ];
    }
}
