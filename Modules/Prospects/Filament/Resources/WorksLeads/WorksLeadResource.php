<?php

declare(strict_types=1);

namespace Modules\Prospects\Filament\Resources\WorksLeads;

use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Prospects\Filament\Resources\WorksLeads\Pages\ListWorksLeads;
use Modules\Prospects\Filament\Resources\WorksLeads\Pages\ViewWorksLead;
use Modules\Prospects\Filament\Resources\WorksLeads\RelationManagers\ProjectsRelationManager;
use Modules\Prospects\Models\WorksLead;

/**
 * CLA-613 (OPP-023) — the list of who to call: companies that just won a works
 * or design contract, grouped with the projects they won.
 *
 * Read-only, like OpportunityResource in CLA-418. Writing happens elsewhere and
 * will be a deliberate act: promoting a lead into a Prospect is what captures a
 * person's contact details, and that is the step CLA-442 has to justify.
 *
 * It lives in Prospects and next to Prospectos on purpose — the separation is
 * structural (CLA-612: these are not `prospects_prospects` rows, so
 * `Campaign::resolveAudience()` can never email them), and this surface exists
 * so the separation is also visible.
 */
class WorksLeadResource extends Resource
{
    protected static ?string $model = WorksLead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoneArrowUpRight;

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.growth_acquisition');
    }

    public static function getNavigationLabel(): string
    {
        return __('prospects::resource.works_lead.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('prospects::resource.works_lead.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('prospects::resource.works_lead.plural_model_label');
    }

    /**
     * CLA-617 (OPP-026) — BETA, on the user's request, because this is a chain
     * built over two days and the data and the promotion step can still change.
     *
     * The company count moved to the tooltip: the badge cannot say two things,
     * and the total is already visible at the foot of the list (*Showing 1–25 of
     * 177*).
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
        return __('prospects::resource.works_lead.beta_tooltip', [
            'count' => WorksLead::query()->count(),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('prospects::resource.works_lead.sections.company'))
                ->icon(Heroicon::OutlinedBuildingOffice2)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('company_name')
                        ->label(__('prospects::resource.works_lead.fields.company_name')),
                    TextEntry::make('company_identifier')
                        ->label(__('prospects::resource.works_lead.fields.company_identifier'))
                        ->placeholder(__('prospects::resource.works_lead.no_identifier')),
                    TextEntry::make('country_code')
                        ->label(__('prospects::resource.works_lead.fields.country'))
                        ->badge(),
                    TextEntry::make('projects_count')
                        ->label(__('prospects::resource.works_lead.fields.projects_count'))
                        ->state(fn (WorksLead $record): int => $record->projects()->count()),
                    TextEntry::make('first_seen_at')
                        ->label(__('prospects::resource.works_lead.fields.first_seen_at'))
                        ->dateTime(),
                    TextEntry::make('last_seen_at')
                        ->label(__('prospects::resource.works_lead.fields.last_seen_at'))
                        ->dateTime(),
                ]),

            // Said on the screen, not only in a docblock: these companies are
            // not campaign subscribers and must never be treated as an audience.
            Section::make(__('prospects::resource.works_lead.sections.boundary'))
                ->icon(Heroicon::OutlinedShieldExclamation)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('boundary_notice')
                        ->hiddenLabel()
                        ->state(__('prospects::resource.works_lead.boundary_notice'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('projects'))
            ->columns([
                TextColumn::make('company_name')
                    ->label(__('prospects::resource.works_lead.fields.company_name'))
                    ->searchable()
                    ->sortable()
                    ->limit(60),
                TextColumn::make('country_code')
                    ->label(__('prospects::resource.works_lead.fields.country'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('projects_count')
                    ->label(__('prospects::resource.works_lead.fields.projects_count'))
                    ->sortable(),
                TextColumn::make('last_seen_at')
                    ->label(__('prospects::resource.works_lead.fields.last_seen_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('country_code')
                    ->label(__('prospects::resource.works_lead.fields.country'))
                    ->options(fn (): array => WorksLead::query()
                        ->whereNotNull('country_code')
                        ->distinct()
                        ->orderBy('country_code')
                        ->pluck('country_code', 'country_code')
                        ->all()),
            ])
            ->defaultSort('last_seen_at', 'desc')
            ->recordActions([]);
    }

    public static function getRelations(): array
    {
        return [
            ProjectsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorksLeads::route('/'),
            'view' => ViewWorksLead::route('/{record}'),
        ];
    }
}
