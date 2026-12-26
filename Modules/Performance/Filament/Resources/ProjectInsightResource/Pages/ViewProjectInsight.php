<?php

namespace Modules\Performance\Filament\Resources\ProjectInsightResource\Pages;

use Modules\Performance\Filament\Resources\ProjectInsightResource;
use Filament\Resources\Pages\ViewRecord;
use Filament\Actions\Action;
use Modules\Performance\Jobs\AuditProjectJob;

class ViewProjectInsight extends ViewRecord
{
    protected static string $resource = ProjectInsightResource::class;
    
    protected function getHeaderActions(): array
    {
        return [
            Action::make('ai_analysis')
                ->label(fn (): string => __('performance::project_insight.actions.ai_analysis.label'))
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->action(function () {
                    AuditProjectJob::dispatch($this->record->project_id);
                    
                    \Filament\Notifications\Notification::make()
                        ->title(__('performance::project_insight.actions.ai_analysis.started_title'))
                        ->body(__('performance::project_insight.actions.ai_analysis.started_body'))
                        ->success()
                        ->send();
                })
                ->requiresConfirmation()
                ->modalHeading(fn (): string => __('performance::project_insight.actions.ai_analysis.confirm_title'))
                ->modalDescription(fn (): string => __('performance::project_insight.actions.ai_analysis.confirm_body'))
                ->modalSubmitActionLabel(fn (): string => __('performance::project_insight.actions.ai_analysis.confirm_submit')),
        ];
    }

    protected function resolveRecord($key): \Illuminate\Database\Eloquent\Model
    {
        $record = \Modules\Performance\Models\ProjectInsight::where('project_id', $key)->first();

        if (!$record) {
            // Check if it exists in legacy before creating
            $legacyExists = \Modules\Cafca\Models\Project::where('id', $key)->exists();

            if ($legacyExists) {
                $record = \Modules\Performance\Models\ProjectInsight::create([
                    'project_id' => $key,
                    'insight_type' => 'audit_budget',
                ]);
            }
        }

        return $record ?? abort(404);
    }
}
