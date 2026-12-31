<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources;

use App\Filament\Bertels\Magazijn\Actions\ExportCandidatesAction;
use App\Filament\Bertels\Magazijn\Actions\MarkCandidateCreatedAction;
use App\Filament\Bertels\Magazijn\Actions\MarkCandidateDuplicateAction;
use App\Filament\Bertels\Magazijn\Actions\MarkCandidateExistingAction;
use App\Filament\Bertels\Magazijn\Actions\RejectCandidateAction;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ViewCandidate;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\RelationManagers\CandidateCountsRelationManager;
use App\Filament\Bertels\Magazijn\Support\BertelsTable;
use App\Filament\Bertels\Magazijn\Support\TableSort;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Services\CandidateMatcher;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * MAG-11 S5: products that are not in CAFCA yet (Modules/Magazijn), reported from the app or loaded from
 * Inventaris.xlsx. Candidates are never created, edited or deleted by hand here: the office only closes them
 * (existing article, created in CAFCA, rejected) or exports them to create them in CAFCA.
 */
class CandidateResource extends Resource
{
    /** A suggestion at or above this confidence counts as "looks like an existing article". */
    public const SUGGESTION_THRESHOLD = 0.4;

    protected static ?string $model = Candidate::class;

    protected static ?string $slug = 'magazijn-nieuwe-producten';

