<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Opportunities\Enums\CommercialPreferenceDisposition;
use Modules\Opportunities\Enums\CommercialPreferenceScope;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\CreateCommercialPreference;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\EditCommercialPreference;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\ListCommercialPreferences;
use Modules\Opportunities\Models\CommercialPreference;
use Modules\Opportunities\Models\OpportunitySource;

/**
 * CLA-415 (OPP-009) — the module's second Filament surface. Unlike
 * OpportunityResource (read-only history), CommercialPreference is
 * mutable declared config, so this resource offers real Create/Edit --
 * but never delete (archiving via the is_active toggle is the only
 * removal path; CommercialPreferenceService is the only writer).
 * Exposes only the geography_country dimension -- procurement_category
 * has no live scoring consumer today (see proposal.md).
 */
class CommercialPreferenceResource extends Resource
{
    protected static ?string $model = CommercialPreference::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeEuropeAfrica;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.growth_acquisition');
    }

    /**
     * CLA-618 (OPP-027) — same BETA marker as the works-lead list, at the user's
     * request (see the note in OpportunityResource).
     */
    public static function getNavigationBadge(): ?string
    {
        return 'BETA';
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return __('opportunities::resource.beta_tooltip');
    }

    public static function getNavigationLabel(): string
    {
        return __('opportunities::resource.commercial_preferences.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('opportunities::resource.commercial_preferences.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('opportunities::resource.commercial_preferences.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('scope')
                ->label(__('opportunities::resource.commercial_preferences.fields.scope'))
                ->options(self::enumOptions(CommercialPreferenceScope::class))
                ->live()
                ->required(),
            Select::make('opportunity_source_id')
                ->label(__('opportunities::resource.commercial_preferences.fields.source'))
                ->options(fn (): array => OpportunitySource::query()->pluck('name', 'id')->all())
                ->visible(fn (Get $get): bool => $get('scope') === CommercialPreferenceScope::Source->value)
                ->required(fn (Get $get): bool => $get('scope') === CommercialPreferenceScope::Source->value),
            TextInput::make('declared_value')
                ->label(__('opportunities::resource.commercial_preferences.fields.country'))
                ->helperText(__('opportunities::resource.commercial_preferences.fields.country_help'))
                ->maxLength(2)
                ->regex('/^[A-Za-z]{2}$/')
                ->formatStateUsing(fn (?string $state): ?string => $state ? strtoupper($state) : $state)
                ->required(),
            Select::make('disposition')
                ->label(__('opportunities::resource.commercial_preferences.fields.disposition'))
                ->options(self::enumOptions(CommercialPreferenceDisposition::class))
                ->required(),
            Toggle::make('is_active')
                ->label(__('opportunities::resource.commercial_preferences.fields.is_active'))
                ->helperText(__('opportunities::resource.commercial_preferences.fields.is_active_help'))
                ->default(false),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function enumOptions(string $enumClass): array
    {
        return collect($enumClass::cases())
            ->mapWithKeys(fn ($case) => [$case->value => $case->value])
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['source', 'updatedBy']))
            ->columns([
                TextColumn::make('scope')
                    ->label(__('opportunities::resource.commercial_preferences.fields.scope'))
                    ->badge(),
                TextColumn::make('source.name')
                    ->label(__('opportunities::resource.commercial_preferences.fields.source'))
                    ->placeholder(__('opportunities::resource.commercial_preferences.global')),
                TextColumn::make('declared_value')
                    ->label(__('opportunities::resource.commercial_preferences.fields.country'))
                    ->searchable(),
                TextColumn::make('disposition')
                    ->label(__('opportunities::resource.commercial_preferences.fields.disposition'))
                    ->badge(),
                TextColumn::make('is_active')
                    ->label(__('opportunities::resource.commercial_preferences.fields.is_active'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state
                        ? __('opportunities::resource.commercial_preferences.active')
                        : __('opportunities::resource.commercial_preferences.archived'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('updatedBy.name')
                    ->label(__('opportunities::resource.commercial_preferences.fields.updated_by'))
                    ->placeholder('—'),
                TextColumn::make('updated_at')
                    ->label(__('opportunities::resource.commercial_preferences.fields.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCommercialPreferences::route('/'),
            'create' => CreateCommercialPreference::route('/create'),
            'edit' => EditCommercialPreference::route('/{record}/edit'),
        ];
    }
}
