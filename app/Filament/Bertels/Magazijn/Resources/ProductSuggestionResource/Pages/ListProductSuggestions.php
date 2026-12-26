<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource\Pages;

use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\Magazijn\Models\ProductSuggestion;

class ListProductSuggestions extends ListRecords
{
    use BertelsTablePage;

    protected static string $resource = ProductSuggestionResource::class;

    /** MAG-21 S7: one tab per status (Waiting first, so it is the default) and All. @return array<string, Tab> */
    public function getTabs(): array
    {
        $tabs = [];
        foreach (ProductSuggestion::STATUSES as $status) {
            $tabs[$status] = Tab::make()
                ->label(__("magazijn.suggestions.statuses.$status"))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('magazijn_product_suggestions.status', $status));
        }
        $tabs['all'] = Tab::make()->label(__('magazijn.table.all'));

        return $tabs;
    }
}
