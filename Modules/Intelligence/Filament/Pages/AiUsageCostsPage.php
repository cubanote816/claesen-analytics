<?php

declare(strict_types=1);

namespace Modules\Intelligence\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiExchangeRate;
use Modules\Intelligence\Models\AiModelPrice;
use Modules\Intelligence\Models\AiProviderBudget;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiBalanceService;
use Modules\Intelligence\Services\AiUsageReportService;

/**
 * CLA-741 (F4): "AI Usage & Costs" — provider cards, feature inventory, daily spend, latest calls and
 * the hand-entered money data (top-ups, budgets, EUR/USD rates, model prices). Every amount is EUR.
 *
 * Active `super_admin` only (user decision, L9). Filament re-runs canAccess() on every Livewire
 * request (on hydrate), so a user who loses the role after mounting is refused on the
 * next call; every write action also hides and authorizes itself with the same rule, and its handler
 * re-checks it, so a forged call can never write. Admin panel only: the Bertels panel discovers no
 * module pages.
 */
class AiUsageCostsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyEuro;

    protected static ?string $slug = 'ai-usage-costs';

    protected static ?int $navigationSort = 92;

    /** CLA-810: Intelligence Hub › AI Management › this page. */
    protected static ?string $navigationParentItem = \Modules\Intelligence\Filament\Navigation\AiManagementNavigation::KEY;

    protected string $view = 'intelligence::filament.pages.ai-usage-costs';

    /** Organization filter: '' or null = all companies. Public so the select can bind to it. */
    public ?string $organizationId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && (bool) $user->is_active && $user->hasRole('super_admin');
    }

    /** CLAUDE.md rule 10: label and group are closures, evaluated per request in the visitor's locale. */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item): NavigationItem => $item
                ->label(fn (): string => static::getNavigationLabel())
                ->group(fn (): ?string => static::getNavigationGroup()),
            parent::getNavigationItems(),
        );
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.intelligence_hub');
    }

    public static function getNavigationLabel(): string
    {
        return __('intelligence::ai_usage.navigation_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('intelligence::ai_usage.title');
    }

    public function updatedOrganizationId(): void
    {
        $this->resetPage($this->getTablePaginationPageName());
    }

    private function organizationFilter(): ?int
    {
        return is_string($this->organizationId) && ctype_digit($this->organizationId) ? (int) $this->organizationId : null;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = app(AiUsageReportService::class);
        $organization = $this->organizationFilter();
        $now = Carbon::now();

        return [
            'organizations' => $report->organizations(),
            'cards' => $report->providerCards($now, $organization),
            'inventory' => $report->featureInventory($now, $organization),
            'daily' => $report->dailySpend($now, $organization),
            'providers' => AiBalanceService::PROVIDERS,
            'locale' => app()->getLocale(),
            'topups' => AiCreditTopup::query()->orderByDesc('purchased_at')->orderByDesc('id')->limit(50)->get(),
            'budgets' => AiProviderBudget::query()->orderByDesc('effective_from')->orderBy('provider')->limit(50)->get(),
            'rates' => AiExchangeRate::query()->orderByDesc('effective_from')->limit(50)->get(),
            'prices' => AiModelPrice::query()->orderByDesc('effective_from')->orderBy('provider')->orderBy('model')->limit(100)->get(),
            'report' => $report,
            'now' => $now,
        ];
    }

    public function table(Table $table): Table
    {
        $report = app(AiUsageReportService::class);
        $locale = app()->getLocale();

        return $table
            ->query(function () {
                $query = AiUsageEvent::query()
                    ->select('ai_usage_events.*')
                    ->addSelect(['user_name' => User::query()->select('name')->whereColumn('users.id', 'ai_usage_events.user_id')->limit(1)]);

                if (($organization = $this->organizationFilter()) !== null) {
                    $query->where('ai_usage_events.organization_id', $organization);
                }

                return $query;
            })
            ->heading(__('intelligence::ai_usage.sections.latest_calls'))
            ->defaultSort(fn ($query) => $query->orderByDesc('ai_usage_events.created_at')->orderByDesc('ai_usage_events.id'))
            ->paginated([25])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('created_at')->label(__('intelligence::ai_usage.columns.time'))->dateTime(),
                TextColumn::make('provider')->label(__('intelligence::ai_usage.columns.provider'))->badge()->formatStateUsing(fn (string $state): string => __('intelligence::ai_usage.providers.'.$state)),
                TextColumn::make('model')->label(__('intelligence::ai_usage.columns.model'))->placeholder('—'),
                TextColumn::make('feature')->label(__('intelligence::ai_usage.columns.feature'))
                    ->formatStateUsing(fn (AiFeature|string $state): string => __('intelligence::ai_usage.features.'.($state instanceof AiFeature ? $state->value : $state))),
                TextColumn::make('user_name')->label(__('intelligence::ai_usage.columns.user'))->placeholder('—'),
                TextColumn::make('input_tokens')->label(__('intelligence::ai_usage.columns.tokens_in'))->numeric()->placeholder('—'),
                TextColumn::make('output_tokens')->label(__('intelligence::ai_usage.columns.tokens_out'))->numeric()->placeholder('—'),
                TextColumn::make('cached_input_tokens')->label(__('intelligence::ai_usage.columns.tokens_cached'))->numeric()->placeholder('—'),
                TextColumn::make('estimated_cost')->label(__('intelligence::ai_usage.columns.cost'))
                    ->state(fn (AiUsageEvent $record): string => AiUsageReportService::formatEur(
                        $report->eurFromUsd($record->estimated_cost, $record->created_at ?? Carbon::now()),
                        $locale,
                    )),
                TextColumn::make('status')->label(__('intelligence::ai_usage.columns.status'))->badge()
                    ->color(fn (string $state): string => $state === 'error' ? 'danger' : 'success')
                    ->formatStateUsing(fn (string $state): string => __('intelligence::ai_usage.status.'.$state)),
                TextColumn::make('error')->label(__('intelligence::ai_usage.columns.error'))->placeholder('—')
                    ->formatStateUsing(fn (?string $state): ?string => AiUsageReportService::errorLabel($state)),
                TextColumn::make('latency_ms')->label(__('intelligence::ai_usage.columns.latency'))
                    ->formatStateUsing(fn ($state): string => $state === null ? '—' : number_format((int) $state).' ms'),
            ])
            ->filters([
                SelectFilter::make('provider')->label(__('intelligence::ai_usage.columns.provider'))
                    ->options(collect(AiBalanceService::PROVIDERS)->mapWithKeys(fn (string $p): array => [$p => __('intelligence::ai_usage.providers.'.$p)])->all()),
                SelectFilter::make('feature')->label(__('intelligence::ai_usage.columns.feature'))
                    ->options(collect(AiFeature::cases())->mapWithKeys(fn (AiFeature $f): array => [$f->value => __('intelligence::ai_usage.features.'.$f->value)])->all()),
                SelectFilter::make('status')->label(__('intelligence::ai_usage.columns.status'))
                    ->options(['success' => __('intelligence::ai_usage.status.success'), 'error' => __('intelligence::ai_usage.status.error')]),
            ]);
    }

    // --- management actions (super_admin only) -------------------------------------------------

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            $this->guarded(Action::make('add_topup'))
                ->label(__('intelligence::ai_usage.actions.add_topup'))
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->modalHeading(__('intelligence::ai_usage.actions.add_topup'))
                ->schema([
                    $this->providerSelect(),
                    TextInput::make('amount')->label(__('intelligence::ai_usage.fields.amount'))->required()->numeric()
                        ->rules(['gt:0', 'decimal:0,2', 'max:9999999999.99']),
                    $this->currencySelect(),
                    DatePicker::make('purchased_at')->label(__('intelligence::ai_usage.fields.purchased_at'))->required()->maxDate(now()),
                    DatePicker::make('expires_at')->label(__('intelligence::ai_usage.fields.expires_at'))->afterOrEqual('purchased_at'),
                    TextInput::make('note')->label(__('intelligence::ai_usage.fields.note'))->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $this->guard();

                    AiCreditTopup::query()->create([
                        'provider' => $data['provider'],
                        'amount' => $data['amount'],
                        'currency' => $data['currency'],
                        'purchased_at' => $data['purchased_at'],
                        'expires_at' => $data['expires_at'] ?? null,
                        'note' => $data['note'] ?? null,
                        'created_by' => auth()->id(),
                    ]);

                    $this->done('topup_saved');
                }),

            $this->guarded(Action::make('set_budget'))
                ->label(__('intelligence::ai_usage.actions.set_budget'))
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->modalHeading(__('intelligence::ai_usage.actions.set_budget'))
                ->schema([
                    $this->providerSelect(),
                    TextInput::make('monthly_amount')->label(__('intelligence::ai_usage.fields.monthly_amount'))->required()->numeric()
                        ->rules(['gt:0', 'decimal:0,2', 'max:9999999999.99']),
                    $this->currencySelect(),
                    DatePicker::make('effective_from')->label(__('intelligence::ai_usage.fields.effective_from'))->required(),
                ])
                ->action(function (array $data): void {
                    $this->guard();

                    // One budget per (provider, effective_from): saving the same pair replaces it.
                    AiProviderBudget::query()->updateOrCreate(
                        ['provider' => $data['provider'], 'effective_from' => $data['effective_from']],
                        ['monthly_amount' => $data['monthly_amount'], 'currency' => $data['currency']],
                    );

                    $this->done('budget_saved');
                }),

            $this->guarded(Action::make('add_rate'))
                ->label(__('intelligence::ai_usage.actions.add_rate'))
                ->icon('heroicon-o-arrows-right-left')
                ->color('gray')
                ->modalHeading(__('intelligence::ai_usage.actions.add_rate'))
                ->schema([
                    TextInput::make('rate')->label(__('intelligence::ai_usage.fields.rate'))->helperText(__('intelligence::ai_usage.fields.rate_help'))
                        ->required()->numeric()->rules(['gt:0', 'decimal:0,6', 'max:999999']),
                    DatePicker::make('effective_from')->label(__('intelligence::ai_usage.fields.effective_from'))->required()
                        ->rule(Rule::unique('ai_exchange_rates', 'effective_from')->where('base', 'EUR')->where('quote', 'USD'), true),
                    TextInput::make('source')->label(__('intelligence::ai_usage.fields.source'))->required()->maxLength(255),
                ])
                ->action(function (array $data, Action $action): void {
                    $this->guard();

                    try {
                        AiExchangeRate::query()->create([
                            'base' => 'EUR', 'quote' => 'USD', 'rate' => $data['rate'],
                            'effective_from' => $data['effective_from'], 'source' => $data['source'],
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        throw $this->duplicateDate($action);
                    }

                    $this->done('rate_saved');
                }),

            $this->guarded(Action::make('add_price'))
                ->label(__('intelligence::ai_usage.actions.add_price'))
                ->icon('heroicon-o-tag')
                ->color('gray')
                ->modalHeading(__('intelligence::ai_usage.actions.add_price'))
                ->schema([
                    $this->providerSelect(),
                    TextInput::make('model')->label(__('intelligence::ai_usage.fields.model'))->required()->maxLength(128),
                    TextInput::make('input_per_mtok')->label(__('intelligence::ai_usage.fields.input_per_mtok'))->required()->numeric()->minValue(0)->rules(['decimal:0,6', 'max:999999']),
                    TextInput::make('output_per_mtok')->label(__('intelligence::ai_usage.fields.output_per_mtok'))->required()->numeric()->minValue(0)->rules(['decimal:0,6', 'max:999999']),
                    TextInput::make('cached_input_per_mtok')->label(__('intelligence::ai_usage.fields.cached_input_per_mtok'))->numeric()->minValue(0)->rules(['decimal:0,6', 'max:999999']),
                    TextInput::make('cache_write_per_mtok')->label(__('intelligence::ai_usage.fields.cache_write_per_mtok'))->numeric()->minValue(0)->rules(['decimal:0,6', 'max:999999']),
                    DatePicker::make('effective_from')->label(__('intelligence::ai_usage.fields.effective_from'))->required()
                        ->rule(fn (Get $get) => Rule::unique('ai_model_prices', 'effective_from')
                            ->where('provider', $get('provider'))->where('model', $get('model')), true),
                    TextInput::make('source')->label(__('intelligence::ai_usage.fields.source'))->required()->maxLength(255),
                    Checkbox::make('reprice')->label(__('intelligence::ai_usage.fields.reprice')),
                ])
                ->action(function (array $data, Action $action): void {
                    $this->guard();

                    try {
                        AiModelPrice::query()->create([
                            'provider' => $data['provider'],
                            'model' => $data['model'],
                            'input_per_mtok' => $data['input_per_mtok'],
                            'output_per_mtok' => $data['output_per_mtok'],
                            'cached_input_per_mtok' => $data['cached_input_per_mtok'] ?? null,
                            'cache_write_per_mtok' => $data['cache_write_per_mtok'] ?? null,
                            'currency' => 'USD',
                            'effective_from' => $data['effective_from'],
                            'source' => $data['source'],
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        throw $this->duplicateDate($action);
                    }

                    if (! empty($data['reprice'])) {
                        // Without --all: only rows that still have no cost.
                        Artisan::call('intelligence:ai-usage-reprice');
                        $this->done('price_saved_repriced', trim(Artisan::output()));

                        return;
                    }

                    $this->done('price_saved');
                }),
        ];
    }

    public function deleteTopupAction(): Action
    {
        return $this->guarded(Action::make('deleteTopup'))
            ->label(__('intelligence::ai_usage.actions.delete'))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('intelligence::ai_usage.actions.delete_topup_heading'))
            ->modalDescription(__('intelligence::ai_usage.actions.delete_description'))
            ->action(function (array $arguments): void {
                $this->guard();

                AiCreditTopup::query()->whereKey($arguments['id'] ?? 0)->delete();

                $this->done('topup_deleted');
            });
    }

    public function deleteBudgetAction(): Action
    {
        return $this->guarded(Action::make('deleteBudget'))
            ->label(__('intelligence::ai_usage.actions.delete'))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('intelligence::ai_usage.actions.delete_budget_heading'))
            ->modalDescription(__('intelligence::ai_usage.actions.delete_description'))
            ->action(function (array $arguments): void {
                $this->guard();

                AiProviderBudget::query()->whereKey($arguments['id'] ?? 0)->delete();

                $this->done('budget_deleted');
            });
    }

    /** Hidden (so also disabled: a hidden action cannot be called) and unauthorized unless super_admin. */
    private function guarded(Action $action): Action
    {
        return $action
            ->visible(fn (): bool => static::canAccess())
            ->authorize(fn (): bool => static::canAccess());
    }

    /** A concurrent insert won the unique key between validation and write: report it on the date field. */
    private function duplicateDate(Action $action): ValidationException
    {
        return ValidationException::withMessages([
            'mountedActions.'.$action->getNestingIndex().'.data.effective_from' => __('validation.unique', ['attribute' => __('intelligence::ai_usage.fields.effective_from')]),
        ]);
    }

    /** Last line of defense inside every handler. */
    private function guard(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function done(string $key, ?string $body = null): void
    {
        Notification::make()
            ->title(__('intelligence::ai_usage.notifications.'.$key))
            ->body($body)
            ->success()
            ->send();
    }

    private function providerSelect(): Select
    {
        return Select::make('provider')->label(__('intelligence::ai_usage.columns.provider'))->required()
            ->options(collect(AiBalanceService::PROVIDERS)->mapWithKeys(fn (string $p): array => [$p => __('intelligence::ai_usage.providers.'.$p)])->all());
    }

    private function currencySelect(): Select
    {
        return Select::make('currency')->label(__('intelligence::ai_usage.fields.currency'))->required()
            ->options(['EUR' => 'EUR', 'USD' => 'USD'])->default('EUR');
    }
}
