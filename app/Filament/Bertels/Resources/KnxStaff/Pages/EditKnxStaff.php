<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\KnxStaff\Pages;

use App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource;
use App\Filament\Bertels\Resources\KnxStaff\KnxStaffRules;
use Filament\Resources\Pages\EditRecord;
use Modules\Knx\Models\KnxEmployee;

/** No header actions: there is deliberately no delete (S4); deactivate with the `active` toggle. */
class EditKnxStaff extends EditRecord
{
    protected static string $resource = KnxStaffResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var KnxEmployee $record */
        $record = $this->getRecord();

        return KnxStaffRules::validated($data, $record);
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();

        if ($record instanceof KnxEmployee) {
            KnxStaffRules::notifyWarnings($record);
        }
    }
}
