<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\KnxStaff\Pages;

use App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource;
use App\Filament\Bertels\Resources\KnxStaff\KnxStaffRules;
use Filament\Resources\Pages\CreateRecord;
use Modules\Knx\Models\KnxEmployee;

class CreateKnxStaff extends CreateRecord
{
    protected static string $resource = KnxStaffResource::class;

    /** Server-side rules + whitelist: forged attributes never reach the model. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return KnxStaffRules::validated($data, null);
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();

        if ($record instanceof KnxEmployee) {
            KnxStaffRules::notifyWarnings($record);
        }
    }
}
