<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Modules\Intelligence\Jobs\GenerateBudgetSimulationJob;
use Modules\Intelligence\Services\BudgetAssistantService;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\MaterialIntelligenceService;
use Modules\Intelligence\Services\ProjectSimilarityService;
use Modules\Intelligence\Services\VertexGeminiHttp;
use Modules\Performance\Models\Mirror\MirrorMaterial;
use Modules\Performance\Services\AuditProjectService;
use Modules\Performance\Services\TechnicianAnalysisService;
use Tests\TestCase;

/**
 * CLA-732 S1 / CLA-773 S5 — each Intelligence/Performance consumer still
 * performs its Gemini request, and does so through GeminiService (the single
 * gate), which sends through VertexGeminiHttp (endpoint + request).
 */
class VertexGeminiConsumersTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';

    /** @var object{requests: int, endpoints: int} */
    private object $calls;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->calls = (object) ['requests' => 0, 'endpoints' => 0];
        $calls = $this->calls;

        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });

        $this->app->instance(VertexGeminiHttp::class, new class($calls) extends VertexGeminiHttp
        {
            public function __construct(private object $calls) {}

            public function request(string $token): PendingRequest
            {
                $this->calls->requests++;

                return parent::request($token);
            }

            public function endpoint(): string
            {
                $this->calls->endpoints++;

                return 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';
            }
        });
    }

    private function fakeGemini(string $text = '{"ok":true}'): void
    {
        Http::fake([
            'europe-west1-aiplatform.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => $text]]]]],
            ], 200),
        ]);
    }

    private function assertWentThroughTheHelper(): void
    {
        $this->assertGreaterThanOrEqual(1, $this->calls->endpoints, 'endpoint() was not used');
        $this->assertGreaterThanOrEqual(1, $this->calls->requests, 'request() was not used');
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'europe-west1-aiplatform.googleapis.com')
            && $request->header('Authorization') === ['Bearer fake-access-token']);
    }

    public function test_gemini_service_uses_the_helper_and_keeps_its_parsing(): void
    {
        $this->fakeGemini('{"detected_locale":"nl","translations":{"en":"hi"}}');

        $result = app(GeminiService::class)->generateStructuredResponse('prompt');

        $this->assertSame(['detected_locale' => 'nl', 'translations' => ['en' => 'hi']], $result);
        $this->assertWentThroughTheHelper();
    }

    public function test_audit_project_service_uses_the_helper_and_keeps_its_parsing(): void
    {
        $this->fakeGemini('{"efficiency_score":77}');

        $result = app(AuditProjectService::class)->auditProject(['category' => 'Sport', 'invoiced' => 100], [
            'total_profit' => 1, 'margin' => 2, 'meta_labor' => 3, 'efficiency_score' => 4,
        ]);

        $this->assertSame(77, $result['efficiency_score']);
        $this->assertWentThroughTheHelper();
    }

    public function test_material_intelligence_service_uses_the_helper(): void
    {
        $this->fakeGemini('{"category_ai":"Masten","tags":["LED"]}');

        $material = new MirrorMaterial;
        $material->id = 991;
        $material->description = 'Test mast';
        $material->cost_price = 10;

        try {
            app(MaterialIntelligenceService::class)->learn($material);
        } finally {
            $this->assertWentThroughTheHelper();
        }
    }

    public function test_budget_assistant_service_uses_the_helper(): void
    {
        $this->fakeGemini('{"projected_cost":5000,"budget_sections":[]}');

        $similarity = Mockery::mock(ProjectSimilarityService::class);
        $similarity->shouldReceive('findSimilar')->andReturn(collect());
        $this->app->instance(ProjectSimilarityService::class, $similarity);

        app(BudgetAssistantService::class)->simulate('LED mast hockey veld verlichting', 'Sport', '2400');

        $this->assertWentThroughTheHelper();
    }

    public function test_budget_simulation_job_uses_the_helper_and_caches_the_text(): void
    {
        $this->fakeGemini('analysis text');

        $job = new GenerateBudgetSimulationJob(['zipcode' => '2400', 'category' => 'Sport'], 'nl', 'cla732-job');
        app()->call([$job, 'handle']);

        $this->assertSame('analysis text', Cache::get('cla732-job'));
        $this->assertWentThroughTheHelper();
    }

    public function test_technician_analysis_service_uses_the_helper(): void
    {
        // Labor lives on the sqlsrv connection; point it at an in-memory sqlite.
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('followup_labor_analytical', function ($table): void {
            $table->string('employee_id');
            $table->date('date');
            $table->float('hours')->default(0);
            $table->string('project_id')->nullable();
        });

        $this->fakeGemini('{"archetype_label":"Solid"}');

        $result = app(TechnicianAnalysisService::class)->analyzeTechnician('emp-732', 'Jan');

        $this->assertSame('Solid', $result['archetype_label']);
        $this->assertWentThroughTheHelper();
    }
}
