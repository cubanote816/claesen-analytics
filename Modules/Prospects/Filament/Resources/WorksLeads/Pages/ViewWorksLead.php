<?php

declare(strict_types=1);

namespace Modules\Prospects\Filament\Resources\WorksLeads\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Modules\Prospects\Filament\Resources\WorksLeads\WorksLeadResource;
use Modules\Prospects\Services\WorksLeadPromoter;
use Modules\Prospects\Support\ProspectLanguage;
use RuntimeException;

/**
 * CLA-615 (OPP-025) — the one write on this surface, and it is deliberately
 * manual, one lead at a time.
 *
 * Promoting copies a real person's name, email and phone into the CRM. Doing it
 * in bulk, or as a side effect of opening a list, is what would turn the
 * legitimate-interest reasoning of CLA-442 into a story nobody can stand behind.
 * So: a named user presses a button on one company, after reading what it does.
 */
class ViewWorksLead extends ViewRecord
{
    protected static string $resource = WorksLeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('promoteToProspect')
                ->label(__('prospects::resource.works_lead.actions.promote'))
                ->icon('heroicon-m-arrow-right-circle')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading(__('prospects::resource.works_lead.actions.promote_heading'))
                ->modalDescription(__('prospects::resource.works_lead.actions.promote_confirmation'))
                ->modalSubmitActionLabel(__('prospects::resource.works_lead.actions.promote_confirm'))
                // CLA-621 (OPP-030) — the email goes out in the prospect's
                // language, so somebody has to say which one it is. The country
                // pre-fills it, and the field is visible before anything is
                // written: a default, not a verdict.
                ->schema([
                    Select::make('language')
                        ->label(__('prospects::resource.fields.language'))
                        ->options(ProspectLanguage::options())
                        ->default(fn (): string => ProspectLanguage::fromCountry($this->record->country_code))
                        ->required()
                        ->helperText(__('prospects::resource.works_lead.actions.language_help')),
                ])
                // Already promoted: the record exists and promoting again would
                // be a no-op, so the button is not offered.
                ->visible(fn (): bool => $this->record->promotion === null)
                ->action(function (array $data): void {
                    try {
                        $promotion = app(WorksLeadPromoter::class)->promote(
                            $this->record,
                            auth()->user(),
                            $data['language'] ?? null,
                        );
                    } catch (RuntimeException $exception) {
                        Notification::make()
                            ->title(__('prospects::resource.works_lead.actions.promote_failed'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('prospects::resource.works_lead.actions.promoted'))
                        ->body($promotion->publication_number !== null
                            ? __('prospects::resource.works_lead.actions.promoted_from', ['award' => $promotion->publication_number])
                            : null)
                        ->success()
                        ->send();

                    $this->redirect(WorksLeadResource::getUrl('view', ['record' => $this->record]));
                }),
        ];
    }
}
