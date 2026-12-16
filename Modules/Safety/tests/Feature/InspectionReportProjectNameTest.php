<?php

declare(strict_types=1);

namespace Modules\Safety\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\User;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Safety\Emails\InspectionReportMail;
use Modules\Safety\Models\Inspection;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-827: the PDF report and the report email show the project name with its code, instead
 * of only the code. The email subject keeps the code. Spec: odd/tasks/safety-correct-date.md, S11.
 */
class InspectionReportProjectNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The inspection owner's factory and its observers look these roles up by name.
        Role::firstOrCreate(['name' => 'project_manager', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Storage::fake(config('safety.disk'));
    }

    private function inspection(string $projectId, ?string $descr = null): Inspection
    {
        if ($descr !== null) {
            MirrorProject::create(['id' => $projectId, 'name' => 'Testklant NV', 'descr' => $descr, 'fl_active' => true]);
        }

        // The email attaches the PDF, so the inspection needs one on the (fake) disk.
        $inspection = Inspection::factory()->create([
            'project_id' => $projectId,
            'pdf_path' => "safety-inspections/1/werkplekinspectie_{$projectId}_20261215_144204.pdf",
        ]);
        Storage::disk(config('safety.disk'))->put($inspection->pdf_path, '%PDF fake content');

        return $inspection;
    }

    private function pdfHtml(Inspection $inspection): string
    {
        // The same view and data GenerateSafetyPdfJob hands to DomPDF.
        return view('safety::pdf.inspection-report-nl', [
            'inspection' => $inspection->fresh(['answers.question', 'checklist', 'presentWorkers']),
            'user' => User::find($inspection->user_id),
        ])->render();
    }

    public function test_the_pdf_shows_the_project_name_and_code(): void
    {
        $inspection = $this->inspection('P20269999', 'Testproject veldverlichting');

        $html = $this->pdfHtml($inspection);

        $this->assertStringContainsString('<th>Project:</th>', $html);
        $this->assertStringContainsString('Testproject veldverlichting (P20269999)', $html);
    }

    public function test_the_pdf_shows_only_the_code_when_the_project_is_not_in_the_mirror(): void
    {
        $inspection = $this->inspection('P20260001');

        $html = $this->pdfHtml($inspection);

        $this->assertStringContainsString('<th>Project:</th>', $html);
        $this->assertStringContainsString('<td>P20260001</td>', $html);
    }

    public function test_the_email_shows_the_project_name_and_code(): void
    {
        $inspection = $this->inspection('P20269999', 'Testproject veldverlichting');
        $mail = new InspectionReportMail($inspection, User::find($inspection->user_id));

        $mail->assertSeeInHtml('Testproject veldverlichting')
            ->assertSeeInHtml('Testproject veldverlichting (P20269999)');
    }

    // Regression: the subject keeps the code, so existing mail filters keep working.
    public function test_the_email_subject_still_carries_the_code(): void
    {
        $inspection = $this->inspection('P20269999', 'Testproject veldverlichting');
        $mail = new InspectionReportMail($inspection, User::find($inspection->user_id));

        $this->assertSame('Nieuw veiligheidsrapport – Werkplekinspectie P20269999', $mail->envelope()->subject);
    }

    public function test_the_email_shows_only_the_code_when_the_project_is_not_in_the_mirror(): void
    {
        $inspection = $this->inspection('P20260001');
        $mail = new InspectionReportMail($inspection, User::find($inspection->user_id));

        $mail->assertSeeInHtml('P20260001')
            ->assertDontSeeInHtml('P20260001 (');
    }
}
