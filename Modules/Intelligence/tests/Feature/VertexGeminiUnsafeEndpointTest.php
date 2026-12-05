<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Modules\Intelligence\Jobs\GenerateBudgetSimulationJob;
use Modules\Intelligence\Services\BudgetAssistantService;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\MaterialIntelligenceService;
use Modules\Intelligence\Services\ProjectSimilarityService;
use Modules\Intelligence\Services\UnsafeVertexEndpointException;
use Modules\Intelligence\Services\VertexGeminiHttp;
use Modules\Performance\Models\Mirror\MirrorMaterial;
use Modules\Performance\Services\AuditProjectService;
use Modules\Performance\Services\TechnicianAnalysisService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-732 S6 — an endpoint that is empty, not https, carries userinfo or a
 * port, or is not a `*-aiplatform.googleapis.com` host is refused before any
 * request carrying the Bearer is built. A valid Google https host in the
 * wrong region only warns (S2). CLA-773 S5: the refusal now happens inside
 * GeminiService, so each consumer shows its usual failure result.
 */
class VertexGeminiUnsafeEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'http scheme' => ['http://europe-west1-aiplatform.googleapis.com'.self::PATH],
            'foreign host' => ['https://evil.example'.self::PATH],
            'lookalike suffix host' => ['https://europe-west1-aiplatform.googleapis.com.evil.example'.self::PATH],
            'userinfo' => ['https://user:pw@europe-west1-aiplatform.googleapis.com'.self::PATH],
            'userinfo host swap' => ['https://europe-west1-aiplatform.googleapis.com@evil.example'.self::PATH],
            'explicit port' => ['https://europe-west1-aiplatform.googleapis.com:8443'.self::PATH],
            'backslash authority trick' => ['https://evil.example\\@europe-west1-aiplatform.googleapis.com'.self::PATH],
            'no scheme' => ['europe-west1-aiplatform.googleapis.com'.self::PATH],
            'empty' => [''],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function wrongRegionUrls(): array
    {
        return [
            'us-central1' => ['https://us-central1-aiplatform.googleapis.com/v1/projects/p/locations/us-central1/publishers/google/models/m:generateContent'],
            'europe-west2' => ['https://europe-west2-aiplatform.googleapis.com/v1/projects/p/locations/europe-west2/publishers/google/models/m:generateContent'],
        ];
    }

    #[DataProvider('unsafeUrls')]
    public function test_the_helper_refuses_an_unsafe_endpoint_without_leaking_the_url(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Http::fake();

        try {
            app(VertexGeminiHttp::class)->endpoint();
            $this->fail('endpoint() must refuse an unsafe URL.');
        } catch (UnsafeVertexEndpointException $exception) {
            $this->assertInstanceOf(\RuntimeException::class, $exception);
            $this->assertNotSame('', $exception->getMessage());
            $this->assertStringNotContainsString('evil.example', $exception->getMessage());
            $this->assertStringNotContainsString('pw', $exception->getMessage());
            $this->assertStringNotContainsString('8443', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    #[DataProvider('wrongRegionUrls')]
    public function test_a_google_https_host_in_the_wrong_region_still_sends_and_logs_a_warning(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"ok":true}']]]]],
        ], 200)]);
        Log::spy();

        $result = app(GeminiService::class)->generateStructuredResponse('prompt');

        $this->assertSame(['ok' => true], $result);
        Http::assertSent(fn (Request $request): bool => $request->url() === $url
            && $request->header('Authorization') === ['Bearer fake-access-token']);
        Log::shouldHaveReceived('warning')->once();
    }

    #[DataProvider('unsafeUrls')]
    public function test_gemini_service_returns_an_empty_array_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Http::fake();

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_audit_project_service_returns_its_fallback_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Http::fake();

        $result = app(AuditProjectService::class)->auditProject(['category' => 'Sport', 'invoiced' => 100], [
            'total_profit' => 1, 'margin' => 2, 'meta_labor' => 3, 'efficiency_score' => 4,
        ]);

        $this->assertSame('Audit mislukt: API Fout.', $result['user_display']);
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_material_intelligence_service_returns_false_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Http::fake();

        $material = new MirrorMaterial;
        $material->id = 992;
        $material->description = 'Test mast';
        $material->cost_price = 10;

        $this->assertFalse(app(MaterialIntelligenceService::class)->learn($material));
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_budget_assistant_service_returns_its_fallback_simulation_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Http::fake();

        $similarity = Mockery::mock(ProjectSimilarityService::class);
        $similarity->shouldReceive('findSimilar')->andReturn(collect());
        $this->app->instance(ProjectSimilarityService::class, $similarity);

        $result = app(BudgetAssistantService::class)->simulate('LED mast hockey veld verlichting', 'Sport', '2400');

        $this->assertTrue($result['is_fallback']);
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_budget_simulation_job_caches_a_generic_error_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Http::fake();

        $job = new GenerateBudgetSimulationJob(['zipcode' => '2400', 'category' => 'Sport'], 'nl', 'cla732-unsafe');
        app()->call([$job, 'handle']);

        $this->assertSame('Error during analysis execution.', Cache::get('cla732-unsafe'));
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeUrls')]
    public function test_technician_analysis_service_returns_its_fallback_profile_and_sends_nothing(string $url): void
    {
        config(['services.gemini.url' => $url]);
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('followup_labor_analytical', function ($table): void {
            $table->string('employee_id');
            $table->date('date');
            $table->float('hours')->default(0);
            $table->string('project_id')->nullable();
        });
        Http::fake();

        $result = app(TechnicianAnalysisService::class)->analyzeTechnician('emp-732-unsafe', 'Jan');

        $this->assertSame('Unknown', $result['archetype_label']);
        Http::assertNothingSent();
    }
}
