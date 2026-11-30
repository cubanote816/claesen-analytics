<?php

declare(strict_types=1);

namespace Modules\Mailing\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Mailing\Models\EngagementScore;
use Modules\Mailing\Services\LeadSummaryService;
use Modules\Prospects\Enums\ContactDirection;
use Modules\Prospects\Enums\ContactMethod;
use Modules\Prospects\Filament\Resources\Prospects\ProspectResource;
use Modules\Prospects\Models\ContactLog;
use Modules\Prospects\Models\Region;

/**
 * CLA-713 (S7a-S7d): prospects with an engagement score (CLA-712) that
 * management still has to follow up, highest score first. A prospect is
 * hidden once a contact is logged at or after its last human activity, and
 * comes back if it shows new activity later (rule "A").
 */
class HotLeadsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedFire;

    protected static ?string $slug = 'hot-leads';

    protected static ?int $navigationSort = 2;

    protected string $view = 'mailing::filament.pages.hot-leads';

    /**
     * CLA-715: last AI summary asked for on this page; shown above the table,
     * never stored.
     *
     * @var array{prospect: string, summary: string, next_step: string, email_subject: string, email_body: string}|null
     */
    #[Locked]
    public ?array $aiSummary = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.growth_acquisition');
    }

    public static function getNavigationLabel(): string
    {
        return __('mailing::hot_leads.navigation_label');
    }

    public function getTitle(): string
    {
        return __('mailing::hot_leads.title');
    }

    public function getSubheading(): ?string
    {
        return __('mailing::hot_leads.subheading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => static::leadsQuery())
            ->defaultSort('score', 'desc')
            ->columns([
                TextColumn::make('prospect.name')
                    ->label(__('mailing::hot_leads.columns.club'))
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('prospect.type')
                    ->label(__('mailing::hot_leads.columns.sport'))
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? ProspectResource::sportLabel($state) : '—')
                    ->toggleable(),
                TextColumn::make('prospect.region.name')
                    ->label(__('mailing::hot_leads.columns.region'))
                    ->toggleable(),
                TextColumn::make('score')
                    ->label(__('mailing::hot_leads.columns.score'))
                    ->numeric(decimalPlaces: 1)
                    ->badge()
                    ->color(fn (float $state): string => $state >= 10 ? 'success' : 'warning')
                    ->sortable(),
                TextColumn::make('reasons')
                    ->label(__('mailing::hot_leads.columns.reasons'))
                    ->state(fn (EngagementScore $record): string => implode(' · ', $record->reasons ?? []))
                    ->wrap(),
                TextColumn::make('last_human_activity_at')
                    ->label(__('mailing::hot_leads.columns.last_activity'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_contacted_at')
                    ->label(__('mailing::hot_leads.columns.last_contact'))
                    ->dateTime()
                    ->placeholder(__('mailing::hot_leads.columns.never'))
                    ->sortable(),
            ])
            ->filters([
                Filter::make('min_score')
                    ->schema([
                        TextInput::make('min_score')
                            ->label(__('mailing::hot_leads.filters.min_score'))
                            ->numeric()
                            ->minValue(0),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['min_score'] ?? null),
                        fn (Builder $query): Builder => $query->where('score', '>=', (float) $data['min_score']),
                    )),
                SelectFilter::make('sport')
                    ->label(__('mailing::hot_leads.filters.sport'))
                    ->options(fn (): array => ProspectResource::sportFilterOptions())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->whereHas('prospect', fn (Builder $q) => $q->where('type', $data['value'])),
                    )),
                SelectFilter::make('region')
                    ->label(__('mailing::hot_leads.filters.region'))
                    ->options(fn (): array => Region::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->whereHas('prospect', fn (Builder $q) => $q->where('region_id', $data['value'])),
                    )),
            ])
            ->recordActions([$this->aiSummaryAction(), static::markContactedAction()])
            ->emptyStateHeading(__('mailing::hot_leads.empty.heading'))
            ->emptyStateDescription(__('mailing::hot_leads.empty.description'));
    }

    /** Scored prospects not yet followed up: no contact logged at or after their last human activity. */
    public static function leadsQuery(): Builder
    {
        $contacts = (new ContactLog)->getTable();
        $scores = (new EngagementScore)->getTable();

        return EngagementScore::query()
            ->select("{$scores}.*")
            ->with('prospect.region')
            ->whereHas('prospect')
            ->addSelect(['last_contacted_at' => ContactLog::query()
                ->selectRaw('max(contacted_at)')
                ->whereColumn("{$contacts}.prospect_id", "{$scores}.prospect_id")])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from($contacts)
                ->whereColumn("{$contacts}.prospect_id", "{$scores}.prospect_id")
                ->whereColumn("{$contacts}.contacted_at", '>=', "{$scores}.last_human_activity_at"));
    }

    public function closeAiSummary(): void
    {
        $this->aiSummary = null;
    }

    /** CLA-715: on-demand AI summary and draft follow-up (S9a-S9d). */
    private function aiSummaryAction(): Action
    {
        return Action::make('ai_summary')
            ->label(__('mailing::hot_leads.actions.ai_summary'))
            ->icon('heroicon-o-sparkles')
            ->color('gray')
            ->visible(fn (EngagementScore $record): bool => static::canAccess()
                && $record->prospect !== null && LeadSummaryService::isAllowedFor($record->prospect))
            ->action(function (EngagementScore $record): void {
                abort_unless(static::canAccess(), 403);

                try {
                    $this->aiSummary = ['prospect' => (string) $record->prospect?->name]
                        + app(LeadSummaryService::class)->summarize($record);
                } catch (TextGenerationException) {
                    $this->aiSummary = null;

                    Notification::make()
                        ->title(__('mailing::hot_leads.notifications.ai_failed'))
                        ->body(__('mailing::hot_leads.notifications.ai_failed_body'))
                        ->danger()
                        ->send();
                }
            });
    }

    /** Same form and rules as the Prospects action (CLA-711); only super_admin/admin (ContactLogPolicy). */
    private static function markContactedAction(): Action
    {
        return Action::make('mark_contacted')
            ->label(__('prospects::resource.actions.mark_contacted.label'))
            ->icon('heroicon-o-chat-bubble-left-right')
            ->modalHeading(__('prospects::resource.actions.mark_contacted.label'))
            ->visible(fn (): bool => auth()->user()?->can('create', ContactLog::class) ?? false)
            ->schema([
                DateTimePicker::make('contacted_at')
                    ->label(__('prospects::resource.actions.mark_contacted.form.contacted_at'))
                    ->required()
                    ->default(fn () => now())
                    ->maxDate(fn () => now())
                    ->rule('before_or_equal:now'),
                Select::make('direction')
                    ->label(__('prospects::resource.actions.mark_contacted.form.direction'))
                    ->options(ContactDirection::options())
                    ->default(ContactDirection::Outbound->value)
                    ->required(),
                Select::make('method')
                    ->label(__('prospects::resource.actions.mark_contacted.form.method'))
                    ->options(ContactMethod::options())
                    ->required(),
                Textarea::make('note')
                    ->label(__('prospects::resource.actions.mark_contacted.form.note'))
                    ->maxLength(1000),
            ])
            ->action(function (EngagementScore $record, array $data): void {
                abort_unless(auth()->user()?->can('create', ContactLog::class), 403);

                ContactLog::query()->create([
                    'prospect_id' => $record->prospect_id,
                    'user_id' => auth()->id(),
                    'contacted_at' => $data['contacted_at'],
                    'direction' => $data['direction'],
                    'method' => $data['method'],
                    'note' => filled($data['note'] ?? null) ? $data['note'] : null,
                ]);

                Notification::make()
                    ->title(__('prospects::resource.notifications.contact_logged.title'))
                    ->success()
                    ->send();
            });
    }
}
