<?php

declare(strict_types=1);

namespace Modules\Employee\Tests\Feature;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Modules\Cafca\Filament\Resources\Employees\Pages\EditEmployee;
use Modules\Cafca\Filament\Resources\Employees\Pages\ViewEmployee;
use Modules\Employee\Filament\Resources\Employees\Pages\EmployeeAnalytics;
use ReflectionMethod;
use Tests\TestCase;

/**
 * CLA-772: the employee actions the user guide names had their labels typed as an English/Dutch
 * ternary, so French and German readers saw English. English and Dutch stay exactly as they were.
 */
class EmployeeActionLabelsTest extends TestCase
{
    private const ENGLISH = [
        'refreshAi' => 'Recalculate AI Analysis',
        'downloadPdf' => 'Download Report',
        'view_hours' => 'View Hours',
        'save' => 'Save changes',
        'cancel' => 'Cancel',
    ];

    private const DUTCH = [
        'refreshAi' => 'IA Analyse Herberekenen',
        'downloadPdf' => 'Rapport Downloaden',
        'view_hours' => 'Uren bekijken',
        'save' => 'Wijzigingen opslaan',
        'cancel' => 'Annuleren',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @return array<string, string> action name => label */
    private function labels(): array
    {
        $actions = [
            ...(new ReflectionMethod(EmployeeAnalytics::class, 'getHeaderActions'))->invoke(app(EmployeeAnalytics::class)),
            ...(new ReflectionMethod(ViewEmployee::class, 'getHeaderActions'))->invoke(app(ViewEmployee::class)),
            ...(new ReflectionMethod(EditEmployee::class, 'getFormActions'))->invoke(app(EditEmployee::class)),
        ];

        return collect($actions)
            ->filter(fn ($action): bool => $action instanceof Action && array_key_exists($action->getName(), self::ENGLISH))
            ->mapWithKeys(fn (Action $action): array => [$action->getName() => (string) $action->getLabel()])
            ->sortKeys()
            ->all();
    }

    public function test_english_and_dutch_are_unchanged(): void
    {
        app()->setLocale('en');
        $this->assertSame(Arr::sortRecursive(self::ENGLISH), $this->labels());

        app()->setLocale('nl');
        $this->assertSame(Arr::sortRecursive(self::DUTCH), $this->labels());
    }

    public function test_french_and_german_readers_see_their_language(): void
    {
        foreach (['fr', 'de'] as $locale) {
            app()->setLocale($locale);

            foreach (['refreshAi', 'downloadPdf', 'view_hours', 'save'] as $name) {
                $this->assertNotSame(self::ENGLISH[$name], $this->labels()[$name], "{$locale}: {$name}");
            }
        }
    }

    public function test_every_locale_has_the_same_action_keys(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(trans('employees/resource.actions', [], $locale)));

        foreach (['nl', 'fr', 'de'] as $locale) {
            $this->assertSame($keys('en'), $keys($locale), "{$locale} action keys differ from en");
        }
        $this->assertContains('refresh_ai.limit_body', $keys('en'));
    }
}
