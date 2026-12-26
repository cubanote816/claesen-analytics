<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\Opportunities\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Enums\FeedbackReasonCategory;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Filament\Resources\OpportunityResource;
use Modules\Opportunities\Services\OpportunityFeedbackService;

/**
 * The three feedback Actions below are the module's only write surface
 * (CLA-418 Work Unit 4). Each delegates to OpportunityFeedbackService --
 * never writes Eloquent directly here, same convention as
 * Modules/FieldOps/.../ViewMaintenanceRequest.php.
 */
class ViewOpportunity extends ViewRecord
{
    protected static string $resource = OpportunityResource::class;

    /**
     * @return array<string, string>
     */
    private static function enumOptions(string $enumClass): array
    {
        return collect($enumClass::cases())
            ->mapWithKeys(fn ($case) => [$case->value => $case->value])
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordRelevance')
                ->label(__('opportunities::resource.opportunities.actions.record_relevance'))
                ->icon('heroicon-m-hand-thumb-up')
                ->schema([
                    Select::make('assessment')
                        ->label(__('opportunities::resource.opportunities.actions.assessment'))
                        ->options(self::enumOptions(RelevanceAssessment::class))
                        ->required(),
                    Select::make('reason_category')
                        ->label(__('opportunities::resource.opportunities.actions.reason_category'))
                        ->options(self::enumOptions(FeedbackReasonCategory::class)),
                    Textarea::make('reason')
                        ->label(__('opportunities::resource.opportunities.actions.reason'))
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    app(OpportunityFeedbackService::class)->recordRelevance($this->record, auth()->user(), $data);
                    Notification::make()->title(__('opportunities::resource.opportunities.actions.feedback_recorded'))->success()->send();
                    $this->redirect(OpportunityResource::getUrl('view', ['record' => $this->record]));
                }),

            Action::make('recordPursuitDecision')
                ->label(__('opportunities::resource.opportunities.actions.record_pursuit_decision'))
                ->icon('heroicon-m-flag')
                ->schema([
                    Select::make('state')
                        ->label(__('opportunities::resource.opportunities.actions.state'))
                        ->options(self::enumOptions(PursuitState::class))
                        ->required(),
                    Textarea::make('rationale')
                        ->label(__('opportunities::resource.opportunities.actions.rationale'))
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    app(OpportunityFeedbackService::class)->recordPursuitDecision($this->record, auth()->user(), $data);
                    Notification::make()->title(__('opportunities::resource.opportunities.actions.pursuit_decision_recorded'))->success()->send();
                    $this->redirect(OpportunityResource::getUrl('view', ['record' => $this->record]));
                }),

            Action::make('recordCommercialOutcome')
                ->label(__('opportunities::resource.opportunities.actions.record_commercial_outcome'))
                ->icon('heroicon-m-trophy')
                ->schema([
                    Select::make('state')
                        ->label(__('opportunities::resource.opportunities.actions.state'))
                        ->options(self::enumOptions(CommercialOutcomeState::class))
                        ->required()
                        ->live(),
                    DateTimePicker::make('outcome_at')
                        ->label(__('opportunities::resource.opportunities.actions.outcome_at'))
                        ->required(fn (Get $get): bool => in_array($get('state'), ['won', 'lost'], true)),
                    Select::make('evidence_notice_id')
                        ->label(__('opportunities::resource.opportunities.actions.evidence_notice_id'))
                        ->options(fn (): array => $this->record->notices()->pluck('title', 'id')->all()),
                    TextInput::make('evidence_locator')
                        ->label(__('opportunities::resource.opportunities.actions.evidence_locator')),
                    TextInput::make('evidence_sha256')
                        ->label(__('opportunities::resource.opportunities.actions.evidence_sha256')),
                    Textarea::make('rationale')
                        ->label(__('opportunities::resource.opportunities.actions.rationale'))
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    try {
                        app(OpportunityFeedbackService::class)->recordCommercialOutcome($this->record, auth()->user(), $data);
                    } catch (ValidationException $exception) {
                        // OpportunityFeedbackService throws with bare field keys
                        // (unit-testable independent of Filament); Livewire's own
                        // exception-to-error-bag conversion needs them namespaced
                        // under the currently mounted action's data path.
                        $index = $this->getMountedAction()?->getNestingIndex() ?? 0;

                        throw ValidationException::withMessages(
                            collect($exception->errors())
                                ->mapWithKeys(fn (array $messages, string $field): array => ["mountedActions.{$index}.data.{$field}" => $messages])
                                ->all()
                        );
                    }

                    Notification::make()->title(__('opportunities::resource.opportunities.actions.commercial_outcome_recorded'))->success()->send();
                    $this->redirect(OpportunityResource::getUrl('view', ['record' => $this->record]));
                }),
        ];
    }
}
