<?php

declare(strict_types=1);

namespace Modules\Employee\Tests\Feature;

use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Modules\Cafca\Models\Employee;
use Modules\Employee\Filament\Resources\Employees\Pages\EmployeeHoursPage;
use ReflectionMethod;
use Tests\TestCase;

/**
 * CLA-767: the month buttons of the employee hours page are built before the page is mounted
 * (the in-app guide's action inventory does that), so they must not need the month or the record
 * yet. Once mounted, they keep today's labels and links.
 */
class EmployeeHoursPageActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @return array<string, Action> */
    private function headerActions(EmployeeHoursPage $page): array
    {
        $actions = (new ReflectionMethod($page, 'getHeaderActions'))->invoke($page);

        return collect($actions)->mapWithKeys(fn (Action $action): array => [$action->getName() => $action])->all();
    }

    public function test_the_month_buttons_are_built_before_the_page_is_mounted(): void
    {
        $actions = $this->headerActions(app(EmployeeHoursPage::class));

        $this->assertSame(['prev_month', 'next_month'], array_keys($actions));
    }

    public function test_once_mounted_the_buttons_keep_their_labels_and_links(): void
    {
        app()->setLocale('en');
        $page = app(EmployeeHoursPage::class);
        $page->month = '2026-03';
        $page->record = (new Employee)->forceFill(['id' => 'E042']);

        $actions = $this->headerActions($page);

        $this->assertSame('Feb 2026', $actions['prev_month']->getLabel());
        $this->assertSame('Apr 2026', $actions['next_month']->getLabel());
        $this->assertSame(EmployeeHoursPage::getUrl(['record' => 'E042', 'month' => '2026-02']), $actions['prev_month']->getUrl());
        $this->assertSame(EmployeeHoursPage::getUrl(['record' => 'E042', 'month' => '2026-04']), $actions['next_month']->getUrl());
    }

    /** On the 29th-31st the month used to overflow: March's previous month read "Mar 2026". */
    public function test_the_buttons_do_not_skip_a_month_at_the_end_of_a_month(): void
    {
        app()->setLocale('en');
        Carbon::setTestNow('2026-03-31 10:00:00');
        $page = app(EmployeeHoursPage::class);
        $page->month = '2026-03';
        $page->record = (new Employee)->forceFill(['id' => 'E042']);

        $actions = $this->headerActions($page);

        $this->assertSame('Feb 2026', $actions['prev_month']->getLabel());
        $this->assertSame(EmployeeHoursPage::getUrl(['record' => 'E042', 'month' => '2026-02']), $actions['prev_month']->getUrl());

        $page->month = '2026-01';
        $this->assertSame('Feb 2026', $this->headerActions($page)['next_month']->getLabel());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }
}
