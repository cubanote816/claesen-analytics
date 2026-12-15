<?php

namespace Modules\Safety\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Filament\Actions\ViewAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\RestoreAction;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Eloquent\Builder;
use Filament\Notifications\Notification;
use Modules\Safety\Filament\Resources\InspectionResource\Pages;
use Modules\Safety\Models\Answer;
use Modules\Safety\Models\Inspection;
use Modules\Safety\Services\InspectionDateCorrectionService;

class InspectionResource extends Resource
{
    protected static ?string $model = Inspection::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-shield-check';

    // CLA-581: InspectionPolicy is registered but has no viewAny() method, so Filament still
    // falls through to its default-allow for any panel user — same gap as Performance\ProjectResource
    // et al., just via a different code path. Exclude technician from the default-allow.
    public static function canAccess(): bool
    {
        return ! (auth()->user()?->hasRole('technician') ?? false);
    }

    public static function getNavigationLabel(): string
    {
        return __('safety::inspections.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('safety::inspections.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('safety::inspections.plural_model_label');
    }

    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.safety_vca');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('10s')
            ->columns([
                Tables\Columns\TextColumn::make('type')
                    ->label(__('safety::inspections.columns.type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'inspection' => __('safety::inspections.types.inspection'),
                        'incident'   => __('safety::inspections.types.incident'),
                        default      => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'inspection' => 'success',
                        'incident' => 'warning',
                        default => 'gray',
                    }),
                // CLA-827: the project name on top, the CAFCA code underneath.
                Tables\Columns\TextColumn::make('project_id')
                    ->label(__('safety::inspections.columns.project'))
                    ->formatStateUsing(fn (string $state, Inspection $record): string => $record->project?->display_name ?? $state)
                    ->description(fn (Inspection $record): ?string => $record->project ? $record->project_id : null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query): Builder => $query
                            ->where('project_id', 'like', "%{$search}%")
                            ->orWhereHas('project', fn (Builder $project): Builder => $project
                                ->where('descr', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%")),
                    ))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        DB::raw(self::projectNameSortExpression()),
                        $direction,
                    )),
                Tables\Columns\TextColumn::make('user.name')
                    ->label(__('safety::inspections.columns.inspector'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('checklist.name')
                    ->label(__('safety::inspections.columns.checklist'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('completed_at')
                    ->label(__('safety::inspections.columns.date'))
                    ->dateTime('d-m-Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('has_pdf')
                    ->label('PDF')
                    ->badge()
                    ->state(fn(Inspection $record): string => $record->pdf_path
                        ? __('safety::inspections.pdf_status.generated')
                        : __('safety::inspections.pdf_status.not_generated'))
                    ->color(fn(string $state): string => $state === __('safety::inspections.pdf_status.generated') ? 'success' : 'gray'),
            ])
            ->filters([
                TrashedFilter::make()
                    ->visible(fn () => auth()->user()?->hasRole('super_admin')),

                Filter::make('has_nok')
                    ->label(__('safety::inspections.filters.has_nok'))
                    ->query(fn(Builder $query) => $query->whereHas('answers', fn($q) => $q->where('status', 'nok'))),

                Filter::make('from')
                    ->form([
                        DatePicker::make('from')
                            ->label(__('safety::inspections.filters.from'))
                            ->displayFormat('d-m-Y'),
                    ])
                    ->query(fn(Builder $query, array $data) => $query->when($data['from'], fn($q, $date) => $q->whereDate('completed_at', '>=', $date)))
                    ->indicateUsing(fn(array $data) => $data['from'] ? __('safety::inspections.filters.from') . ': ' . $data['from'] : null),

                Filter::make('until')
                    ->form([
                        DatePicker::make('until')
                            ->label(__('safety::inspections.filters.until'))
                            ->displayFormat('d-m-Y'),
                    ])
                    ->query(fn(Builder $query, array $data) => $query->when($data['until'], fn($q, $date) => $q->whereDate('completed_at', '<=', $date)))
                    ->indicateUsing(fn(array $data) => $data['until'] ? __('safety::inspections.filters.until') . ': ' . $data['until'] : null),
            ])
            ->filtersFormColumns(3)
            ->filtersLayout(\Filament\Tables\Enums\FiltersLayout::AboveContent)
            ->actions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('download_pdf')
                        ->label(__('safety::inspections.actions.download_pdf'))
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn (Inspection $record): ?string => $record->pdf_path ? route('safety.admin.pdf', $record) : null)
                        ->openUrlInNewTab()
                        ->visible(fn(Inspection $record): bool => !empty($record->pdf_path)),
                    Action::make('regenerate_pdf')
                        ->label(__('safety::inspections.actions.regenerate_pdf'))
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->hidden(fn (Inspection $record): bool => (bool) $record->deleted_at)
                        ->action(function (Inspection $record) {
                            try {
                                \Modules\Safety\Jobs\GenerateSafetyPdfJob::dispatchSync($record->id, auth()->id());

                                Notification::make()
                                    ->title(__('safety::inspections.actions.regenerate_success'))
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title(__('safety::inspections.actions.regenerate_error'))
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->persistent()
                                    ->send();

                                \Illuminate\Support\Facades\Log::error("PDF Generation failed for inspection {$record->id}: " . $e->getMessage());
                            }
                        }),

                    // CLA-826: correct the date of an inspection submitted later than it was done.
                    Action::make('correct_date')
                        ->label(__('safety::inspections.actions.correct_date'))
                        ->icon('heroicon-o-calendar-days')
                        ->color('gray')
                        // trashed() is checked here too: Gate::before lets super_admin past the policy.
                        ->visible(fn (Inspection $record): bool => ! $record->trashed() && (bool) auth()->user()?->can('correctDate', $record))
                        ->modalHeading(__('safety::inspections.actions.correct_date'))
                        ->modalDescription(__('safety::inspections.correct_date.description'))
                        ->fillForm(fn (Inspection $record): array => [
                            'completed_at' => $record->completed_at,
                        ])
                        ->schema([
                            DateTimePicker::make('completed_at')
                                ->label(__('safety::inspections.columns.date'))
                                ->seconds(false)
                                ->required()
                                // No minDate()/maxDate(): they add Filament's own validation messages;
                                // the service owns the rules and their exact wording.
                                ->rule(fn (Inspection $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                                    $violation = filled($value)
                                        ? app(InspectionDateCorrectionService::class)->violation($record, Carbon::parse($value))
                                        : null;

                                    if ($violation !== null) {
                                        $fail($violation);
                                    }
                                }),
                            Textarea::make('reason')
                                ->label(__('safety::inspections.correct_date.reason'))
                                ->required()
                                ->maxLength(500)
                                ->rows(3),
                        ])
                        ->action(function (Inspection $record, array $data): void {
                            abort_if($record->trashed() || ! auth()->user()?->can('correctDate', $record), 403);

                            app(InspectionDateCorrectionService::class)->correct(
                                $record,
                                Carbon::parse($data['completed_at']),
                                $data['reason'],
                                auth()->user(),
                            );

                            Notification::make()
                                ->title(__('safety::inspections.actions.correct_date_success'))
                                ->success()
                                ->send();
                        }),

                    Action::make('archive')
                        ->label(__('safety::inspections.actions.archive'))
                        ->icon('heroicon-o-archive-box-x-mark')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading(__('safety::inspections.actions.archive_heading'))
                        ->modalDescription(__('safety::inspections.actions.archive_description'))
                        ->modalSubmitActionLabel(__('safety::inspections.actions.archive_confirm'))
                        ->visible(fn (Inspection $record): bool =>
                            auth()->user()?->hasRole('super_admin') && ! $record->deleted_at
                        )
                        ->action(fn (Inspection $record) => $record->delete()),

                    RestoreAction::make()
                        ->visible(fn (Inspection $record): bool =>
                            auth()->user()?->hasRole('super_admin') && (bool) $record->deleted_at
                        ),
                ])->button()->label(__('safety::inspections.actions.group_label')),
            ])
            ->bulkActions([])
            ->defaultSort('completed_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('safety::inspections.sections.details'))
                    ->schema([
                        TextEntry::make('type')
                            ->label(__('safety::inspections.columns.type'))
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'inspection' => __('safety::inspections.types.inspection'),
                                'incident'   => __('safety::inspections.types.incident'),
                                default      => $state,
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'inspection' => 'success',
                                'incident' => 'warning',
                                default => 'gray',
                            }),
                        TextEntry::make('project_id')
                            ->label(__('safety::inspections.columns.project'))
                            ->formatStateUsing(fn (string $state, Inspection $record): string => $record->project
                                ? "{$record->project->display_name} ({$state})"
                                : $state),
                        TextEntry::make('user.name')->label(__('safety::inspections.columns.reporter')),
                        TextEntry::make('incidentWorker.name')
                            ->label(__('safety::inspections.columns.involved_worker'))
                            ->visible(fn ($record) => $record->type === 'incident' && $record->incident_worker_id),
                        TextEntry::make('present_workers_names')
                            ->label(__('safety::inspections.columns.present_workers'))
                            ->getStateUsing(fn ($record) => $record->presentWorkers->pluck('name')->join(', ') ?: '-')
                            ->visible(fn ($record) => $record->type === 'inspection'),
                        TextEntry::make('checklist.name')->label(__('safety::inspections.columns.checklist')),
                        TextEntry::make('completed_at')
                            ->label(__('safety::inspections.columns.completed_at'))
                            ->dateTime('d-m-Y H:i:s'),
                    ])
                    ->columns(4)
                    ->columnSpanFull(),

                Section::make(__('safety::inspections.sections.answers'))
                    ->schema([
                        RepeatableEntry::make('answers')
                            ->label('')
                            ->grid(2)
                            ->schema([
                                TextEntry::make('question.text_nl')
                                    ->label(__('safety::inspections.columns.question'))
                                    ->columnSpan(3),
                                TextEntry::make('status')
                                    ->label(__('safety::inspections.columns.type'))
                                    ->badge()
                                    ->color(fn(string $state): string => match ($state) {
                                        'ok' => 'success',
                                        'nok' => 'danger',
                                        'na' => 'gray',
                                        default => 'gray',
                                    })
                                    ->formatStateUsing(fn(string $state): string => match ($state) {
                                        'ok'  => __('safety::inspections.statuses.ok'),
                                        'nok' => __('safety::inspections.statuses.nok'),
                                        'na'  => __('safety::inspections.statuses.na'),
                                        default => $state,
                                    })
                                    ->columnSpan(1),
                                TextEntry::make('remark')
                                    ->label(__('safety::inspections.columns.remark'))
                                    ->default('-')
                                    ->columnSpan(3),
                                ViewEntry::make('photo_path')
                                    ->view('safety::components.infolists.answer-photo')
                                    ->getStateUsing(fn (Answer $record): ?string =>
                                        $record->photo_path ? route('safety.admin.photo', $record) : null)
                                    ->hidden(fn ($state) => empty($state))
                                    ->columnSpan(1),
                            ])->columns(4),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInspections::route('/'),
            'view' => Pages\ViewInspection::route('/{record}'),
        ];
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()
            ->with('project')
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    /**
     * CLA-827: sort by the name the column shows: MirrorProject::display_name (descr, then
     * name), or the code when the project is not in the mirror.
     */
    private static function projectNameSortExpression(): string
    {
        return "COALESCE((SELECT COALESCE(NULLIF(TRIM(p.descr), ''), NULLIF(TRIM(p.name), ''))"
            . ' FROM intelligence_mirror_projects p WHERE p.id = safety_inspections.project_id),'
            . ' safety_inspections.project_id)';
    }
}
