<?php

declare(strict_types=1);

namespace Modules\Performance\Tests\Feature;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Modules\Performance\Filament\Resources\ProjectInsightResource\Pages\ViewProjectInsight;
use ReflectionMethod;
use Tests\TestCase;

/**
 * CLA-772: the project insight "Start AI Analysis" action and its confirmation were an
 * English/Dutch ternary, so French and German readers saw English. English and Dutch are unchanged.
 */
class ProjectInsightActionLabelsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @return array{label: string, heading: string, submit: string} */
    private function texts(): array
    {
        /** @var Action $action */
        $action = collect((new ReflectionMethod(ViewProjectInsight::class, 'getHeaderActions'))->invoke(app(ViewProjectInsight::class)))
            ->first(fn ($action): bool => $action instanceof Action && $action->getName() === 'ai_analysis');

        return [
            'label' => (string) $action->getLabel(),
            'heading' => (string) $action->getModalHeading(),
            'submit' => (string) $action->getModalSubmitActionLabel(),
        ];
    }

    public function test_english_and_dutch_are_unchanged(): void
    {
        app()->setLocale('en');
        $this->assertSame(['label' => 'Start AI Analysis', 'heading' => 'AI Strategic Analysis', 'submit' => 'Start Analysis'], $this->texts());

        app()->setLocale('nl');
        $this->assertSame(['label' => 'AI Analyse Starten', 'heading' => 'AI Strategische Analyse', 'submit' => 'Start Analyse'], $this->texts());
    }

    public function test_french_and_german_readers_see_their_language(): void
    {
        foreach (['fr', 'de'] as $locale) {
            app()->setLocale($locale);
            $this->assertNotSame('Start AI Analysis', $this->texts()['label'], $locale);
            $this->assertNotSame('AI Strategic Analysis', $this->texts()['heading'], $locale);
        }
    }

    public function test_every_locale_has_the_same_action_keys(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(trans('performance::project_insight.actions', [], $locale)));

        $this->assertContains('ai_analysis.started_body', $keys('en'));
        foreach (['nl', 'fr', 'de'] as $locale) {
            $this->assertSame($keys('en'), $keys($locale), "{$locale} action keys differ from en");
        }
    }
}
