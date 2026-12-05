<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Opportunities\Filament\Resources\CommercialPreferenceResource;
use Modules\Opportunities\Services\CommercialPreferenceService;

class CreateCommercialPreference extends CreateRecord
{
    protected static string $resource = CommercialPreferenceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(CommercialPreferenceService::class)->create(auth()->user(), $data);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $field): array => ["data.{$field}" => $messages])
                    ->all()
            );
        }
    }
}
