<?php

namespace Modules\Core\Filament\Resources\Users\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Core\Filament\Resources\Users\Concerns\ManagesUserAccountActions;
use Modules\Core\Filament\Resources\Users\UserResource;
use Modules\Core\Models\User;
use Modules\FieldOps\Services\FieldOpsClientAssignmentService;

class EditUser extends EditRecord
{
    use ManagesUserAccountActions;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->changeRolesAction(),
            $this->resendActivationAction(),
            $this->revokeSessionsAction(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $record */
        $record = $this->getRecord();

        // CLA-553: fieldOpsClients isn't a plain relationship() field anymore (see
        // UserForm), so its current state has to be hydrated by hand. A client user
        // is always attached with the same pivot values across every FoClient (the
        // only writer, CreateUser::handleRecordCreation(), applies them uniformly),
        // so the first membership row is a faithful representative of all of them.
        $membership = $record->fieldOpsClients()->first();

        $data['client_ids'] = $record->fieldOpsClients()->pluck('fo_clients.id')->all();
        $data['client_pivot_is_active'] = $membership?->pivot->is_active ?? true;
        $data['client_can_view'] = $membership?->pivot->can_view ?? true;
        $data['client_can_report'] = $membership?->pivot->can_report ?? true;
        $data['client_can_manage_contacts'] = $membership?->pivot->can_manage_contacts ?? false;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $clientIds = collect($data['client_ids'] ?? [])->filter()->unique()->values()->all();
        $pivotData = [
            'is_active' => (bool) ($data['client_pivot_is_active'] ?? true),
            'can_view' => (bool) ($data['client_can_view'] ?? true),
            'can_report' => (bool) ($data['client_can_report'] ?? true),
            'can_manage_contacts' => (bool) ($data['client_can_manage_contacts'] ?? false),
        ];
        unset(
            $data['client_ids'],
            $data['client_pivot_is_active'],
            $data['client_can_view'],
            $data['client_can_report'],
            $data['client_can_manage_contacts'],
        );

        // CLA-814 (S20): update and sync commit together; a refused sync rolls the update back.
        DB::transaction(function () use ($record, $data, $clientIds, $pivotData): void {
            $record->update($data);

            // CLA-814: client contacts and technicians carry FieldOps client memberships;
            // the service checks the role on the server (other roles with client ids are
            // refused) and forces a technician's capabilities, ignoring the toggles.
            app(FieldOpsClientAssignmentService::class)->sync($record, $clientIds, $pivotData);
        });

        return $record;
    }
}
