<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Filament\Resources\FoMaintenanceRequestResource;
use Modules\FieldOps\Filament\Resources\MaintenanceRequests\Pages\ListMaintenanceRequests;
use Modules\FieldOps\Filament\Resources\MaintenanceRequests\Pages\ViewMaintenanceRequest;
use Modules\FieldOps\Filament\Widgets\MaintenanceRequestLifecycleWidget;
use ReflectionMethod;
use Tests\TestCase;

/**
 * CLA-752: the maintenance request screens typed their text in English, so Dutch, French and
 * German readers saw English and the user guide could not point at the buttons. English stays
 * exactly as it was.
 */
class MaintenanceRequestTranslationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @return array<string, string> action name => label */
    private function headerActionLabels(): array
    {
        $page = app(ViewMaintenanceRequest::class);
        $method = new ReflectionMethod($page, 'getHeaderActions');

        return collect($method->invoke($page))
            ->mapWithKeys(fn (Action $action): array => [$action->getName() => (string) $action->getLabel()])
            ->all();
    }

    /** @return list<string> */
    private function screenTexts(): array
    {
        $list = app(ListMaintenanceRequests::class);
        $table = FoMaintenanceRequestResource::table(Table::make($list));
        $infolist = FoMaintenanceRequestResource::infolist(Schema::make(app(ViewMaintenanceRequest::class)));

        $stats = (new ReflectionMethod(MaintenanceRequestLifecycleWidget::class, 'getStats'))
            ->invoke(app(MaintenanceRequestLifecycleWidget::class));

        return [
            FoMaintenanceRequestResource::getNavigationLabel(),
            FoMaintenanceRequestResource::getModelLabel(),
            ...array_map(fn ($column): string => (string) $column->getLabel(), array_values($table->getColumns())),
            ...collect($infolist->getComponents(withHidden: true))
                ->filter(fn ($component): bool => $component instanceof Section)
                ->map(fn (Section $section): string => (string) $section->getHeading())
                ->all(),
            ...array_map(fn (Stat $stat): string => (string) $stat->getLabel(), $stats),
            ...array_values($this->headerActionLabels()),
        ];
    }

    public function test_english_is_exactly_what_it_was(): void
    {
        app()->setLocale('en');

        $this->assertSame([
            'respond' => 'Respond / add note',
            'convert' => 'Create work order',
            'openWorkOrder' => 'Open work order',
            'cancel' => 'Cancel request',
        ], $this->headerActionLabels());

        $texts = $this->screenTexts();
        // 022 part A (CLA-934): «Service request(s)» is now «Request(s)»; the rest is as it was.
        foreach (['Requests', 'Request', '#', 'Client', 'Asset', 'Context', 'Public conversation',
            'Internal notes', 'Attachments', 'Requests received (30d)', 'Avg. first response', 'Reopen rate', 'Open alerts'] as $text) {
            $this->assertContains($text, $texts, "English text changed: {$text}");
        }

        $this->assertSame('In Review', FoMaintenanceRequestResource::statusOptions()['in_review']);
        $this->assertSame('Received', MaintenanceRequestStatus::RECEIVED->getLabel());
    }

    public function test_dutch_readers_see_dutch(): void
    {
        app()->setLocale('nl');

        $this->assertNotSame('Cancel request', $this->headerActionLabels()['cancel']);
        $this->assertNotContains('Service requests', $this->screenTexts());
        $this->assertNotContains('Public conversation', $this->screenTexts());
        $this->assertNotSame('In Review', FoMaintenanceRequestResource::statusOptions()['in_review']);
    }

    public function test_every_status_has_a_label_in_every_locale(): void
    {
        foreach (['en', 'nl', 'fr', 'de'] as $locale) {
            app()->setLocale($locale);

            foreach (MaintenanceRequestStatus::cases() as $status) {
                $label = $status->getLabel();
                $this->assertNotEmpty($label, "{$locale}: {$status->value}");
                $this->assertStringNotContainsString('fieldops::', (string) $label, "{$locale}: {$status->value}");
            }
        }
    }

    public function test_every_locale_has_the_same_request_keys(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(trans('fieldops::resource.maintenance_requests', [], $locale)));

        $english = $keys('en');
        $this->assertNotEmpty($english);
        foreach (['nl', 'fr', 'de'] as $locale) {
            $this->assertSame($english, $keys($locale), "{$locale} keys differ from en");
        }
    }
}
