<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Opportunities\Filament\Resources\WorksAwards\Pages\ListWorksAwards;
use Modules\Opportunities\Filament\Resources\WorksAwards\Pages\ViewWorksAward;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\WorksAward;
use Modules\Opportunities\Support\TedNoticeUrl;
use Modules\Prospects\Models\WorksLeadProject;

/**
 * CLA-623 (OPP-032) — the works awards, finally visible.
 *
 * Read-only, and deliberately its own screen: these notices used to exist only
 * inside the review workspace mixed with the lighting ones, which is exactly
 * what CLA-613 avoided for the leads. They are not tenders to bid on and must
 * never be scored as if they were.
 *
 * Written because the user asked to *look* at the 90 days and decided not to
 * import them: deciding not to import is only useful if the data can still be
 * read.
 */
class WorksAwardResource extends Resource
{
    protected static ?string $model = WorksAward::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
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

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.growth_acquisition');
    }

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
        return __('opportunities::resource.works_award.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('opportunities::resource.works_award.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('opportunities::resource.works_award.plural_label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['notice.buyer']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('notice.external_notice_id')
                    ->label(__('opportunities::resource.works_award.fields.publication_number'))
                    ->searchable()
                    ->copyable()
                    // CLA-618 — a publication number nobody can look up is a claim.
                    ->url(fn (WorksAward $record): ?string => self::noticeUrl($record))
                    ->openUrlInNewTab(),
                TextColumn::make('notice.title')
                    ->label(__('opportunities::resource.works_award.fields.title'))
                    ->searchable()
                    ->wrap()
                    ->limit(80),
                TextColumn::make('notice.buyer.display_name')
                    ->label(__('opportunities::resource.works_award.fields.buyer'))
                    ->limit(40)
                    ->placeholder('—'),
                TextColumn::make('notice.country_code')
                    ->label(__('opportunities::resource.works_award.fields.country'))
                    ->badge(),
                TextColumn::make('notice.winner_name')
                    ->label(__('opportunities::resource.works_award.fields.winner'))
                    ->searchable()
                    ->limit(40)
                    ->placeholder(__('opportunities::resource.works_award.no_winner')),
                TextColumn::make('notice.value_amount')
                    ->label(__('opportunities::resource.works_award.fields.value'))
                    ->placeholder('—'),
                TextColumn::make('notice.published_at')
                    ->label(__('opportunities::resource.works_award.fields.published_at'))
                    ->date()
                    // A relation column cannot be sorted by name; the subquery is
                    // the documented way to sort by the notice's own date.
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        OpportunityNotice::query()
                            ->select('published_at')
                            ->whereColumn('opportunities_notices.id', 'opportunities_works_awards.opportunity_notice_id'),
                        $direction,
                    )),
                TextColumn::make('notice.cpv_codes')
                    ->label(__('opportunities::resource.works_award.fields.cpv_codes'))
                    ->state(fn (WorksAward $record): string => implode(', ', (array) ($record->notice?->cpv_codes ?? [])))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // The connector writes markers in fetch order and TED answers newest
            // first, so this reads newest-first without a join.
            ->defaultSort('id', 'desc')
            ->filters([
                Filter::make('country')
                    ->form([
                        Select::make('country')
                            ->label(__('opportunities::resource.works_award.fields.country'))
                            ->options(fn (): array => self::distinctValues('country_code')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['country'] ?? null)
                        ? $query->whereHas('notice', fn (Builder $q): Builder => $q->where('country_code', $data['country']))
                        : $query),
                Filter::make('month')
                    ->form([
                        Select::make('month')
                            ->label(__('opportunities::resource.works_award.filters.month'))
                            ->options(fn (): array => self::months()),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['month'] ?? null)
                        // `DATE_FORMAT` rather than a date range: the filter offers
                        // months, and a range would have to guess where one ends.
                        ? $query->whereHas('notice', fn (Builder $q): Builder => $q->whereRaw(
                            "DATE_FORMAT(published_at, '%Y-%m') = ?",
                            [$data['month']],
                        ))
                        : $query),
                Filter::make('winner')
                    ->form([
                        Select::make('winner')
                            ->label(__('opportunities::resource.works_award.fields.winner'))
                            ->options([
                                'yes' => __('opportunities::resource.works_award.filters.winner_published'),
                                'no' => __('opportunities::resource.works_award.filters.winner_missing'),
                            ]),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['winner'] ?? null) {
                        'yes' => $query->whereHas('notice', fn (Builder $q): Builder => $q->whereNotNull('winner_name')),
                        'no' => $query->whereHas('notice', fn (Builder $q): Builder => $q->whereNull('winner_name')),
                        default => $query,
                    }),
                Filter::make('imported')
                    ->form([
                        Select::make('imported')
                            ->label(__('opportunities::resource.works_award.filters.imported'))
                            ->options([
                                'yes' => __('opportunities::resource.works_award.filters.imported_yes'),
                                'no' => __('opportunities::resource.works_award.filters.imported_no'),
                            ]),
                    ])
                    // Reading across modules on purpose, the same way the importer
                    // reads this one: which awards became leads is a Prospects
                    // fact, and no foreign key is involved.
                    ->query(fn (Builder $query, array $data): Builder => match ($data['imported'] ?? null) {
                        'yes' => $query->whereHas('notice', fn (Builder $q): Builder => $q->whereIn(
                            'external_notice_id',
                            WorksLeadProject::query()->select('publication_number'),
                        )),
                        'no' => $query->whereHas('notice', fn (Builder $q): Builder => $q->whereNotIn(
                            'external_notice_id',
                            WorksLeadProject::query()->select('publication_number'),
                        )),
                        default => $query,
                    }),
            ])
            ->recordActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('opportunities::resource.works_award.sections.award'))->schema([
                    TextEntry::make('notice.external_notice_id')
                        ->label(__('opportunities::resource.works_award.fields.publication_number'))
                        ->copyable()
                        ->url(fn (WorksAward $record): ?string => self::noticeUrl($record))
                        ->openUrlInNewTab(),
                    TextEntry::make('notice.published_at')
                        ->label(__('opportunities::resource.works_award.fields.published_at'))
                        ->date(),
                    TextEntry::make('notice.winner_name')
                        ->label(__('opportunities::resource.works_award.fields.winner'))
                        ->placeholder(__('opportunities::resource.works_award.no_winner')),
                    TextEntry::make('notice.winner_identifier')
                        ->label(__('opportunities::resource.works_award.fields.winner_identifier'))
                        ->placeholder('—'),
                    TextEntry::make('notice.buyer.display_name')
                        ->label(__('opportunities::resource.works_award.fields.buyer'))
                        ->placeholder('—'),
                    TextEntry::make('notice.country_code')
                        ->label(__('opportunities::resource.works_award.fields.country')),
                    TextEntry::make('notice.value_amount')
                        ->label(__('opportunities::resource.works_award.fields.value'))
                        ->placeholder('—'),
                    TextEntry::make('observed_at')
                        ->label(__('opportunities::resource.works_award.fields.observed_at'))
                        ->dateTime(),
                    TextEntry::make('notice.title')
                        ->label(__('opportunities::resource.works_award.fields.title'))
                        ->columnSpanFull(),
                    TextEntry::make('notice.description')
                        ->label(__('opportunities::resource.works_award.fields.description'))
                        ->placeholder('—')
                        ->columnSpanFull(),
                    TextEntry::make('notice.cpv_codes')
                        ->label(__('opportunities::resource.works_award.fields.cpv_codes'))
                        ->state(fn (WorksAward $record): string => implode(', ', (array) ($record->notice?->cpv_codes ?? [])))
                        ->columnSpanFull(),
                ])->columns(2),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorksAwards::route('/'),
            'view' => ViewWorksAward::route('/{record}'),
        ];
    }

    public static function getRelations(): array
    {
        return [];
    }

    private static function noticeUrl(WorksAward $record): ?string
    {
        $number = $record->notice?->external_notice_id;

        return blank($number) ? null : TedNoticeUrl::detail((string) $number);
    }

    /**
     * The countries actually present, not a declared list: the screen is for
     * looking at what arrived, and an option that matches nothing is noise.
     *
     * @return array<string, string>
     */
    private static function distinctValues(string $column): array
    {
        return OpportunityNotice::query()
            ->whereIn('id', WorksAward::query()->select('opportunity_notice_id'))
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column, $column)
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private static function months(): array
    {
        return OpportunityNotice::query()
            ->whereIn('id', WorksAward::query()->select('opportunity_notice_id'))
            ->whereNotNull('published_at')
            ->selectRaw("DISTINCT DATE_FORMAT(published_at, '%Y-%m') as month")
            ->orderByDesc('month')
            ->pluck('month', 'month')
            ->all();
    }
}
