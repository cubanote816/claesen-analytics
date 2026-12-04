<?php

declare(strict_types=1);

namespace Modules\Prospects\Filament\Resources\WorksLeads\RelationManagers;

use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Prospects\Models\WorksLeadProject;

/**
 * CLA-613 (OPP-023) — what the company actually won, which is the reason to
 * call them.
 *
 * Read-only: these rows are a snapshot of a published award (CLA-612), not
 * something anyone edits here.
 *
 * CLA-617 (OPP-026) — the title is a real paragraph of ~450 characters, so the
 * table truncates it and the contract cannot actually be read. Each row now
 * opens a read-only modal with the whole thing, including the CPV codes the
 * columns never showed.
 *
 * A plain Action rather than ViewAction on purpose: `ViewAction` belongs to a
 * resource whose View page matches the record, and the owner resource here is
 * the lead, so its View page would be built for a project id instead.
 */
class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('prospects::resource.works_lead.sections.projects');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('publication_number')
                    ->label(__('prospects::resource.works_lead.fields.publication_number'))
                    ->searchable()
                    ->copyable()
                    // CLA-618 (OPP-027) — the number is only worth something if it
                    // can be checked against TED.
                    ->url(fn (WorksLeadProject $record): ?string => $record->noticeUrl())
                    ->openUrlInNewTab(),
                TextColumn::make('title')
                    ->label(__('prospects::resource.works_lead.fields.title'))
                    ->wrap()
                    ->limit(120),
                TextColumn::make('buyer_name')
                    ->label(__('prospects::resource.works_lead.fields.buyer'))
                    ->limit(40)
                    ->placeholder('—'),
                TextColumn::make('value_amount')
                    ->label(__('prospects::resource.works_lead.fields.value'))
                    ->placeholder('—'),
                TextColumn::make('published_at')
                    ->label(__('prospects::resource.works_lead.fields.published_at'))
                    ->date()
                    ->sortable(),
            ])
            ->defaultSort('published_at', 'desc')
            ->headerActions([])
            ->recordActions([
                Action::make('viewContract')
                    ->label(__('prospects::resource.works_lead.actions.view_contract'))
                    ->icon('heroicon-m-eye')
                    ->modalHeading(fn (WorksLeadProject $record): string => (string) $record->publication_number)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('prospects::resource.works_lead.actions.close'))
                    ->modalContent(fn (WorksLeadProject $record) => view(
                        'prospects::filament.resources.works-leads.contract',
                        ['project' => $record],
                    )),
            ])
            ->toolbarActions([]);
    }
}