    // Warehouse order: Stock 1, CAFCA sync 2, New products 3, Missing data 4, Zones 5, Archive 6 (distinct, so it never depends on registration order).
    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    public static function canAccess(): bool
    {
        return MagazijnAccess::allows();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['latestCount', 'reporter', 'matchedProduct', 'media']);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.magazijn');
    }

    public static function getNavigationLabel(): string
    {
        return __('magazijn.candidates.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('magazijn.candidates.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('magazijn.candidates.plural_model_label');
    }

    /** "ARM-LED-400 — Led-armatuur (99%)": the best "Lijkt op…" of the candidate, null when none. */
    public static function suggestionText(Candidate $record): ?string
    {
        if ($record->suggestion_type === null) {
            return null;
        }

        return sprintf('%s (%d%%) — %s', $record->suggestion_label, (int) round(((float) $record->suggestion_confidence) * 100), __("magazijn.candidates.reasons.{$record->suggestion_reason}"));
    }

    public static function table(Table $table): Table
    {
        $users = app(config('auth.providers.users.model'))->getTable();
        $media = app(config('media-library.media_model'))->getTable();

        return BertelsTable::apply($table, 'products')
            ->defaultSort('created_at', 'desc')
            ->recordActionsColumnLabel(__('magazijn.candidates.fields.resolve'))
            ->columns([
                ViewColumn::make('photo')
                    ->label(__('magazijn.candidates.fields.photo'))
                    ->view('filament.bertels.columns.candidate-photo')
                    ->disabledClick() // MAG-30: the thumbnail opens the large photo, not the row
                    ->width('64px')
                    // with or without a photo (the `photos` collection): without first when ascending
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        "exists (select 1 from `$media` where `$media`.model_type = ? and `$media`.model_id = magazijn_candidates.id and `$media`.collection_name = 'photos') ".TableSort::direction($direction),
                        [(new Candidate)->getMorphClass()],
                    )),
                TextColumn::make('barcode')
                    ->label(__('magazijn.fields.barcode'))
                    ->width('130px')
                    ->searchable()
                    ->copyable()
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, 'magazijn_candidates.barcode', $direction)),
                TextColumn::make('description')->label(__('magazijn.fields.name'))->weight('medium')->searchable()->sortable()->wrap(),
                TextColumn::make('latestCount.quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->width('92px')
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->placeholder(__('magazijn.stock.not_counted'))
                    ->alignEnd()
                    // the LATEST count (highest id, not voided), not the biggest or the oldest; a counted 0 is a value
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast(
                        $query,
                        CandidateCount::query()->select('quantity')->whereColumn('magazijn_candidate_counts.candidate_id', 'magazijn_candidates.id')->whereNull('magazijn_candidate_counts.voided_at')->orderByDesc('magazijn_candidate_counts.id')->limit(1),
                        $direction,
                    )),
                TextColumn::make('location')
                    ->label(__('magazijn.fields.location'))
                    ->width('84px')
                    ->getStateUsing(fn (Candidate $record): ?string => static::location($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q->whereLike('warehouse', "%$search%")->orWhereLike('position', "%$search%")))
                    ->placeholder('—')
                    // natural order by warehouse, then position; empty when both are missing
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::natural(
                        TableSort::natural(
                            $query->orderByRaw("(nullif(trim(magazijn_candidates.warehouse), '') is null and nullif(trim(magazijn_candidates.position), '') is null)"),
                            'magazijn_candidates.warehouse',
                            $direction,
                        ),
                        'magazijn_candidates.position',
                        $direction,
                    )),
                TextColumn::make('reporter.name')
                    ->label(__('magazijn.candidates.fields.reported_by'))
                    ->width('108px')
                    ->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)
                    ->placeholder('—')
                    // users by name, guests after them by the login they chose, nobody last
                    ->sortable(query: function (Builder $query, string $direction) use ($users): Builder {
                        $name = "(select `$users`.name from `$users` where `$users`.id = magazijn_candidates.reported_by)";

                        return TableSort::ranked(
                            $query,
                            "case when magazijn_candidates.guest_cafca_user_id is not null then 1 when $name is not null then 0 else 2 end",
                            "case when magazijn_candidates.guest_cafca_user_id is not null then coalesce(magazijn_candidates.guest_cafca_login, '') else $name end",
                            $direction,
                        );
                    }),
                TextColumn::make('created_at')
                    ->label(__('magazijn.candidates.fields.reported_at'))
                    ->width('110px')
                    ->dateTime('d/m/Y')
                    ->description(fn (Candidate $record): ?string => $record->created_at?->format('H:i'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy('magazijn_candidates.created_at', TableSort::direction($direction))
                        ->orderBy('magazijn_candidates.id', TableSort::direction($direction))),
                TextColumn::make('status')
                    ->label(__('magazijn.candidates.fields.status'))
                    // one-line badge: wide enough for the longest label of the locale («Aangemaakt in CAFCA» / «Created in CAFCA») with its icon
                    ->width('136px')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.candidates.statuses.$state"))
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        Candidate::PENDING => Heroicon::Clock,
                        Candidate::EXISTING => Heroicon::Link,
                        Candidate::CREATED_IN_CAFCA => Heroicon::Check,
                        Candidate::DUPLICATE => Heroicon::DocumentDuplicate,
                        default => Heroicon::XMark,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        Candidate::PENDING => 'warning',
                        Candidate::REJECTED => 'danger',
                        Candidate::DUPLICATE => 'gray',
                        default => 'success',
                    })
                    // logical order, not alphabetical
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        'field(magazijn_candidates.status, '.implode(', ', array_fill(0, count(Candidate::STATUSES), '?')).') '.TableSort::direction($direction),
                        Candidate::STATUSES,
                    )),
                TextColumn::make('suggestion')
                    ->label(__('magazijn.candidates.fields.suggestion'))
                    ->getStateUsing(fn (Candidate $record): ?string => static::suggestionText($record))
                    // two lines: the article and the percentage, the reason below
                    ->formatStateUsing(fn (?string $state, Candidate $record): ?string => $state === null ? null : sprintf('%s (%d%%)', $record->suggestion_label, (int) round(((float) $record->suggestion_confidence) * 100)))
                    ->description(fn (Candidate $record): ?string => $record->suggestion_type === null ? null : __("magazijn.candidates.reasons.{$record->suggestion_reason}"))
                    ->wrap()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, 'magazijn_candidates.suggestion_confidence', $direction))
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label(__('magazijn.candidates.fields.source'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => collect(Candidate::SOURCES)->mapWithKeys(fn (string $source): array => [$source => __("magazijn.candidates.sources.$source")])->all()),
                TernaryFilter::make('has_suggestion')
                    ->label(__('magazijn.candidates.fields.suggestion'))
                    ->placeholder(__('magazijn.table.all'))
                    ->trueLabel(__('magazijn.candidates.filters.with_suggestion'))
                    ->falseLabel(__('magazijn.candidates.filters.without_suggestion'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('suggestion_confidence', '>=', self::SUGGESTION_THRESHOLD),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q->whereNull('suggestion_confidence')->orWhere('suggestion_confidence', '<', self::SUGGESTION_THRESHOLD)),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->recordActions([
                BertelsTable::iconAction(MarkCandidateExistingAction::make(), 'gray'),
                BertelsTable::iconAction(MarkCandidateCreatedAction::make(), 'success'),
                BertelsTable::iconAction(MarkCandidateDuplicateAction::make(), 'gray'),
                BertelsTable::iconAction(RejectCandidateAction::make(), 'danger'),
            ])
            ->toolbarActions([
                ExportCandidatesAction::bulk(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('magazijn.candidates.sections.data'))->columns(3)->schema([
                TextEntry::make('barcode')->label(__('magazijn.fields.barcode'))->placeholder('—'),
                TextEntry::make('description')->label(__('magazijn.fields.name')),
                TextEntry::make('brand')->label(__('magazijn.fields.brand'))->placeholder('—'),
                TextEntry::make('supplier_reference')->label(__('magazijn.candidates.fields.supplier_reference'))->placeholder('—'),
                TextEntry::make('unit')->label(__('magazijn.fields.unit'))->placeholder('—'),
                TextEntry::make('location')->label(__('magazijn.fields.location'))->getStateUsing(fn (Candidate $record): ?string => static::location($record))->placeholder('—'),
                TextEntry::make('latestCount.quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->placeholder(__('magazijn.stock.not_counted')),
                TextEntry::make('reporter.name')->label(__('magazijn.candidates.fields.reported_by'))->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)->placeholder('—'),
                TextEntry::make('created_at')->label(__('magazijn.candidates.fields.reported_at'))->dateTime('d/m/Y H:i'),
                TextEntry::make('source')->label(__('magazijn.candidates.fields.source'))->formatStateUsing(fn (string $state): string => __("magazijn.candidates.sources.$state")),
                TextEntry::make('status')->label(__('magazijn.candidates.fields.status'))->badge()->formatStateUsing(fn (string $state): string => __("magazijn.candidates.statuses.$state")),
                TextEntry::make('reason')->label(__('magazijn.candidates.fields.reason'))->placeholder('—')->visible(fn (Candidate $record): bool => $record->reason !== null),
                TextEntry::make('duplicateOf.description')
                    ->label(__('magazijn.candidates.fields.duplicate_of'))
                    ->formatStateUsing(fn ($state, Candidate $record): string => '#'.$record->duplicate_of_id.' '.$state)
                    ->url(fn (Candidate $record): string => static::getUrl('view', ['record' => $record->duplicate_of_id]))
                    ->visible(fn (Candidate $record): bool => $record->duplicate_of_id !== null),
                TextEntry::make('matchedProduct.reference')->label(__('magazijn.candidates.fields.matched_product'))->placeholder('—')->visible(fn (Candidate $record): bool => $record->matched_product_id !== null),
                TextEntry::make('resolver.name')->label(__('magazijn.candidates.fields.resolved_by'))->placeholder('—')->visible(fn (Candidate $record): bool => $record->resolved_by !== null),
                TextEntry::make('resolved_at')->label(__('magazijn.candidates.fields.resolved_at'))->dateTime('d/m/Y H:i')->visible(fn (Candidate $record): bool => $record->resolved_at !== null),
            ]),
            Section::make(__('magazijn.candidates.sections.suggestions'))->schema([
                TextEntry::make('suggestions')
                    ->hiddenLabel()
                    ->getStateUsing(fn (Candidate $record): array => static::suggestionLines($record))
                    ->listWithLineBreaks()
                    ->placeholder(__('magazijn.candidates.no_suggestions')),
            ]),
            Section::make(__('magazijn.candidates.sections.photos'))->schema([
                // MAG-30: each photo opens its own image large
                ViewEntry::make('photos')->hiddenLabel()->view('filament.bertels.entries.candidate-photos'),
            ]),
        ]);
    }

    /** All the "Lijkt op…" lines of a candidate, computed now: "ARM-LED-400 — Led-armatuur (99%, Zelfde EAN)". @return list<string> */
    public static function suggestionLines(Candidate $record): array
    {
        return array_map(
            fn (array $s): string => sprintf(
                '%s%s (%d%%, %s)%s',
                $s['type'] === 'candidate' ? __('magazijn.candidates.other_candidate').': ' : '',
                $s['reference'] !== null ? $s['reference'].' — '.$s['label'] : $s['label'],
                (int) round($s['confidence'] * 100),
                __("magazijn.candidates.reasons.{$s['reason']}"),
                $s['strength'] === CandidateMatcher::STRONG ? ' ★' : '',
            ),
            app(CandidateMatcher::class)->suggest($record->barcode, $record->description, null, $record->supplier_reference, $record->id),
        );
    }

    public static function location(Candidate $record): ?string
    {
        $place = array_filter([$record->warehouse, $record->position], static fn (?string $part) => $part !== null && $part !== '');

        return $place === [] ? null : implode(' / ', $place);
    }

    public static function getRelations(): array
    {
        return [
            CandidateCountsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCandidates::route('/'),
            'view' => ViewCandidate::route('/{record}'),
        ];
    }
}
