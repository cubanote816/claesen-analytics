<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Resources\AnnouncementResource\Pages;

use App\Filament\Clusters\Website\Actions\PublishSiteNowAction;
use App\Filament\Clusters\Website\Concerns\ShowsSitePublicationState;
use App\Filament\Clusters\Website\Resources\AnnouncementResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAnnouncements extends ListRecords
{
    use ShowsSitePublicationState;

    protected static string $resource = AnnouncementResource::class;

    /** The trait supplies the widget; the publish + create pair is explicit (see ListProjects). */
    protected function getHeaderActions(): array
    {
        return [
            PublishSiteNowAction::make(),
            Actions\CreateAction::make(),
        ];
    }
}
