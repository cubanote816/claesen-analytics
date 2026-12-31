<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\MaintenanceWorkOrders\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Filament\Resources\ElectricalBoardResource;
use Modules\FieldOps\Filament\Resources\FoMaintenanceRecordResource;
use Modules\FieldOps\Filament\Resources\FoMaintenanceWorkOrderResource;
use Modules\FieldOps\Filament\Resources\LuminaireResource;
use Modules\FieldOps\Filament\Resources\StructureResource;
use Modules\FieldOps\Filament\Resources\TerrainResource;
use Modules\FieldOps\Filament\Support\FieldOpsBreadcrumbs;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\MaintenanceWorkOrderService;
use Modules\FieldOps\Services\WorkOrderReportingService;

class ViewMaintenanceWorkOrder extends ViewRecord
{
    protected static string $resource = FoMaintenanceWorkOrderResource::class;

    // See ViewTerrain::getResourceBreadcrumbs() / FieldOpsBreadcrumbs docblock.
    public function getResourceBreadcrumbs(): array
    {
        return FieldOpsBreadcrumbs::maintenanceWorkOrderAncestors(
            $this->record->maintainable_type,
            $this->record->maintainable_id,
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openEquipment')
                ->label(__('fieldops::resource.work_orders.actions.open_equipment'))
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(fn (): string => match ($this->record->maintainable_type) {
                    Luminaire::class => LuminaireResource::getUrl('view', ['record' => $this->record->maintainable_id]),
                    Structure::class => StructureResource::getUrl('view', ['record' => $this->record->maintainable_id]),
                    Terrain::class => TerrainResource::getUrl('view', ['record' => $this->record->maintainable_id]),
                    default => ElectricalBoardResource::getUrl('view', ['record' => $this->record->maintainable_id]),
                }),
            Action::make('viewMaintenanceRecord')
                ->label(__('fieldops::resource.work_orders.actions.view_record'))
                ->icon('heroicon-m-document-check')
                ->visible(fn (): bool => $this->record->maintenance_record_id !== null)
                ->url(fn (): string => FoMaintenanceRecordResource::getUrl('view', ['record' => $this->record->maintenance_record_id])),
            // Manual «Avisar al cliente» (CLA-866, L61): the system never sends the visit notice
            // by itself. Visible exactly when the API would accept it: the planning rule
            // (admin, or project manager in scope) and an open order with an upcoming date.
            Action::make('notifyClient')
                ->label(__('fieldops::resource.work_orders.actions.notify_client'))
                ->icon('heroicon-m-envelope')
                ->color('info')
                ->modalDescription(__('fieldops::resource.work_orders.actions.notify_client_description'))
                ->visible(fn (): bool => auth()->user() !== null
                    && app(WorkOrderReportingService::class)->canPlan(auth()->user(), $this->record)
                    && app(MaintenanceWorkOrderService::class)->canAnnounceVisit($this->record))
                ->schema([
                    Textarea::make('message')
                        ->label(__('fieldops::resource.work_orders.fields.notice_message'))
                        ->helperText(__('fieldops::resource.work_orders.fields.notice_message_help'))
                        ->maxLength(1000)
                        ->rows(4),
                ])
                ->action(function (array $data): void {
                    try {
                        $notice = app(MaintenanceWorkOrderService::class)->notifyClient(
                            $this->record,
                            auth()->user(),
                            $data['message'] ?? null,
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->title(__('fieldops::resource.work_orders.notifications.client_not_notified'))
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();

                        return;
                    } catch (AuthorizationException) {
                        Notification::make()
                            ->title(__('fieldops::resource.work_orders.notifications.client_not_notified'))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('fieldops::resource.work_orders.notifications.client_notified', ['count' => $notice['recipients_count']]))
                        ->success()
                        ->send();
                    $this->record->refresh();
                }),
            Action::make('validateAndClose')
                ->label(__('fieldops::resource.work_orders.actions.validate'))
                ->icon('heroicon-m-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record->status === MaintenanceWorkOrderStatus::AWAITING_VALIDATION)
                ->action(function (): void {
                    app(MaintenanceWorkOrderService::class)->close($this->record, auth()->id());
                    Notification::make()->title(__('fieldops::resource.work_orders.notifications.closed'))->success()->send();
                    $this->refreshFormData(['status', 'validated_at', 'maintenance_record_id']);
                }),
            Action::make('returnForCorrection')
                ->label(__('fieldops::resource.work_orders.actions.return_for_correction'))
                ->icon('heroicon-m-arrow-uturn-left')
                ->color('warning')
                ->visible(fn (): bool => $this->record->status === MaintenanceWorkOrderStatus::AWAITING_VALIDATION)
                ->schema([
                    Textarea::make('return_reason')
                        ->label(__('fieldops::resource.work_orders.fields.return_reason'))
                        ->required()
                        ->maxLength(4000)
                        ->rows(4),
                ])
                ->action(function (array $data): void {
                    app(MaintenanceWorkOrderService::class)->returnForCorrection(
                        $this->record,
                        auth()->id(),
                        $data['return_reason'],
                    );
                    Notification::make()->title(__('fieldops::resource.work_orders.notifications.returned'))->warning()->send();
                    $this->refreshFormData(['status', 'returned_at', 'returned_by_user_id', 'return_reason']);
                }),
            Action::make('overrideAndClose')
                ->label(__('fieldops::resource.work_orders.actions.override'))
                ->icon('heroicon-m-shield-exclamation')
                ->color('warning')
                ->visible(fn (): bool => ! in_array($this->record->status, [MaintenanceWorkOrderStatus::AWAITING_VALIDATION, MaintenanceWorkOrderStatus::COMPLETED, MaintenanceWorkOrderStatus::CANCELLED], true))
                ->schema([
                    Textarea::make('override_reason')
                        ->label(__('fieldops::resource.work_orders.fields.override_reason'))
                        ->helperText(__('fieldops::resource.work_orders.fields.override_reason_help'))
                        ->required()->rows(4),
                ])
                ->action(function (array $data): void {
                    app(MaintenanceWorkOrderService::class)->close($this->record, auth()->id(), $data['override_reason']);
                    Notification::make()->title(__('fieldops::resource.work_orders.notifications.closed'))->warning()->send();
                    $this->refreshFormData(['status', 'validated_at', 'maintenance_record_id', 'override_reason']);
                }),
            Action::make('cancel')
                ->label(__('fieldops::resource.work_orders.actions.cancel'))
                ->icon('heroicon-m-x-circle')
                ->color('danger')
                ->visible(fn (): bool => ! in_array($this->record->status, [MaintenanceWorkOrderStatus::COMPLETED, MaintenanceWorkOrderStatus::CANCELLED], true))
                ->schema([
                    Textarea::make('cancellation_reason')
                        ->label(__('fieldops::resource.work_orders.fields.cancellation_reason'))
                        ->helperText(__('fieldops::resource.work_orders.fields.cancellation_reason_help'))
                        ->required()->rows(3),
                    // CLA-902: the only text a client request's reporter receives; hidden for orders without a request.
                    Textarea::make('client_message')
                        ->label(__('fieldops::resource.work_orders.fields.cancellation_client_message'))
                        ->helperText(__('fieldops::resource.work_orders.fields.cancellation_client_message_help'))
                        ->maxLength(2000)
                        ->rows(3)
                        ->visible(fn (): bool => $this->record->serviceRequest()->exists()),
                ])
                ->action(function (array $data): void {
                    app(MaintenanceWorkOrderService::class)->cancel(
                        $this->record,
                        auth()->id(),
                        $data['cancellation_reason'],
                        $data['client_message'] ?? null,
                    );
                    Notification::make()->title(__('fieldops::resource.work_orders.notifications.cancelled'))->danger()->send();
                    $this->refreshFormData(['status', 'cancelled_at', 'cancellation_reason']);
                }),
            EditAction::make()->visible(fn (): bool => FoMaintenanceWorkOrderResource::canEdit($this->record)),
        ];
    }
}
