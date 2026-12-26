<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Pages;

use App\Filament\Bertels\Magazijn\Actions\ZoneActions;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Magazijn\Support\BertelsStandaloneTablePage;
use App\Filament\Bertels\Magazijn\Support\BertelsTable;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Modules\Magazijn\Services\InventorySince;
use Modules\Magazijn\Services\LastCounted;
use Modules\Magazijn\Services\Zones;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * MAG-24 S5 / MAG-26 S5: Warehouse > Zones. The progress of ALL zones (the CAFCA warehouses and the own zones of the office) in the
 * Bertels table pattern, and the own zones' create / edit / delete. A zone is not a row of one table (CAFCA's are the
 * warehouses of the mirror), so the table reads the rows from Zones::progress() and sorts them here, empties last.
 */
class ZonesPage extends BertelsStandaloneTablePage
{
    use BertelsTablePage;

    protected static ?string $slug = 'magazijn-zones';

    // Warehouse order: Stock 1, CAFCA sync 2, New products 3, Missing data 4, Zones 5, Archive 6.
    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected string $view = 'filament.bertels.magazijn.zones';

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
        return __('magazijn.zones.navigation_label');
    }

    public function getTitle(): string
    {
        return __('magazijn.zones.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $info = app(InventorySince::class)->info();
        $since = $info['since'] ?? null;
        $line = $since === null
            ? __('magazijn.inventory_since.none')
            : __('magazijn.inventory_since.current', [
                'date' => LastCounted::startOf($since)->format('d/m/Y'),
                'by' => $info['by']?->name ?? __('magazijn.inventory_since.unknown'),
                'at' => $info['at']->copy()->setTimezone((string) config('magazijn.cafca_writeback.timezone', 'Europe/Brussels'))->format('d/m/Y H:i'),
            ]);

        return new HtmlString(e(__('magazijn.zones.description', ['minutes' => Zones::presenceMinutes()])).'<br><strong>'.e($line).'</strong>');
    }

    protected function getHeaderActions(): array
    {
        return [ZoneActions::inventorySince(), ZoneActions::create()];
    }

    public function table(Table $table): Table
    {
        return BertelsTable::apply($table, 'zones')
            ->records(fn (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection): array => $this->rows($search, $filters ?? [], $sortColumn, $sortDirection))
            ->defaultSort('name')
            ->paginated(false)
            // MAG-25 S5: a zone row opens Stock filtered by that zone, with the «Counted since» day of this page (empty stays empty)
            ->recordUrl(fn (array $record): string => StockResource::getUrl('index', ['filters' => [
                'zone' => ['value' => $record['name']],
                'counted_since' => ['counted_since' => LastCounted::date($this->getTableFilterState('counted_since')['counted_since'] ?? null) ?? ''],
            ]]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('magazijn.zones.fields.name'))
                    ->width('220px')
                    ->weight('medium')
                    ->description(fn (array $record): ?string => $record['description'])
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('magazijn.zones.fields.type'))
                    ->width('130px')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.zones.types.$state"))
                    ->color(fn (string $state): string => $state === Zones::OWN ? 'primary' : 'gray')
                    ->sortable(),
                TextColumn::make('active')
                    ->label(__('magazijn.zones.fields.status'))
                    ->width('110px')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => __('magazijn.zones.statuses.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('total')
                    ->label(__('magazijn.zones.fields.total'))
                    ->width('110px')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('counted')
                    ->label(__('magazijn.zones.fields.counted'))
                    ->width('130px')
                    ->alignEnd()
                    ->description(fn (array $record): ?string => $record['total'] > 0 ? __('magazijn.zones.progress', ['percent' => (int) round($record['counted'] / $record['total'] * 100)]) : null)
                    ->sortable(),
                // MAG-26 S5: who works here now (several possible), "name · last active HH:MM"; sorts by the most recent activity
                TextColumn::make('present')
                    ->label(__('magazijn.zones.fields.present'))
                    ->width('240px')
                    ->listWithLineBreaks()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('last_counted_at')
                    ->label(__('magazijn.zones.fields.last_counted_at'))
                    ->width('140px')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->extraCellAttributes(['class' => 'bertels-nowrap'])
                    ->sortable(),
                TextColumn::make('last_counted_by')
                    ->label(__('magazijn.zones.fields.last_counted_by'))
                    ->width('160px')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                // «Counted since»: the same date as the one of Stock; «Counted» of every zone follows it. It starts with the
                // central «Inventory since» date (MAG-25 S3); the user can change or empty it.
                Filter::make('counted_since')
                    ->label(__('magazijn.filters.counted_since'))
                    ->schema([
                        DatePicker::make('counted_since')->label(__('magazijn.filters.counted_since'))->native(false)->displayFormat('d/m/Y')
                            ->default(fn (): ?string => app(InventorySince::class)->get()),
                    ])
                    ->indicateUsing(fn (array $data): ?string => ($since = LastCounted::date($data['counted_since'] ?? null)) === null
                        ? null
                        : __('magazijn.filters.counted_since').': '.LastCounted::startOf($since)->format('d/m/Y')),
                SelectFilter::make('type')
                    ->label(__('magazijn.zones.fields.type'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => [Zones::CAFCA => __('magazijn.zones.types.cafca'), Zones::OWN => __('magazijn.zones.types.own')]),
            ])
            ->recordActions([
                BertelsTable::iconAction(ZoneActions::edit(), 'gray'),
                BertelsTable::iconAction(ZoneActions::delete(), 'danger'),
            ]);
    }

    /**
     * The rows of the table, filtered, searched and sorted here. Empty values always come last, whatever the direction.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, array<string, mixed>>
     */
    private function rows(?string $search, array $filters, ?string $sortColumn, ?string $sortDirection): array
    {
        $since = LastCounted::date($filters['counted_since']['counted_since'] ?? null);
        $type = $filters['type']['value'] ?? null;
        $search = mb_strtolower(trim((string) $search));
        $zones = app(Zones::class);
        $timezone = (string) config('magazijn.cafca_writeback.timezone', 'Europe/Brussels');

        $rows = [];
        foreach ($zones->progress($since, withInactive: true) as $zone) {
            $row = [
                'id' => $zone['id'],
                'name' => $zone['name'],
                'description' => $zone['description'],
                'type' => $zone['type'],
                'active' => $zone['active'],
                'total' => $zone['total'],
                'counted' => $zone['counted'],
                'present' => $zone['present'] === [] ? null : array_map(fn ($presence): string => __('magazijn.zones.present_item', [
                    'name' => Zones::present($presence)['by'] ?? '—',
                    'time' => $presence->last_activity_at->copy()->setTimezone($timezone)->format('H:i'),
                ]), $zone['present']),
                'present_at' => $zone['present'][0]->last_activity_at ?? null,
                'last_counted_at' => $zone['last_counted']['at'] ?? null,
                'last_counted_by' => $zone['last_counted']['by'] ?? null,
            ];

            if (($type !== null && $type !== '' && $row['type'] !== $type)
                || ($search !== '' && ! str_contains(mb_strtolower($row['name'].' '.$row['description']), $search))) {
                continue;
            }

            $rows[$row['type'] === Zones::OWN ? 'own:'.$row['id'] : 'cafca:'.sha1(Zones::key($row['name']))] = $row;
        }

        $column = match ($sortColumn ?? 'name') {
            'present' => 'present_at', // the most recent activity of the people present
            default => $sortColumn ?? 'name',
        };
        $descending = strtolower((string) $sortDirection) === 'desc';
        uasort($rows, function (array $a, array $b) use ($column, $descending): int {
            [$x, $y] = [$a[$column] ?? null, $b[$column] ?? null];
            // empty (null or blank) last, in both directions
            [$emptyX, $emptyY] = [$x === null || $x === '', $y === null || $y === ''];
            if ($emptyX || $emptyY) {
                return $emptyX <=> $emptyY ?: strnatcasecmp($a['name'], $b['name']);
            }

            $order = match (true) {
                $x instanceof \DateTimeInterface => $x <=> $y,
                is_bool($x) || is_int($x) => (int) $x <=> (int) $y,
                default => strnatcasecmp((string) $x, (string) $y),
            };

            return ($descending ? -$order : $order) ?: strnatcasecmp($a['name'], $b['name']);
        });

        return $rows;
    }
}
