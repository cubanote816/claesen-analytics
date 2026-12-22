<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-78 S6: the state of the hourly CAFCA → MySQL copy of the products, and "Sync now".
 * Model: Modules\Intelligence\Filament\Pages\MirrorSyncStatusPage.
 */
class CafcaSyncPage extends Page
{
    public const RUNS_SHOWN = 20;

    /** ProductMirror holds the `magazijn-sync` lock for 30 minutes; a run older than that has died. */
    private const RUN_STALE_AFTER_MINUTES = 35;

    protected static ?string $slug = 'magazijn-sync';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected string $view = 'filament.bertels.magazijn.cafca-sync';

    public static function canAccess(): bool
    {
        return MagazijnAccess::allows();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.magazijn');
    }

    public static function getNavigationLabel(): string
    {
        return __('magazijn.sync.navigation_label');
    }

    public function getTitle(): string
    {
        return __('magazijn.sync.title');
    }

    /** @return Collection<int, SyncRun> */
    public function runs(): Collection
    {
        return SyncRun::query()->latest('started_at')->latest('id')->limit(self::RUNS_SHOWN)->get();
    }

    private function isRunning(): bool
    {
        return SyncRun::query()
            ->where('status', 'running')
            ->where('started_at', '>', now()->subMinutes(self::RUN_STALE_AFTER_MINUTES))
            ->exists();
    }

    private function lockIsTaken(): bool
    {
        $lock = Cache::lock('magazijn-sync', 60);

        if (! $lock->get()) {
            return true;
        }

        $lock->release();

        return false;
    }

    private function isBusy(): bool
    {
        return $this->isRunning() || $this->lockIsTaken();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync_now')
                ->label(fn (): string => __('magazijn.actions.sync_now'))
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->requiresConfirmation()
                ->visible(fn (): bool => MagazijnAccess::allows())
                ->disabled(fn (): bool => $this->isBusy())
                ->tooltip(fn (): ?string => $this->isBusy() ? __('magazijn.sync.busy_tooltip') : null)
                ->action(function (): void {
                    abort_unless(MagazijnAccess::allows(), 403);

                    if ($this->isBusy()) {
                        Notification::make()
                            ->title(__('magazijn.notifications.sync_busy_title'))
                            ->body(__('magazijn.sync.busy_tooltip'))
                            ->warning()
                            ->send();

                        return;
                    }

                    Artisan::queue('magazijn:sync');

                    Notification::make()
                        ->title(__('magazijn.notifications.sync_queued_title'))
                        ->body(__('magazijn.notifications.sync_queued_body'))
                        ->success()
                        ->send();
                }),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['runs' => $this->runs()];
    }
}
