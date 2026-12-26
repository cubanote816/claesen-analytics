<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
use Modules\Performance\Models\Mirror\MirrorMaterial;
use Modules\Performance\Services\AuditProjectService;
use Modules\Performance\Services\TechnicianAnalysisService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-732 T5 — (1) the endpoint is validated BEFORE the OAuth token is
 * fetched, so an unsafe URL never triggers a token exchange; (2) a non-2xx
 * response (a 3xx now that redirects are not followed) is a failure, never a
 * parsed success. CLA-773 S5: both rules now live in GeminiService, the
 * gate every consumer calls.
 */
class VertexGeminiTokenOrderTest extends TestCase
{
    use RefreshDatabase;

    private const SAFE = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'empty' => [''],
            'http scheme' => ['http://europe-west1-aiplatform.googleapis.com/v1/x:generateContent'],
        ];
    }

    private function strictAuth(): void
    {
        $auth = Mockery::mock(GoogleServiceAccountAuthService::class);
        $auth->shouldNotReceive('getAccessToken');
        $this->app->instance(GoogleServiceAccountAuthService::class, $auth);
    }

    private function fakeToken(): void
    {
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });
    }

    private function redirectWithValidBody(): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"ok":true,"archetype_label":"Hacked"}']]]]],
        ], 302, ['Location' => 'https://evil.example/x'])]);
    }

    private function sqlsrvLabor(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('followup_labor_analytical', function ($table): void {
            $table->string('employee_id');
            $table->date('date');
            $table->float('hours')->default(0);
            $table->string('project_id')->nullable();
        });
    }

    private function material(): MirrorMaterial
    {
        $material = new MirrorMaterial;
        $material->id = 993;
        $material->description = 'Test mast';
        $material->cost_price = 10;

        return $material;
    }

    private function mockSimilarity(): void
    {
        $similarity = Mockery::mock(ProjectSimilarityService::class);
        $similarity->shouldReceive('findSimilar')->andReturn(collect());
        $this->app->instance(ProjectSimilarityService::class, $similarity);
    }

    // ---- (1) endpoint before token ------------------------------------

    #[DataProvider('unsafeUrls')]
    public function test_gemini_service_validates_before_fetching_the_token(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->strictAuth();
        Http::fake();

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_audit_project_service_validates_before_fetching_the_token(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->strictAuth();
        Http::fake();

        $result = app(AuditProjectService::class)->auditProject(['category' => 'Sport', 'invoiced' => 100], [
            'total_profit' => 1, 'margin' => 2, 'meta_labor' => 3, 'efficiency_score' => 4,
        ]);

        $this->assertSame('Audit mislukt: API Fout.', $result['user_display']);
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_material_intelligence_service_validates_before_fetching_the_token(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->strictAuth();
        Http::fake();

        $this->assertFalse(app(MaterialIntelligenceService::class)->learn($this->material()));
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_budget_assistant_service_validates_before_fetching_the_token(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->strictAuth();
        $this->mockSimilarity();
        Http::fake();

        $result = app(BudgetAssistantService::class)->simulate('LED mast hockey veld verlichting', 'Sport', '2400');

        $this->assertTrue($result['is_fallback']);
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_budget_simulation_job_validates_before_fetching_the_token(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->strictAuth();
        Http::fake();

        $job = new GenerateBudgetSimulationJob(['zipcode' => '2400', 'category' => 'Sport'], 'nl', 'cla732-order');
        app()->call([$job, 'handle']);

        $this->assertSame('Error during analysis execution.', Cache::get('cla732-order'));
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_technician_analysis_service_validates_before_fetching_the_token(string $url): void
    {
        config(['services.gemini.url' => $url]);
        $this->sqlsrvLabor();
        $this->strictAuth();
        Http::fake();

        $result = app(TechnicianAnalysisService::class)->analyzeTechnician('emp-732-order', 'Jan');

        $this->assertSame('Unknown', $result['archetype_label']);
        Http::assertNothingSent();
    }

    // ---- (2) a 3xx is a failure ----------------------------------------

    public function test_gemini_service_treats_a_redirect_as_a_failure(): void
    {
        config(['services.gemini.url' => self::SAFE]);
        $this->fakeToken();
        $this->redirectWithValidBody();

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));
    }

    public function test_audit_project_service_treats_a_redirect_as_a_failure(): void
    {
        config(['services.gemini.url' => self::SAFE]);
        $this->fakeToken();
        $this->redirectWithValidBody();

        $result = app(AuditProjectService::class)->auditProject(['category' => 'Sport', 'invoiced' => 100], [
            'total_profit' => 1, 'margin' => 2, 'meta_labor' => 3, 'efficiency_score' => 4,
        ]);

        $this->assertSame('Audit mislukt: API Fout.', $result['user_display']);
    }

    public function test_material_intelligence_service_treats_a_redirect_as_a_failure(): void
    {
        config(['services.gemini.url' => self::SAFE]);
        $this->fakeToken();
        $this->redirectWithValidBody();

        $material = $this->material();

        $this->assertFalse(app(MaterialIntelligenceService::class)->learn($material));
        $this->assertNull($material->category_ai);
    }

    public function test_budget_assistant_service_treats_a_redirect_as_a_failure(): void
    {
        config(['services.gemini.url' => self::SAFE]);
        $this->fakeToken();
        $this->mockSimilarity();
        $this->redirectWithValidBody();

        $result = app(BudgetAssistantService::class)->simulate('LED mast hockey veld verlichting', 'Sport', '2400');

        $this->assertTrue($result['is_fallback']);
    }

    public function test_budget_simulation_job_treats_a_redirect_as_a_failure(): void
    {
        config(['services.gemini.url' => self::SAFE]);
        $this->fakeToken();
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'PARSED-AS-SUCCESS']]]]],
        ], 302, ['Location' => 'https://evil.example/x'])]);

        $job = new GenerateBudgetSimulationJob(['zipcode' => '2400', 'category' => 'Sport'], 'nl', 'cla732-302');
        app()->call([$job, 'handle']);

        $this->assertSame('Error during analysis execution.', Cache::get('cla732-302'));
    }

    public function test_technician_analysis_service_treats_a_redirect_as_a_failure(): void
    {
        config(['services.gemini.url' => self::SAFE]);
        $this->sqlsrvLabor();
        $this->fakeToken();
        $this->redirectWithValidBody();

        $result = app(TechnicianAnalysisService::class)->analyzeTechnician('emp-732-302', 'Jan');

        $this->assertSame('Unknown', $result['archetype_label']);
    }
}
