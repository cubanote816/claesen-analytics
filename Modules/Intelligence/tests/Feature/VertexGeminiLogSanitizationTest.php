<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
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
use Modules\Performance\Models\Mirror\MirrorMaterial;
use Modules\Performance\Services\AuditProjectService;
use Modules\Performance\Services\ProjectStrategyService;
use Modules\Performance\Services\TechnicianAnalysisService;
use Tests\TestCase;

/**
 * CLA-732 S7 — the six legacy consumers log only the HTTP status and the
 * exception class, never a response body or an exception message; the job
 * also caches nothing that carries either. CLA-773 S5: the sanitizing now
 * lives in GeminiService; the consumers inherit it, and an unexpected error
 * caught by a consumer itself is logged by its class only (never its message).
 */
class VertexGeminiLogSanitizationTest extends TestCase
{
    use RefreshDatabase;

    private const BODY = 'secret-body-xyz';

    private const MESSAGE = 'secret-msg-xyz';

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['services.gemini.url' => self::URL]);
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });

        $this->logged = [];
        $capture = function (...$arguments): void {
            $this->logged[] = (string) json_encode($arguments);
        };
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
            Log::shouldReceive($level)->zeroOrMoreTimes()->andReturnUsing($capture);
        }
    }

    private function failWithBody(): void
    {
        Http::fake(['*' => Http::response(self::BODY, 500)]);
    }

    private function failWithException(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException(self::MESSAGE)]);
    }

    private function assertNothingSecretLogged(): void
    {
        $all = implode("\n", $this->logged);

        $this->assertStringNotContainsString(self::BODY, $all);
        $this->assertStringNotContainsString(self::MESSAGE, $all);
    }

    public function test_gemini_service_logs_neither_body_nor_message(): void
    {
        $this->failWithBody();
        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('p'));
        $this->assertNotSame([], $this->logged);
        $this->assertStringContainsString('500', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();

        $this->logged = [];
        $this->failWithException();
        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('p'));
        $this->assertNotSame([], $this->logged);
        $this->assertStringContainsString('ConnectionException', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();
    }

    public function test_audit_project_service_logs_neither_body_nor_message(): void
    {
        $call = fn () => app(AuditProjectService::class)->auditProject(['category' => 'Sport', 'invoiced' => 100], [
            'total_profit' => 1, 'margin' => 2, 'meta_labor' => 3, 'efficiency_score' => 4,
        ]);

        $this->failWithBody();
        $this->assertSame('Audit mislukt: API Fout.', $call()['user_display']);
        $this->assertStringContainsString('500', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();

        $this->logged = [];
        $this->failWithException();
        $this->assertSame('Audit mislukt: Systeemfout tijdens de audit.', $call()['user_display']);
        $this->assertStringContainsString('ConnectionException', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();
    }

    public function test_technician_analysis_service_logs_neither_body_nor_message(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('followup_labor_analytical', function ($table): void {
            $table->string('employee_id');
            $table->date('date');
            $table->float('hours')->default(0);
            $table->string('project_id')->nullable();
        });

        $this->failWithBody();
        $this->assertSame('Unknown', app(TechnicianAnalysisService::class)->analyzeTechnician('emp-a', 'Jan')['archetype_label']);
        $this->assertStringContainsString('500', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();

        $this->logged = [];
        $this->failWithException();
        $this->assertSame('Unknown', app(TechnicianAnalysisService::class)->analyzeTechnician('emp-b', 'Jan')['archetype_label']);
        $this->assertStringContainsString('ConnectionException', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();
    }

    public function test_budget_assistant_service_logs_neither_body_nor_message(): void
    {
        $similarity = Mockery::mock(ProjectSimilarityService::class);
        $similarity->shouldReceive('findSimilar')->andReturn(collect());
        $this->app->instance(ProjectSimilarityService::class, $similarity);

        // The body failure is not logged today (falls through to the fallback); the exception path is.
        $this->failWithBody();
        $this->assertTrue(app(BudgetAssistantService::class)->simulate('LED mast hockey veld verlichting', 'Sport', '2400')['is_fallback']);
        $this->assertNothingSecretLogged();

        $this->logged = [];
        $this->failWithException();
        $this->assertTrue(app(BudgetAssistantService::class)->simulate('LED mast hockey veld verlichting', 'Sport', '2400')['is_fallback']);
        $this->assertStringContainsString('ConnectionException', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();
    }

    public function test_material_intelligence_service_logs_neither_body_nor_message(): void
    {
        $material = new MirrorMaterial;
        $material->id = 993;
        $material->description = 'Test mast';
        $material->cost_price = 10;

        $this->failWithException();
        $this->assertFalse(app(MaterialIntelligenceService::class)->learn($material));
        $this->assertStringContainsString('ConnectionException', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();

        $this->logged = [];
        $this->failWithBody();
        $this->assertFalse(app(MaterialIntelligenceService::class)->learn($material));
        $this->assertNothingSecretLogged();
    }

    public function test_budget_simulation_job_logs_and_caches_neither_body_nor_message(): void
    {
        $run = function (string $key): void {
            app()->call([new GenerateBudgetSimulationJob(['zipcode' => '2400', 'category' => 'Sport'], 'nl', $key), 'handle']);
        };

        $this->failWithBody();
        $run('job-body');
        $this->assertStringContainsString('500', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();
        $this->assertSame('Error during analysis execution.', Cache::get('job-body'));

        $this->logged = [];
        $this->failWithException();
        $run('job-msg');
        $this->assertStringContainsString('ConnectionException', implode("\n", $this->logged));
        $this->assertNothingSecretLogged();
        $this->assertSame('Error during analysis execution.', Cache::get('job-msg'));
    }

    /**
     * CLA-773 S5: an error raised inside a consumer's AI path that is NOT the
     * gate's sanitized GeminiProviderException (a database or decoding error,
     * for example) can carry data in its message. The consumer logs its class
     * only, and the budget job caches a fixed text.
     */
    public function test_an_unexpected_error_inside_a_consumer_is_logged_by_its_class_only(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('followup_labor_analytical', function ($table): void {
            $table->string('employee_id');
            $table->date('date');
            $table->float('hours')->default(0);
            $table->string('project_id')->nullable();
        });
        Schema::connection('sqlsrv')->create('project', function ($table): void {
            $table->string('id')->primary();
            $table->string('name')->nullable();
            $table->string('descr')->nullable();
            $table->string('relation_id')->nullable();
        });
        DB::connection('sqlsrv')->table('project')->insert(['id' => 'P1', 'name' => 'Client', 'descr' => 'Pitch']);

        $similarity = Mockery::mock(ProjectSimilarityService::class);
        $similarity->shouldReceive('findSimilar')->andReturn(collect());
        $this->app->instance(ProjectSimilarityService::class, $similarity);

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('generateText', 'generateStructuredResponse', 'generateContent')
            ->andThrow(new \RuntimeException(self::MESSAGE));
        $this->app->instance(GeminiService::class, $gemini);

        $material = new MirrorMaterial;
        $material->id = 994;
        $material->description = 'Test mast';
        $material->cost_price = 10;

        $consumers = [
            'audit' => fn () => app(AuditProjectService::class)->auditProject(['category' => 'Sport', 'invoiced' => 100], [
                'total_profit' => 1, 'margin' => 2, 'meta_labor' => 3, 'efficiency_score' => 4,
            ]),
            'technician' => fn () => app(TechnicianAnalysisService::class)->analyzeTechnician('emp-x', 'Jan'),
            'budget assistant' => fn () => app(BudgetAssistantService::class)->simulate('LED mast hockey veld verlichting', 'Sport', '2400'),
            'material' => fn () => app(MaterialIntelligenceService::class)->learn($material),
            'budget job' => fn () => app()->call([new GenerateBudgetSimulationJob(['zipcode' => '2400', 'category' => 'Sport'], 'nl', 'job-unexpected'), 'handle']),
            'project strategy' => fn () => app(ProjectStrategyService::class)->generateSwotAnalysis('P1'),
        ];

        foreach ($consumers as $name => $call) {
            $this->logged = [];
            $call();

            $this->assertStringContainsString('RuntimeException', implode("\n", $this->logged), $name);
            $this->assertNothingSecretLogged();
        }

        $this->assertSame('Error during analysis execution.', Cache::get('job-unexpected'));
    }
}
