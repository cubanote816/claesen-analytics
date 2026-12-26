<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Modules\Magazijn\Models\Zone;
use Modules\Magazijn\Services\InventorySince;
use Modules\Magazijn\Services\Zones;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * MAG-24 S5: the office manages its own zones (the ones CAFCA does not have): create, edit, delete. The rules (name unique
 * case-insensitively, never a CAFCA warehouse name) live in Zones, the same code the API's zone list reads.
 */
final class ZoneActions
{
    public static function create(): Action
    {
        return Action::make('create_zone')
            ->label(fn (): string => __('magazijn.zones.actions.create'))
            ->icon('heroicon-o-plus')
            ->color('primary')
            ->visible(fn (): bool => MagazijnAccess::allows())
            ->modalHeading(fn (): string => __('magazijn.zones.actions.create'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.zones.actions.save'))
            ->fillForm(['is_active' => true])
            ->schema(fn (): array => self::fields(null))
            ->action(function (array $data): void {
                abort_unless(MagazijnAccess::allows(), 403);

                app(Zones::class)->saveOwn(null, $data);
                self::saved('created_title');
            });
    }

    /**
     * MAG-25 S3: «Inventory since», the one central date (Stock, Zones and the app start «Counted since» from it). Saving an
     * empty value clears it. Who and when are kept by InventorySince.
     */
    public static function inventorySince(): Action
    {
        return Action::make('inventory_since')
            ->label(fn (): string => __('magazijn.inventory_since.action'))
            ->icon('heroicon-o-calendar-days')
            ->color('gray')
            ->visible(fn (): bool => MagazijnAccess::allows())
            ->modalHeading(fn (): string => __('magazijn.inventory_since.label'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.zones.actions.save'))
            ->fillForm(fn (): array => ['inventory_since' => app(InventorySince::class)->get()])
            ->schema(fn (): array => [
                DatePicker::make('inventory_since')
                    ->label(fn (): string => __('magazijn.inventory_since.label'))
                    ->helperText(fn (): string => __('magazijn.inventory_since.help'))
                    ->native(false)
                    ->displayFormat('d/m/Y'),
            ])
            ->action(function (array $data, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                $value = $data['inventory_since'] ?? null;
                if (! app(InventorySince::class)->set($value, auth()->user())) {
                    Notification::make()->title(__('validation.date', ['attribute' => __('magazijn.inventory_since.label')]))->danger()->send();

                    return;
                }

                // The page's «Counted since» follows the new date at once (no reload needed before clicking a zone)
                if (is_object($livewire) && property_exists($livewire, 'tableFilters')) {
                    $day = app(InventorySince::class)->get();
                    $livewire->tableFilters['counted_since']['counted_since'] = $day;
                    if (property_exists($livewire, 'tableDeferredFilters') && is_array($livewire->tableDeferredFilters)) {
                        $livewire->tableDeferredFilters['counted_since']['counted_since'] = $day;
                    }
                }

                Notification::make()->title(__(filled($value) ? 'magazijn.inventory_since.saved' : 'magazijn.inventory_since.cleared'))->success()->send();
            });
    }

    public static function edit(): Action
    {
        return Action::make('edit_zone')
            ->label(fn (): string => __('magazijn.zones.actions.edit'))
            ->icon('heroicon-o-pencil-square')
            ->visible(fn ($record): bool => MagazijnAccess::allows() && self::isOwn($record))
            ->modalHeading(fn ($record): string => __('magazijn.zones.actions.edit').' — '.($record['name'] ?? ''))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.zones.actions.save'))
            ->fillForm(fn ($record): array => ['name' => $record['name'], 'description' => $record['description'], 'is_active' => $record['active']])
            ->schema(fn ($record): array => self::fields((int) $record['id']))
            ->action(function (array $data, $record): void {
                abort_unless(MagazijnAccess::allows() && self::isOwn($record), 403);

                app(Zones::class)->saveOwn(Zone::query()->findOrFail($record['id']), $data);
                self::saved('updated_title');
            });
    }

    public static function delete(): Action
    {
        return Action::make('delete_zone')
            ->label(fn (): string => __('magazijn.zones.actions.delete'))
            ->icon('heroicon-o-trash')
            ->visible(fn ($record): bool => MagazijnAccess::allows() && self::isOwn($record))
            ->requiresConfirmation()
            ->modalHeading(fn ($record): string => __('magazijn.zones.actions.delete').' — '.($record['name'] ?? ''))
            ->modalDescription(fn (): string => __('magazijn.zones.modal.delete_description'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.zones.actions.delete'))
            ->action(function ($record): void {
                abort_unless(MagazijnAccess::allows() && self::isOwn($record), 403);

                app(Zones::class)->deleteOwn(Zone::query()->findOrFail($record['id']));
                self::saved('deleted_title');
            });
    }

    /** @param array<string, mixed>|mixed $record a row of the zones table */
    private static function isOwn(mixed $record): bool
    {
        return is_array($record) && ($record['type'] ?? null) === Zones::OWN && isset($record['id']);
    }

    private static function saved(string $title): void
    {
        Notification::make()->title(__("magazijn.zones.notifications.$title"))->success()->send();
    }

    /** @return list<Component> */
    private static function fields(?int $ignoreId): array
    {
        return [
            TextInput::make('name')
                ->label(fn (): string => __('magazijn.zones.fields.name'))
                ->required()
                ->maxLength(Zones::MAX_NAME)
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
                    if (($error = app(Zones::class)->nameError((string) $value, $ignoreId)) !== null) {
                        $fail($error);
                    }
                }),
            Textarea::make('description')
                ->label(fn (): string => __('magazijn.zones.fields.description'))
                ->maxLength(255)
                ->rows(2),
            Toggle::make('is_active')
                ->label(fn (): string => __('magazijn.zones.fields.active'))
                ->helperText(fn (): string => __('magazijn.zones.fields.active_help'))
                ->default(true),
        ];
    }
}
