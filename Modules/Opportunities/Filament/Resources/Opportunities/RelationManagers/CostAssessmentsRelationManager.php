<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Opportunities\Enums\CostCategory;
use Modules\Opportunities\Models\CostAssessment;

/**
 * CLA-585 (OPP-016) — the write surface the economic axis never had.
 * CostAssessment was fully implemented on the read side (EvaluationInput ->
 * EconomicAttractivenessScorer) but nothing could create one, so
 * `economic_attractiveness` stayed `known: false` and no opportunity could
 * ever leave `needs_review` (measured 39/39 in CLA-582).
 *
 * Append-only like the other history relations here: rows can be created and
 * read, never edited or deleted. A correction is a new assessment, and the
 * scorer reads the latest one, so the superseded figures stay auditable.
 *
 * Same roles as the surrounding OpportunityResource: super_admin and admin.
 */
class CostAssessmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'costAssessments';

    /**
     * Mirrors the `required_cost_categories` scoring parameter. The scorer
     * abandons the whole axis if any of these is missing from an assessment,
     * so the form pre-seeds exactly these four rather than letting someone
     * save an assessment that can never produce a score.
     */
    private const REQUIRED_CATEGORIES = [
        CostCategory::Execution,
        CostCategory::Transport,
        CostCategory::Lodging,
        CostCategory::PerDiem,
    ];

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('opportunities::resource.opportunities.relations.cost_assessments');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    /**
     * Verified not to be load-bearing today: with no CostAssessment policy
     * registered, Filament already permits the action for anyone who can see
     * the relation, and canViewForRecord() above is what actually restricts
     * that. Kept because this is a write boundary on figures that feed a
     * Bid/No-Bid margin — if a Filament upgrade ever changed that permissive
     * default, the roles allowed to write should be stated here, not
     * inherited silently.
     */
    public function canCreate(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    /**
     * OpportunityResource has no Edit page — it is List + View — and Filament
     * makes relation managers read-only on a View page by default. Recording
     * costs is the one write this resource intentionally offers, so the
     * default is opted out of here rather than by adding an Edit page that
     * would also expose the append-only history to editing.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Repeater::make('lines')
                ->label(__('opportunities::resource.opportunities.relations.cost_lines'))
                ->helperText(__('opportunities::resource.opportunities.relations.cost_lines_help'))
                ->schema([
                    Select::make('category')
                        ->label(__('opportunities::resource.opportunities.relations.cost_category'))
                        ->options(self::categoryOptions())
                        ->distinct()
                        ->required(),
                    Select::make('applicability')
                        ->label(__('opportunities::resource.opportunities.relations.cost_applicability'))
                        ->options([
                            'applies' => __('opportunities::resource.opportunities.relations.cost_applies'),
                            'not_applicable' => __('opportunities::resource.opportunities.relations.cost_not_applicable'),
                        ])
                        ->default('applies')
                        ->live()
                        ->required(),
                    TextInput::make('amount')
                        ->label(__('opportunities::resource.opportunities.relations.cost_amount'))
                        ->numeric()
                        ->minValue(0)
                        ->visible(fn (Get $get): bool => $get('applicability') === 'applies')
                        ->required(fn (Get $get): bool => $get('applicability') === 'applies'),
                    // Fixed to the threshold currency on purpose: the scorer
                    // discards the whole assessment if any line's currency
                    // differs from min_margin's, so offering a free choice
                    // would only let someone build an unusable assessment.
                    TextInput::make('currency')
                        ->label(__('opportunities::resource.opportunities.relations.cost_currency'))
                        ->default('EUR')
                        ->disabled()
                        ->dehydrated()
                        ->visible(fn (Get $get): bool => $get('applicability') === 'applies'),
                    Textarea::make('note')
                        ->label(__('opportunities::resource.opportunities.relations.cost_note'))
                        ->helperText(__('opportunities::resource.opportunities.relations.cost_note_help'))
                        ->rows(2)
                        ->visible(fn (Get $get): bool => $get('applicability') === 'not_applicable')
                        ->required(fn (Get $get): bool => $get('applicability') === 'not_applicable'),
                ])
                ->default(self::requiredLineDefaults())
                ->minItems(count(self::REQUIRED_CATEGORIES))
                ->columns(2)
                ->required(),
            Textarea::make('rationale')
                ->label(__('opportunities::resource.opportunities.relations.rationale'))
                ->rows(3)
                ->maxLength(2000),
            TextInput::make('evidence_locator')
                ->label(__('opportunities::resource.opportunities.relations.evidence'))
                ->helperText(__('opportunities::resource.opportunities.relations.evidence_help'))
                ->maxLength(1024),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('actor'))
            ->columns([
                TextColumn::make('assessed_at')
                    ->label(__('opportunities::resource.opportunities.relations.when'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('lines')
                    ->label(__('opportunities::resource.opportunities.relations.cost_total'))
                    ->formatStateUsing(fn ($state): string => self::formatTotal($state)),
                TextColumn::make('rationale')
                    ->label(__('opportunities::resource.opportunities.relations.rationale'))
                    ->limit(80)
                    ->placeholder('—'),
                TextColumn::make('actor.name')
                    ->label(__('opportunities::resource.opportunities.relations.actor'))
                    ->placeholder('—'),
            ])
            ->defaultSort('assessed_at', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label(__('opportunities::resource.opportunities.relations.cost_create'))
                    ->mutateDataUsing(function (array $data): array {
                        $userId = auth()->id();

                        return [
                            ...$data,
                            'lines' => self::cleanLines($data['lines'] ?? []),
                            'actor_user_id' => $userId,
                            'actor_user_id_snapshot' => $userId,
                            'assessed_at' => now(),
                        ];
                    }),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    /**
     * Strips the keys the model forbids for the chosen applicability — a
     * not_applicable line must carry no amount or currency at all, and the
     * form keeps those fields in the payload even when hidden.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private static function cleanLines(array $lines): array
    {
        return array_values(array_map(static function (array $line): array {
            if (($line['applicability'] ?? null) === 'not_applicable') {
                unset($line['amount'], $line['currency']);

                return $line;
            }

            unset($line['note']);

            return $line;
        }, $lines));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function requiredLineDefaults(): array
    {
        return array_map(
            static fn (CostCategory $category): array => [
                'category' => $category->value,
                'applicability' => 'applies',
                'currency' => 'EUR',
            ],
            self::REQUIRED_CATEGORIES
        );
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        $options = [];

        foreach (CostCategory::cases() as $case) {
            $options[$case->value] = __("opportunities::resource.opportunities.relations.cost_category_{$case->value}");
        }

        return $options;
    }

    private static function formatTotal(mixed $lines): string
    {
        if (! is_array($lines)) {
            return '—';
        }

        $total = 0.0;

        foreach ($lines as $line) {
            if (($line['applicability'] ?? null) === 'applies') {
                $total += (float) ($line['amount'] ?? 0);
            }
        }

        return number_format($total, 2).' EUR';
    }

    protected function getRelationshipModel(): string
    {
        return CostAssessment::class;
    }
}
