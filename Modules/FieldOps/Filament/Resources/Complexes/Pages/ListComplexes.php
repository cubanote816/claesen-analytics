<?php

namespace Modules\FieldOps\Filament\Resources\Complexes\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Support\ComplexListQuery;
use Modules\FieldOps\Filament\Resources\Complexes\Support\ComplexLocationState;

class ListComplexes extends ListRecords
{
    protected static string $resource = ComplexResource::class;

    /** Key of the «To review» tab (also used by the reason column and the confirm actions). */
    public const TAB_TO_REVIEW = 'to_review';

    /**
     * Counts of the four badges for this request (one aggregate query, run when the first badge is drawn).
     * A plain protected property: Livewire does not keep it between requests, so every request counts again.
     */
    protected ?object $badgeCounts = null;

    /**
     * CLA-909 (022 part C, PR7). The tabs narrow the same list that search and filters narrow, so they combine.
     *
     * - All: every site, hidden ones included (S14 (7)).
     * - To review (CLA-912): the ERP signals left a review reason (group C or E) and nobody decided by hand. These
     *   sites are still shown in LightAtlas; confirming one (sports site or not) records the decision and takes it out.
     * - Location to check: no coordinates, the fake point, no street or a street without a number (027 point 2).
     * - Hidden in LightAtlas: the sites that are not sports facilities.
     *
     * CLA-933: on a Livewire update Filament builds the tabs (and keeps them for the request) while it hydrates the page
     * (ScopedModelPropertiesComponentHook → page content → getCachedTabs()), which is BEFORE Livewire puts the language
     * of the page back and BEFORE the action of that request runs. So the labels
     * and the badges are closures: they are read when the tabs are drawn, that is after the action, in the language of
     * the page. The four badges still come from one aggregate query per request (`badgeCount()`). They count the
     * whole list: search and filters do not change them.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make(fn (): string => __('fieldops::resource.complexes.tabs.all'))
                ->badge(fn (): int => $this->badgeCount('all_count')),
            self::TAB_TO_REVIEW => Tab::make(fn (): string => __('fieldops::resource.complexes.tabs.to_review'))
                ->badge(fn (): int => $this->badgeCount('review_count'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->toReview()),
            'location_to_check' => Tab::make(fn (): string => __('fieldops::resource.complexes.tabs.location_to_check'))
                ->badge(fn (): int => $this->badgeCount('location_count'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->whereRaw(ComplexLocationState::sqlNeedsCheck())),
            'hidden' => Tab::make(fn (): string => __('fieldops::resource.complexes.tabs.hidden'))
                ->badge(fn (): int => $this->badgeCount('hidden_count'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('fo_complexes.is_sports_facility', false)),
        ];
    }

    private function badgeCount(string $name): int
    {
        $this->badgeCounts ??= ComplexResource::getEloquentQuery()
            ->toBase()
            ->selectRaw('count(*) as all_count')
            ->selectRaw('coalesce(sum(case when '.ComplexListQuery::toReviewSql().' then 1 else 0 end), 0) as review_count')
            ->selectRaw('coalesce(sum(case when '.ComplexLocationState::sqlNeedsCheck().' then 1 else 0 end), 0) as location_count')
            ->selectRaw('coalesce(sum(case when fo_complexes.is_sports_facility = 0 then 1 else 0 end), 0) as hidden_count')
            ->first() ?? (object) [];

        return (int) ($this->badgeCounts->{$name} ?? 0);
    }
}
