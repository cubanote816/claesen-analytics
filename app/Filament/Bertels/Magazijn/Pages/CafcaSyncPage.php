<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Pages;

use App\Filament\Bertels\Magazijn\Support\BertelsStandaloneTablePage;
use App\Filament\Bertels\Magazijn\Support\BertelsTable;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use App\Filament\Bertels\Magazijn\Support\TableSort;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-78 S6: the state of the hourly CAFCA → MySQL copy of the products, and "Sync now".
 * Model: Modules\Intelligence\Filament\Pages\MirrorSyncStatusPage.
 *
 * MAG-18 C: the runs are a Filament table with the pattern of ticket B (sort by every column, Status filter),
 * above it a summary (last sync, products read, next sync). The table only sorts and filters the latest
 * RUNS_SHOWN runs.
 */
class CafcaSyncPage extends BertelsStandaloneTablePage
{
    use BertelsTablePage;

    public const RUNS_SHOWN = 20;

    /**
     * MagazijnServiceProvider::schedule(): `hourly()->between('6:00', '19:00')`. `between()` reads the clock when
     * the scheduler registers the event, a few milliseconds after the minute starts, which is already past the
     * end bound 19:00:00.000: the 19:00 run never happens and the last run of the day is 18:00. Covered by a test
     * against the real schedule.
     */
    private const FIRST_RUN_HOUR = 6;

    private const LAST_RUN_HOUR = 18;

    /** @var Collection<int, SyncRun>|null */
    private ?Collection $runsCache = null;

    /** @var array<int, int>|null difference with the previous ok run, by run id */
    private ?array $deltasCache = null;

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

    public function getSubheading(): string|Htmlable|null
    {
        return __('magazijn.sync.description');
    }

    /** @return Collection<int, SyncRun> the latest runs: all the table sorts and filters */
    public function runs(): Collection
    {
        return $this->runsCache ??= SyncRun::query()->latest('started_at')->latest('id')->limit(self::RUNS_SHOWN)->get();
    }

    public function table(Table $table): Table
    {
        $nullable = fn (string $column): \Closure => fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, "magazijn_sync_runs.$column", $direction);

