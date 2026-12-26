<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\RefreshCandidateSuggestionsAction;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\Magazijn\Models\Candidate;

class ListCandidates extends ListRecords
{
    use BertelsTablePage;

    protected static string $resource = CandidateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RefreshCandidateSuggestionsAction::make(),
        ];
    }

    /** MAG-17 B3: one tab per status (Waiting first, so it is the default) and All. @return array<string, Tab> */
    public function getTabs(): array
    {
        $tabs = [];
        foreach (Candidate::STATUSES as $status) {
            $tabs[$status] = Tab::make()
                ->label(__("magazijn.candidates.statuses.$status"))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('magazijn_candidates.status', $status));
        }
        $tabs['all'] = Tab::make()->label(__('magazijn.table.all'));

        return $tabs;
    }
}
