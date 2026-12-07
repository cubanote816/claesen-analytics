<?php

declare(strict_types=1);

namespace Modules\Mailing\Filament\Pages;

use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Modules\Mailing\Enums\SuppressionReason;
use Modules\Mailing\Models\Campaign;
use Modules\Mailing\Models\SuppressionEntry;
use Modules\Mailing\Services\SuppressionService;

/**
 * S2a-S2e: global suppression list with a manual "Suppress address" action.
 * Lifting a suppression is out of scope (S2f).
 */
class SuppressionListPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?string $slug = 'suppression-list';

    protected static ?int $navigationSort = 3;

    protected string $view = 'mailing::filament.pages.suppression-list';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manageSuppressions', Campaign::class) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.growth_acquisition');
    }

    public static function getNavigationLabel(): string
    {
        return __('mailing::suppression.navigation_label');
    }

    public function getTitle(): string
    {
        return __('mailing::suppression.title');
    }

    public function getSubheading(): ?string
    {
        return __('mailing::suppression.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [$this->suppressAction()];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => SuppressionEntry::query()->with(['sourceCampaign', 'suppressedBy']))
            ->defaultSort('suppressed_at', 'desc')
            ->columns([
                TextColumn::make('email')
                    ->label(__('mailing::suppression.columns.email'))
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('reason')
                    ->label(__('mailing::suppression.columns.reason'))
                    ->badge()
                    ->formatStateUsing(fn (SuppressionReason|string|null $state): string => $state instanceof SuppressionReason
                        ? $state->label(app()->getLocale())
                        : (string) $state),
                TextColumn::make('sourceCampaign.template_name')
                    ->label(__('mailing::suppression.columns.campaign'))
                    ->placeholder('—'),
                TextColumn::make('notes')
                    ->label(__('mailing::suppression.columns.notes'))
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('suppressed_at')
                    ->label(__('mailing::suppression.columns.suppressed_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('suppressedBy.name')
                    ->label(__('mailing::suppression.columns.suppressed_by'))
                    ->placeholder('—'),
            ])
            ->emptyStateHeading(__('mailing::suppression.empty.heading'))
            ->emptyStateDescription(__('mailing::suppression.empty.description'));
    }

    private function suppressAction(): Action
    {
        return Action::make('suppress')
            ->label(__('mailing::suppression.actions.suppress'))
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->modalHeading(__('mailing::suppression.actions.suppress'))
            ->visible(fn (): bool => static::canAccess())
            ->schema([
                TextInput::make('email')
                    ->label(__('mailing::suppression.form.email'))
                    ->required()
                    // Addresses pasted from a bounce report often carry spaces.
                    ->trim()
                    ->email()
                    ->maxLength(255),
                Select::make('reason')
                    ->label(__('mailing::suppression.form.reason'))
                    ->options(fn (): array => collect([
                        SuppressionReason::HARD_BOUNCE,
                        SuppressionReason::SPAM_COMPLAINT,
                        SuppressionReason::MANUAL,
                    ])->mapWithKeys(fn (SuppressionReason $r): array => [$r->value => $r->label(app()->getLocale())])->all())
                    ->default(SuppressionReason::HARD_BOUNCE->value)
                    ->required(),
                Select::make('source_campaign_id')
                    ->label(__('mailing::suppression.form.campaign'))
                    ->options(fn (): array => Campaign::query()->latest('id')->limit(200)->pluck('template_name', 'id')->all())
                    ->searchable(),
                Textarea::make('notes')
                    ->label(__('mailing::suppression.form.notes'))
                    ->maxLength(1000),
            ])
            ->action(function (array $data): void {
                abort_unless(static::canAccess(), 403);

                try {
                    app(SuppressionService::class)->suppress(
                        (string) $data['email'],
                        SuppressionReason::from($data['reason']),
                        null,
                        filled($data['source_campaign_id'] ?? null) ? (int) $data['source_campaign_id'] : null,
                        auth()->id(),
                        filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                    );
                } catch (DomainException) {
                    Notification::make()
                        ->title(__('mailing::suppression.notifications.downgrade_blocked'))
                        ->body(__('mailing::suppression.notifications.downgrade_blocked_body'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(__('mailing::suppression.notifications.suppressed'))
                    ->success()
                    ->send();
            });
    }
}