        return BertelsTable::apply($table, 'sync')
            // MySQL has no LIMIT inside IN (…): the ids come first
            ->query(fn (): Builder => SyncRun::query()->whereIn('id', $this->runs()->modelKeys()))
            ->defaultSort('started_at', 'desc')
            ->paginated(false)
            ->poll('10s')
            ->columns([
                TextColumn::make('status')
                    ->label(__('magazijn.sync.columns.status'))
                    ->width('14%')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.sync.status.$state"))
                    ->color(fn (string $state): string => match ($state) {
                        'ok' => 'success',
                        'failed' => 'danger',
                        default => 'warning',
                    })
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        'ok' => Heroicon::Check,
                        'failed' => Heroicon::XMark,
                        'partial' => Heroicon::ExclamationTriangle,
                        default => Heroicon::ArrowPath,
                    })
                    // logical order: running, failed, partial, ok
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw("case magazijn_sync_runs.status when 'running' then 0 when 'failed' then 1 when 'partial' then 2 when 'ok' then 3 else 4 end ".TableSort::direction($direction))),
                TextColumn::make('started_at')
                    ->label(__('magazijn.sync.columns.started_at'))
                    ->width('19%')
                    ->dateTime('d/m/Y H:i')
                    ->extraCellAttributes(['class' => 'bertels-nowrap'])
                    ->sortable(),
                TextColumn::make('finished_at')
                    ->label(__('magazijn.sync.columns.finished_at'))
                    ->width('19%')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->extraCellAttributes(['class' => 'bertels-nowrap'])
                    ->sortable(query: $nullable('finished_at')),
                TextColumn::make('products_read')
                    ->label(__('magazijn.sync.columns.products_read'))
                    ->width('16%')
                    ->alignEnd()
                    ->description(fn (SyncRun $record): ?HtmlString => $this->deltaBadge($record))
                    ->sortable(),
                TextColumn::make('products_deactivated')
                    ->label(__('magazijn.sync.columns.products_deactivated'))
                    ->width('13%')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('error')
                    ->label(__('magazijn.sync.columns.error'))
                    ->width('19%')
                    ->wrap()
                    ->color('danger')
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, new Expression("nullif(trim(magazijn_sync_runs.error), '')"), $direction)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('magazijn.sync.columns.status'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => collect(['running', 'failed', 'partial', 'ok'])->mapWithKeys(fn (string $status): array => [$status => __("magazijn.sync.status.$status")])->all()),
            ]);
    }

    /**
     * «+3» / «−3» under Products read: the difference with the previous run with status ok, by date and not by the
     * visible order. Failed or partial runs in between do not count. Nothing when it did not change.
     */
    private function deltaBadge(SyncRun $run): ?HtmlString
    {
        $delta = $this->deltas()[$run->getKey()] ?? 0;

        if ($delta === 0) {
            return null;
        }

        return new HtmlString($delta > 0
            ? '<span class="bertels-delta bertels-delta-up">+'.$delta.'</span>'
            : '<span class="bertels-delta bertels-delta-down">−'.abs($delta).'</span>');
    }

    /** @return array<int, int> */
    private function deltas(): array
    {
        if ($this->deltasCache !== null) {
            return $this->deltasCache;
        }

        $shown = $this->runs();
        $oldest = $shown->sortBy([['started_at', 'asc'], ['id', 'asc']])->first();

        if ($oldest === null) {
            return $this->deltasCache = [];
        }

        // the ok runs of the window plus the one just before it: the oldest visible run compares with it
        $ok = SyncRun::query()->where('status', 'ok')->whereNotNull('products_read')->whereIn('id', $shown->modelKeys())->get();
        $before = SyncRun::query()->where('status', 'ok')->whereNotNull('products_read')
            ->where(fn (Builder $query): Builder => $query
                ->where('started_at', '<', $oldest->started_at)
                ->orWhere(fn (Builder $tie): Builder => $tie->where('started_at', $oldest->started_at)->where('id', '<', $oldest->getKey())))
            ->orderByDesc('started_at')->orderByDesc('id')
            ->first();

        $previous = $before?->products_read;
        $deltas = [];
        foreach ($ok->sortBy([['started_at', 'asc'], ['id', 'asc']]) as $run) {
            if ($previous !== null) {
                $deltas[$run->getKey()] = (int) $run->products_read - (int) $previous;
            }
            $previous = $run->products_read;
        }

        return $this->deltasCache = $deltas;
    }

    /**
     * The first hour on the dot after `$from` that the scheduler really runs (6:00 to 18:00, see FIRST_RUN_HOUR):
     * the run happening right now does not count as the next one.
     */
    public function nextSyncAt(?CarbonInterface $from = null): CarbonImmutable
    {
        $from = CarbonImmutable::instance($from ?? now());
        $next = $from->setTime($from->hour, 0)->addHour();

        if ($next->hour < self::FIRST_RUN_HOUR) {
            return $next->setTime(self::FIRST_RUN_HOUR, 0);
        }

        if ($next->hour > self::LAST_RUN_HOUR) {
            return $next->addDay()->setTime(self::FIRST_RUN_HOUR, 0);
        }

        return $next;
    }

    /** @return array{last: array{value: string, note: string}, products: array{value: string, note: ?string}, next: array{value: string, note: string}} */
    public function summary(): array
    {
        $last = SyncRun::query()->where('status', '!=', 'running')->whereNotNull('finished_at')->latest('finished_at')->latest('id')->first();
        $ok = SyncRun::query()->where('status', 'ok')->whereNotNull('products_read')->latest('started_at')->latest('id')->first();
        $next = $this->nextSyncAt();

        return [
            'last' => $last === null
                ? ['value' => '—', 'note' => __('magazijn.sync.never')]
                : ['value' => $last->finished_at->format('H:i'), 'note' => $last->finished_at->format('d/m/Y').', '.($last->status === 'ok' ? __('magazijn.sync.summary.finished_ok') : __("magazijn.sync.status.$last->status"))],
            'products' => $ok === null
                ? ['value' => '—', 'note' => null]
                : ['value' => (string) $ok->products_read, 'note' => __('magazijn.sync.summary.in_last_run')],
            'next' => [
                'value' => ($next->isSameDay(now()) ? '' : __('magazijn.sync.summary.tomorrow').' ').$next->format('H:i'),
                'note' => __('magazijn.sync.summary.schedule'),
            ],
        ];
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
                ->label(fn (): string => $this->isBusy() ? __('magazijn.sync.syncing') : __('magazijn.actions.sync_now'))
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                // the icon spins while a run is going on (content-theme.blade.php: no animation with prefers-reduced-motion)
                ->extraAttributes(fn (): array => $this->isBusy() ? ['class' => 'bertels-syncing'] : [])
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
        return ['runs' => $this->runs(), 'summary' => $this->summary()];
    }
}
