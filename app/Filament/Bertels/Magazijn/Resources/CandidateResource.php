<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources;

use App\Filament\Bertels\Magazijn\Actions\ExportCandidatesAction;
use App\Filament\Bertels\Magazijn\Actions\MarkCandidateCreatedAction;
use App\Filament\Bertels\Magazijn\Actions\MarkCandidateExistingAction;
use App\Filament\Bertels\Magazijn\Actions\RejectCandidateAction;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ViewCandidate;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\RelationManagers\CandidateCountsRelationManager;
use BackedEnum;
use Filament\Infolists\Components\SpatieMediaLibraryImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Magazijn\Models\Candidate;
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

    protected static ?int $navigationSort = 2;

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
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                SpatieMediaLibraryImageColumn::make('photo')
                    ->label(__('magazijn.candidates.fields.photo'))
                    ->collection('photos')
                    ->limit(1)
                    ->imageSize(40),
                TextColumn::make('barcode')->label(__('magazijn.fields.barcode'))->searchable()->copyable()->placeholder('—'),
                TextColumn::make('description')->label(__('magazijn.fields.name'))->searchable()->sortable()->wrap(),
                TextColumn::make('latestCount.quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->placeholder(__('magazijn.stock.not_counted'))
                    ->alignEnd(),
                TextColumn::make('location')
                    ->label(__('magazijn.fields.location'))
                    ->getStateUsing(fn (Candidate $record): ?string => static::location($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q->whereLike('warehouse', "%$search%")->orWhereLike('position', "%$search%")))
                    ->placeholder('—'),
                TextColumn::make('reporter.name')->label(__('magazijn.candidates.fields.reported_by'))->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)->placeholder('—'),
                TextColumn::make('created_at')->label(__('magazijn.candidates.fields.reported_at'))->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')
                    ->label(__('magazijn.candidates.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.candidates.statuses.$state"))
                    ->color(fn (string $state): string => match ($state) {
                        Candidate::PENDING => 'warning',
                        Candidate::REJECTED => 'danger',
                        default => 'success',
                    }),
                TextColumn::make('suggestion')
                    ->label(__('magazijn.candidates.fields.suggestion'))
                    ->getStateUsing(fn (Candidate $record): ?string => static::suggestionText($record))
                    ->wrap()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('suggestion_confidence', $direction === 'desc' ? 'desc' : 'asc'))
                    ->placeholder('—'),
            ])
            ->groups([
                Group::make('suggestion_label')->label(__('magazijn.candidates.fields.suggestion'))->collapsible(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('magazijn.candidates.fields.status'))
                    ->options(fn (): array => collect(Candidate::STATUSES)->mapWithKeys(fn (string $status): array => [$status => __("magazijn.candidates.statuses.$status")])->all())
                    ->default(Candidate::PENDING),
                SelectFilter::make('source')
                    ->label(__('magazijn.candidates.fields.source'))
                    ->options(fn (): array => collect(Candidate::SOURCES)->mapWithKeys(fn (string $source): array => [$source => __("magazijn.candidates.sources.$source")])->all()),
                TernaryFilter::make('has_suggestion')
                    ->label(__('magazijn.candidates.fields.suggestion'))
                    ->placeholder(__('magazijn.archive.matched.all'))
                    ->trueLabel(__('magazijn.candidates.filters.with_suggestion'))
                    ->falseLabel(__('magazijn.candidates.filters.without_suggestion'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('suggestion_confidence', '>=', self::SUGGESTION_THRESHOLD),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q->whereNull('suggestion_confidence')->orWhere('suggestion_confidence', '<', self::SUGGESTION_THRESHOLD)),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->recordActions([
                MarkCandidateExistingAction::make(),
                MarkCandidateCreatedAction::make(),
                RejectCandidateAction::make(),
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
                SpatieMediaLibraryImageEntry::make('photos')->hiddenLabel()->collection('photos')->imageHeight(160),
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
