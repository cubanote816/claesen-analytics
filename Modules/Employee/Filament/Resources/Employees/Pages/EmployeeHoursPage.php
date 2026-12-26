<?php

namespace Modules\Employee\Filament\Resources\Employees\Pages;

use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Modules\Employee\Filament\Resources\EmployeeResource;
use Modules\Employee\Services\EmployeeTimeService;

class EmployeeHoursPage extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    protected string $view = 'employee::filament.resources.employees.pages.employee-hours-page';

    public string $month = '';
    public ?array $data  = null;
    public ?array $trend = null;
    public ?string $errorMessage = null;

    public static function getNavigationLabel(): string
    {
        return app()->getLocale() === 'nl' ? 'Uren' : 'Hours';
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-clock';
    }

    public function getTitle(): \Illuminate\Contracts\Support\Htmlable|string
    {
        $isNl = app()->getLocale() === 'nl';
        return $isNl ? 'Uren Overzicht' : 'Hours Overview';
    }

    public function getHeading(): \Illuminate\Contracts\Support\Htmlable|string
    {
        return $this->record->name;
    }

    public function getSubheading(): \Illuminate\Contracts\Support\Htmlable|string|null
    {
        return $this->getMonthLabel();
    }

    public function getBreadcrumb(): string
    {
        return $this->getMonthLabel() ?? parent::getBreadcrumb();
    }

    private function getMonthLabel(): ?string
    {
        if (!$this->month) {
            return null;
        }
        $date = Carbon::createFromFormat('Y-m', $this->month);
        $isNl = app()->getLocale() === 'nl';
        return $date ? $date->locale($isNl ? 'nl' : 'en')->isoFormat('MMMM Y') : $this->month;
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->month = request()->query('month', Carbon::now()->format('Y-m'));
        $this->loadData();

        try {
            $this->trend = app(EmployeeTimeService::class)->getYearlyHoursTrend((string) $this->record->id);
        } catch (\Exception $e) {
            $this->trend = null;
        }
    }

    public function updatedMonth(): void
    {
        $this->loadData();
    }

    private function loadData(): void
    {
        try {
            $service    = app(EmployeeTimeService::class);
            $this->data = $service->getMonthWeeksStats((string) $this->record->id, $this->month);
        } catch (\Exception $e) {
            $this->errorMessage = $e->getMessage();
            $this->data         = null;
        }
    }

    protected function getHeaderActions(): array
    {
        // CLA-767: labels and links are resolved at render, once mount() has set the month and
        // the record; the actions themselves can be built before (the guide's action inventory).
        return [
            Action::make('prev_month')
                ->label(fn (): string => $this->monthButtonLabel(-1))
                ->icon('heroicon-o-chevron-left')
                ->color('gray')
                ->outlined()
                ->url(fn (): string => static::getUrl(['record' => $this->record, 'month' => $this->shiftedMonth(-1)])),

            Action::make('next_month')
                ->label(fn (): string => $this->monthButtonLabel(1))
                ->icon('heroicon-o-chevron-right')
                ->iconPosition(\Filament\Support\Enums\IconPosition::After)
                ->color('gray')
                ->outlined()
                ->url(fn (): string => static::getUrl(['record' => $this->record, 'month' => $this->shiftedMonth(1)])),
        ];
    }

    private function shiftedMonth(int $months): string
    {
        return Carbon::createFromFormat('Y-m', $this->month)?->copy()->addMonthsNoOverflow($months)->format('Y-m') ?? '';
    }

    private function monthButtonLabel(int $months): string
    {
        return Carbon::createFromFormat('Y-m', $this->month)?->copy()->addMonthsNoOverflow($months)
            ->locale(app()->getLocale() === 'nl' ? 'nl' : 'en')->isoFormat('MMM Y') ?? '';
    }
}
