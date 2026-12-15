<?php

declare(strict_types=1);

namespace Modules\Safety\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\ActivityLogEntry;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Safety\Filament\Resources\InspectionResource\Pages\ListInspections;
use Modules\Safety\Jobs\GenerateSafetyPdfJob;
use Modules\Safety\Models\Inspection;
use Modules\Safety\Services\InspectionDateCorrectionService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-826: a super admin corrects the date (completed_at) of an inspection that was submitted
 * later than it was carried out. Spec: odd/tasks/safety-correct-date.md.
 */
class InspectionDateCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private const LOG_NAME = 'safety_inspection_date_correction';

    private const SUBMITTED_AT = '2026-12-14 16:44:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['core.panel_mfa_enforced' => false]);
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00'));
        // The panel and the inspection owner's factory look these roles up by name.
        Role::firstOrCreate(['name' => 'project_manager', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Bus::fake([GenerateSafetyPdfJob::class]);
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function page(User $user)
    {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return Livewire::actingAs($user)->test(ListInspections::class);
    }

    private function inspection(array $override = []): Inspection
    {
        return Inspection::factory()->create(array_merge([
            'completed_at' => self::SUBMITTED_AT,
            'created_at' => self::SUBMITTED_AT,
            'updated_at' => self::SUBMITTED_AT,
        ], $override));
    }

    private function correctDate(Inspection $inspection): TestAction
    {
        return TestAction::make('correct_date')->table($inspection);
    }

    private function auditEntries(): int
    {
        return ActivityLogEntry::query()->where('log_name', self::LOG_NAME)->count();
    }

    private function assertFormMessage($component, string $message): void
    {
        $this->assertContains($message, $component->errors()->all());
    }

    private function assertNothingChanged(Inspection $inspection): void
    {
        $fresh = $inspection->fresh();
        $this->assertSame(self::SUBMITTED_AT, $fresh->completed_at->format('Y-m-d H:i:s'));
        $this->assertSame(self::SUBMITTED_AT, $fresh->created_at->format('Y-m-d H:i:s'));
        $this->assertSame(0, $this->auditEntries());
        Bus::assertNotDispatched(GenerateSafetyPdfJob::class);
    }

    // S1 + S4 + S8: the corrected date is stored; created_at stays the submission moment.
    public function test_super_admin_corrects_the_date(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $this->page($admin)
            ->callAction($this->correctDate($inspection), [
                'completed_at' => '2026-11-28 09:30:00',
                'reason' => 'Inspectie op papier uitgevoerd, later ingevoerd.',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified(__('safety::inspections.actions.correct_date_success'));

        $fresh = $inspection->fresh();
        $this->assertSame('2026-11-28 09:30:00', $fresh->completed_at->format('Y-m-d H:i:s'));
        $this->assertSame(self::SUBMITTED_AT, $fresh->created_at->format('Y-m-d H:i:s'));
    }

    // S5: who, old value, new value and reason are audited.
    public function test_the_correction_is_audited(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $this->page($admin)->callAction($this->correctDate($inspection), [
            'completed_at' => '2026-11-28 09:30:00',
            'reason' => 'Inspectie op papier uitgevoerd, later ingevoerd.',
        ]);

        $entry = ActivityLogEntry::query()->where('log_name', self::LOG_NAME)->sole();
        $this->assertSame($admin->id, (int) $entry->causer_id);
        $this->assertSame($inspection->id, (int) $entry->subject_id);
        $this->assertSame(Inspection::class, $entry->subject_type);
        $this->assertSame(self::SUBMITTED_AT, $entry->properties['from']);
        $this->assertSame('2026-11-28 09:30:00', $entry->properties['to']);
        $this->assertSame('Inspectie op papier uitgevoerd, later ingevoerd.', $entry->properties['reason']);
    }

    // S6: the PDF is regenerated for the corrected inspection, on behalf of the actor.
    public function test_the_pdf_is_regenerated(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $this->page($admin)->callAction($this->correctDate($inspection), [
            'completed_at' => '2026-11-28 09:30:00',
            'reason' => 'Paper inspection, entered later.',
        ]);

        Bus::assertDispatched(
            GenerateSafetyPdfJob::class,
            fn (GenerateSafetyPdfJob $job) => $job->inspectionId === $inspection->id && $job->userId === $admin->id,
        );
    }

    public static function datesAfterSubmission(): iterable
    {
        yield 'one minute after submission' => ['2026-12-14 16:45:00'];
        yield 'in the future' => ['2026-12-16 08:00:00'];
    }

    // S2 + S8: never later than the submission (and therefore never in the future).
    #[DataProvider('datesAfterSubmission')]
    public function test_a_date_after_submission_is_rejected(string $date): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $component = $this->page($admin)
            ->callAction($this->correctDate($inspection), ['completed_at' => $date, 'reason' => 'Typo.'])
            ->assertHasFormErrors(['completed_at']);

        $this->assertFormMessage($component, 'The date cannot be later than when the inspection was submitted (14-12-2026 16:44).');

        $this->assertNothingChanged($inspection);
    }

    // S2 + S8: at most three months before the submission.
    public function test_a_date_more_than_three_months_before_submission_is_rejected(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $component = $this->page($admin)
            ->callAction($this->correctDate($inspection), ['completed_at' => '2026-09-14 16:43:00', 'reason' => 'Old.'])
            ->assertHasFormErrors(['completed_at']);

        $this->assertFormMessage($component, 'The date cannot be more than 3 months before submission (14-09-2026 16:44).');

        $this->assertNothingChanged($inspection);
    }

    // S2: the three-month boundary itself is allowed.
    public function test_exactly_three_months_before_submission_is_accepted(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $this->page($admin)
            ->callAction($this->correctDate($inspection), ['completed_at' => '2026-09-14 16:44:00', 'reason' => 'Old.'])
            ->assertHasNoFormErrors();

        $this->assertSame('2026-09-14 16:44:00', $inspection->fresh()->completed_at->format('Y-m-d H:i:s'));
    }

    // S8: the Dutch message carries the same values.
    public function test_the_dutch_message_is_shown_in_dutch(): void
    {
        app()->setLocale('nl');
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $component = $this->page($admin)
            ->callAction($this->correctDate($inspection), ['completed_at' => '2026-12-14 17:00:00', 'reason' => 'Typo.'])
            ->assertHasFormErrors(['completed_at']);

        $this->assertFormMessage($component, 'De datum mag niet later zijn dan het moment waarop de inspectie werd ingediend (14-12-2026 16:44).');

        $this->assertNothingChanged($inspection);
    }

    // S3: the reason is mandatory and at most 500 characters.
    public static function invalidReasons(): iterable
    {
        yield 'missing' => ['', 'required'];
        yield 'too long' => [str_repeat('a', 501), 'max'];
    }

    #[DataProvider('invalidReasons')]
    public function test_an_invalid_reason_is_rejected(string $reason, string $rule): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        $this->page($admin)
            ->callAction($this->correctDate($inspection), ['completed_at' => '2026-11-28 09:30:00', 'reason' => $reason])
            ->assertHasFormErrors(['reason' => $rule]);

        $this->assertNothingChanged($inspection);
    }

    // S2: the rules hold on the server side too, not only in the form.
    public function test_the_service_refuses_an_invalid_date(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();

        try {
            app(InspectionDateCorrectionService::class)
                ->correct($inspection, Carbon::parse('2026-12-15 10:00:00'), 'Typo.', $admin);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(
                ['The date cannot be later than when the inspection was submitted (14-12-2026 16:44).'],
                $e->errors()['completed_at'],
            );
        }

        $this->assertNothingChanged($inspection);
    }

    // S7: only super admins.
    public static function otherPanelRoles(): iterable
    {
        yield 'admin' => ['admin'];
        yield 'viewer' => ['viewer'];
        yield 'financial_manager' => ['financial_manager'];
        yield 'hr_manager' => ['hr_manager'];
    }

    #[DataProvider('otherPanelRoles')]
    public function test_other_roles_do_not_see_the_action_and_cannot_correct(string $role): void
    {
        $inspection = $this->inspection();
        $component = $this->page($this->userWithRole($role))
            ->assertActionHidden($this->correctDate($inspection));

        try {
            $component->callAction($this->correctDate($inspection), [
                'completed_at' => '2026-11-28 09:30:00',
                'reason' => 'Not allowed.',
            ]);
        } catch (\Throwable) {
            // A refusal is fine; what matters is that nothing is stored.
        }

        $this->assertNothingChanged($inspection);
        $this->assertFalse($this->userWithRole($role)->can('correctDate', $inspection));
    }

    // S7: never on archived inspections.
    public function test_the_action_is_hidden_for_archived_inspections(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection();
        $inspection->delete();

        $this->page($admin)->assertActionHidden($this->correctDate($inspection));

        $this->assertSame(self::SUBMITTED_AT, Inspection::withTrashed()->find($inspection->id)->completed_at->format('Y-m-d H:i:s'));
    }

    // Regression: the list and its existing actions behave as before for a super admin.
    public function test_existing_actions_are_still_shown(): void
    {
        $admin = $this->userWithRole('super_admin');
        $inspection = $this->inspection(['pdf_path' => 'safety-inspections/1/report.pdf']);

        $this->page($admin)
            ->assertOk()
            ->assertCanSeeTableRecords([$inspection])
            ->assertActionVisible(TestAction::make('view')->table($inspection))
            ->assertActionVisible(TestAction::make('download_pdf')->table($inspection))
            ->assertActionVisible(TestAction::make('regenerate_pdf')->table($inspection))
            ->assertActionVisible(TestAction::make('archive')->table($inspection));
    }
}
