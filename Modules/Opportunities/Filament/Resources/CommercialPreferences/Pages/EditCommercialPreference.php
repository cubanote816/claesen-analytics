<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Opportunities\Filament\Resources\CommercialPreferenceResource;
use Modules\Opportunities\Models\CommercialPreference;
use Modules\Opportunities\Services\CommercialPreferenceService;

class EditCommercialPreference extends EditRecord
{
    protected static string $resource = CommercialPreferenceResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof CommercialPreference);

        try {
            return app(CommercialPreferenceService::class)->update($record, auth()->user(), $data);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $field): array => ["data.{$field}" => $messages])
                    ->all()
            );
        }
    }
}
