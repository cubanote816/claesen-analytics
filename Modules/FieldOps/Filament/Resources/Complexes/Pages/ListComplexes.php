<?php

namespace Modules\FieldOps\Filament\Resources\Complexes\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Support\ComplexLocationState;

class ListComplexes extends ListRecords
{
    protected static string $resource = ComplexResource::class;

    /**
     * CLA-909 (022 part C, PR7). The tabs narrow the same list that search and filters narrow, so they combine.
     *
     * - All: every site, hidden ones included (S14 (7)).
     * - Location to check: no coordinates, the fake point, no street or a street without a number (027 point 2).
     * - Hidden in LightAtlas: the sites that are not sports facilities.
     *
     * «To review» is not here yet: it needs the review reason of CLA-912.
     *
     * The three badges come from one aggregate query over the sites the list can show (the page caches the
     * tabs, so it runs once per request). They count the whole list: search and filters do not change them.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = ComplexResource::getEloquentQuery()
            ->toBase()
            ->selectRaw('count(*) as all_count')
            ->selectRaw('coalesce(sum(case when '.ComplexLocationState::sqlNeedsCheck().' then 1 else 0 end), 0) as location_count')
            ->selectRaw('coalesce(sum(case when fo_complexes.is_sports_facility = 0 then 1 else 0 end), 0) as hidden_count')
            ->first();

        return [
            'all' => Tab::make(__('fieldops::resource.complexes.tabs.all'))
                ->badge((int) ($counts->all_count ?? 0)),
            'location_to_check' => Tab::make(__('fieldops::resource.complexes.tabs.location_to_check'))
                ->badge((int) ($counts->location_count ?? 0))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->whereRaw(ComplexLocationState::sqlNeedsCheck())),
            'hidden' => Tab::make(__('fieldops::resource.complexes.tabs.hidden'))
                ->badge((int) ($counts->hidden_count ?? 0))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('fo_complexes.is_sports_facility', false)),
        ];
    }
}
