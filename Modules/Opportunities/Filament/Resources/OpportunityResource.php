<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources;

use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ListOpportunities;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers\CommercialOutcomeHistoryRelationManager;
use Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers\CostAssessmentsRelationManager;
use Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers\FeedbackHistoryRelationManager;
use Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers\PursuitHistoryRelationManager;
use Modules\Opportunities\Models\NoticeAccreditation;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Support\OpportunityRanking;

/**
 * CLA-418 (OPP-007) — the module's first Filament surface. Read-only: every
 * write goes through OpportunityFeedbackService via header Actions on
 * ViewOpportunity (Work Unit 4), never through Filament's own CRUD.
 */
class OpportunityResource extends Resource
{
    protected static ?string $model = Opportunity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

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

    /**
     * CLA-618 (OPP-027) — same BETA marker as the works-lead list, at the user's
     * request. I had argued this screen was not beta; the user's point wins: for
     * whoever uses the system all of this is new, and a badge on one of three new
     * screens says less than a badge on all three.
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
        return __('opportunities::resource.opportunities.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('opportunities::resource.opportunities.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('opportunities::resource.opportunities.plural_label');
    }

    /**
     * CLA-750 (S4) — the erkenning the latest notice requires, e.g.
     * "D18 · klasse 1, P1 · klasse 3" (sorted by category). Display only: the
     * comparison with Claesen's own erkenning is CLA-750 T3. A notice without
     * rows reads as an explicit "none required or not stated", never blank.
     */
    public static function requiredAccreditation(Opportunity $record): string
    {
        $accreditations = $record->latestNotice?->accreditations->sortBy('category') ?? collect();

        if ($accreditations->isEmpty()) {
            return __('opportunities::resource.opportunities.no_accreditation');
        }

        return $accreditations
            ->map(fn (NoticeAccreditation $row): string => __('opportunities::resource.opportunities.accreditation_item', [
                'category' => $row->category,
                'class' => $row->class,
            ]))
            ->implode(', ');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('opportunities::resource.opportunities.notice_section'))
                ->icon(Heroicon::OutlinedDocumentText)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('latestNotice.title')
                        ->label(__('opportunities::resource.opportunities.fields.title'))
                        ->placeholder(__('opportunities::resource.opportunities.no_notice')),
                    TextEntry::make('latestNotice.description')
                        ->label(__('opportunities::resource.opportunities.fields.description'))
                        ->columnSpanFull(),
                    TextEntry::make('latestNotice.buyer.display_name')
                        ->label(__('opportunities::resource.opportunities.fields.buyer')),
                    TextEntry::make('latestNotice.country_code')
                        ->label(__('opportunities::resource.opportunities.fields.country')),
                    // A list state is formatted item by item by Filament, so a
                    // closure typed ?array crashed on every notice with codes.
                    TextEntry::make('latestNotice.cpv_codes')
                        ->label(__('opportunities::resource.opportunities.fields.cpv_codes'))
                        ->separator(', ')
                        ->placeholder('—'),
                    TextEntry::make('latestNotice.submission_deadline_at')
                        ->label(__('opportunities::resource.opportunities.fields.deadline'))
                        ->dateTime(),
                    TextEntry::make('required_accreditation')
                        ->label(__('opportunities::resource.opportunities.fields.required_accreditation'))
                        ->state(fn (Opportunity $record): string => static::requiredAccreditation($record)),
                    TextEntry::make('latestNotice.value_amount')
                        ->label(__('opportunities::resource.opportunities.fields.value'))
                        ->formatStateUsing(function (Opportunity $record): string {
                            $notice = $record->latestNotice;
                            if ($notice === null || $notice->value_amount === null) {
                                return '—';
                            }

                            return trim("{$notice->value_amount} {$notice->value_currency}");
                        }),
                ]),

            Section::make(__('opportunities::resource.opportunities.evaluation_section'))
                ->icon(Heroicon::OutlinedSparkles)
                ->columnSpanFull()
                ->visible(fn (Opportunity $record): bool => $record->latestEvaluation !== null)
                ->schema([
                    TextEntry::make('ai_disclosure')
                        ->hiddenLabel()
                        ->state(__('opportunities::resource.opportunities.ai_disclosure'))
                        ->badge()
                        ->color('info')
                        ->columnSpanFull(),
                    TextEntry::make('latestEvaluation.tier')
                        ->label(__('opportunities::resource.opportunities.fields.tier'))
                        ->badge()
                        ->formatStateUsing(fn (?EvaluationTier $state): ?string => $state?->value),
                    TextEntry::make('latestEvaluation.fit_score')
                        ->label(__('opportunities::resource.opportunities.fields.fit_score'))
                        ->placeholder('—'),
                    TextEntry::make('latestEvaluation.evidence_coverage')
                        ->label(__('opportunities::resource.opportunities.fields.evidence_coverage'))
                        ->placeholder('—'),
                    TextEntry::make('latestEvaluation.profitability_status')
                        ->label(__('opportunities::resource.opportunities.fields.profitability_status'))
                        ->badge()
                        ->formatStateUsing(fn (?ProfitabilityStatus $state): ?string => $state?->value),
                    TextEntry::make('latestEvaluation.ai_status')
                        ->label(__('opportunities::resource.opportunities.fields.ai_status'))
                        ->badge()
                        ->formatStateUsing(fn (?ExtractionStatus $state): ?string => $state?->value),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => OpportunityRanking::apply($query->with(['latestNotice.accreditations', 'latestEvaluation'])))
            ->columns([
                TextColumn::make('latestNotice.title')
                    ->label(__('opportunities::resource.opportunities.fields.title'))
                    ->placeholder(__('opportunities::resource.opportunities.no_notice'))
                    ->searchable()
                    ->limit(60),
                TextColumn::make('latestNotice.country_code')
                    ->label(__('opportunities::resource.opportunities.fields.country'))
                    ->badge(),
                TextColumn::make('latestNotice.submission_deadline_at')
                    ->label(__('opportunities::resource.opportunities.fields.deadline'))
                    ->dateTime(),
                TextColumn::make('required_accreditation')
                    ->label(__('opportunities::resource.opportunities.fields.required_accreditation'))
                    ->state(fn (Opportunity $record): string => static::requiredAccreditation($record)),
                TextColumn::make('latestEvaluation.tier')
                    ->label(__('opportunities::resource.opportunities.fields.tier'))
                    ->badge()
                    ->placeholder(__('opportunities::resource.opportunities.no_evaluation'))
                    ->formatStateUsing(fn (?EvaluationTier $state): ?string => $state?->value),
                TextColumn::make('latestEvaluation.fit_score')
                    ->label(__('opportunities::resource.opportunities.fields.fit_score')),
                TextColumn::make('latestEvaluation.profitability_status')
                    ->label(__('opportunities::resource.opportunities.fields.profitability_status'))
                    ->badge()
                    ->formatStateUsing(fn (?ProfitabilityStatus $state): ?string => $state?->value),
            ])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpportunities::route('/'),
            'view' => ViewOpportunity::route('/{record}'),
        ];
    }

    public static function getRelations(): array
    {
        return [
            FeedbackHistoryRelationManager::class,
            PursuitHistoryRelationManager::class,
            CommercialOutcomeHistoryRelationManager::class,
            CostAssessmentsRelationManager::class,
        ];
    }
}
