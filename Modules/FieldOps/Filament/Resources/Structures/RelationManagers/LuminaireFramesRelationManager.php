<?php

namespace Modules\FieldOps\Filament\Resources\Structures\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\FieldOps\Filament\Resources\LuminaireFrameResource;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Services\FrameTerrainService;
use Modules\FieldOps\Support\TranslatedName;

/**
 * Structure belongsToMany LuminaireFrame (fo_luminaire_frame_structure) — attach/detach
 * of existing frames and a create shortcut that links the new frame back to this
 * structure. The frame's own luminaires are still managed from its resource page.
 */
class LuminaireFramesRelationManager extends RelationManager
{
    protected static string $relationship = 'luminaireFrames';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('fieldops::resource.luminaire_frames.plural_label');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->luminaireFrames()->count();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modelLabel(__('fieldops::resource.luminaire_frames.model_label'))
            ->pluralModelLabel(__('fieldops::resource.luminaire_frames.plural_label'))
            // via_structure: completes the browse-down navigation flow (this tab had no
            // row link before — CLA-278) and lets the Frame page's breadcrumb reflect the
            // structure the user actually navigated through (a real M:N relation).
            ->recordUrl(fn ($record) => LuminaireFrameResource::getUrl('view', [
                'record' => $record,
                'via_structure' => $this->getOwnerRecord()->getKey(),
            ]))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('sort_order')
                    ->label(__('fieldops::resource.luminaire_frames.fields.sort_order'))
                    ->sortable(),
                TextColumn::make('frameType.name')
                    ->label(__('fieldops::resource.luminaire_frames.fields.frame_type'))
                    ->formatStateUsing(fn ($record) => '#'.$record->id.' — '.$record->frameType?->name)
                    ->badge()
                    ->color('info'),
                TextColumn::make('terrain.name')
                    ->label(__('fieldops::resource.luminaire_frames.fields.default_terrain'))
                    ->getStateUsing(fn ($record) => $record->terrain ? TranslatedName::of($record->terrain, 'name') : null)
                    ->placeholder('—'),
                TextColumn::make('luminaires_count')
                    ->label(__('fieldops::resource.luminaire_frames.fields.luminaires_count'))
                    ->counts('luminaires'),
            ])
            ->headerActions([
                Action::make('createLuminaireFrame')
                    ->label(__('fieldops::resource.luminaire_frames.actions.create'))
                    ->button()
                    ->icon('heroicon-m-plus')
                    ->color('primary')
                    // CLA-751: resolved at render, once Filament has set the owner record.
                    ->url(fn (): string => LuminaireFrameResource::getUrl('create', [
                        'structure_ids' => [$this->getOwnerRecord()->getKey()],
                    ])),
                AttachAction::make()
                    ->recordSelect(fn (Select $select) => $select
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => LuminaireFrame::query()
                            ->whereHas('frameType', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                            ->orWhere('id', 'like', "%{$search}%")
                            ->with('frameType')
                            ->limit(50)
                            ->get()
                            ->mapWithKeys(fn (LuminaireFrame $frame) => [$frame->id => '#'.$frame->id.' — '.$frame->frameType?->name]))
                        ->getOptionLabelUsing(function ($value) {
                            $frame = LuminaireFrame::with('frameType')->find($value);

                            return $frame ? '#'.$frame->id.' — '.$frame->frameType?->name : null;
                        }))
                    ->after(function (array $data): void {
                        $frame = LuminaireFrame::find($data['recordId'] ?? null);
                        if ($frame) {
                            $frame->bumpVersionIfUnchanged(max((int) ($frame->version ?? 1), 1));
                        }
                    }),
            ])
            ->recordActions([
                DetachAction::make()
                    ->after(function (LuminaireFrame $record): void {
                        $versionBefore = max((int) ($record->version ?? 1), 1);
                        app(FrameTerrainService::class)->pruneInvalidTerrainsForFrame($record, $versionBefore);
                        $record->bumpVersionIfUnchanged($versionBefore);
                    }),
            ]);
    }
}
