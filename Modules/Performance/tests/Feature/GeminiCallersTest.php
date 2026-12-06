<?php

declare(strict_types=1);

namespace Modules\Performance\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Performance\Services\AuditProjectService;
use Modules\Performance\Services\CashFlowWatchdogService;
use Modules\Performance\Services\ProjectStrategyService;
use Modules\Performance\Services\TechnicianAnalysisService;
use Tests\TestCase;

/**
 * CLA-702: Performance callers go through GeminiService and keep their behavior.
 */
final class GeminiCallersTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/models/fake:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.url' => self::URL]);
        Sleep::fake();
        Cache::flush();
        $this->useLocalLaborTable();
        Http::preventStrayRequests();
    }

    /**
     * Labor reads from the legacy SQL Server. Never touch it from tests:
     * point that connection at an empty in-memory SQLite table instead.
     */
    private function useLocalLaborTable(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('followup_labor_analytical', function ($table): void {
            $table->string('seqnr')->primary();
            $table->string('employee_id');
            $table->string('project_id')->nullable();
            $table->dateTime('date')->nullable();
            $table->float('hours')->default(0);
        });
    }

    private function token(?string $token = 'fake-token'): void
    {
        $this->mock(GoogleServiceAccountAuthService::class, function ($mock) use ($token): void {
            $mock->shouldReceive('getAccessToken')->andReturn($token);
        });
    }

    private function answer(string $text): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]];
    }

    private function generationConfigIs(array $expected): \Closure
    {
        return fn (Request $r): bool => $r->data()['generationConfig'] === $expected
            && ! isset($r->data()['system_instruction']);
    }

    // --- A: TechnicianAnalysisService ---------------------------------------

    private const FALLBACK_PROFILE = [
        'archetype_label' => 'Unknown',
        'archetype_icon' => '❓',
        'efficiency_trend' => 'STABLE',
        'burnout_risk_score' => 0,
        'manager_insight' => 'AI analysis unavailable. Review metrics manually.',
    ];

    public function test_technician_analysis_parses_fenced_json(): void
    {
        $this->token();
        Http::fake([self::URL => Http::sequence()
            ->pushFailedConnection('blip')
            ->push($this->answer("```json\n{\"archetype_label\":\"Workhorse\",\"archetype_icon\":\"x\"}\n```"))]);

        $result = app(TechnicianAnalysisService::class)->analyzeTechnician('E1', 'Jan');

        $this->assertSame('Workhorse', $result['archetype_label']);
        Http::assertSent($this->generationConfigIs(['temperature' => 0.1, 'responseMimeType' => 'application/json']));
    }

    public function test_technician_analysis_uses_fallback_profile_on_http_failure(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response('boom', 500)]);

        $result = app(TechnicianAnalysisService::class)->analyzeTechnician('E2', 'Piet');

        $this->assertSame(self::FALLBACK_PROFILE, $result);
        Http::assertSentCount(1);
    }

    public function test_technician_analysis_uses_fallback_profile_without_token(): void
    {
        $this->token(null);
        Http::fake();

        $result = app(TechnicianAnalysisService::class)->analyzeTechnician('E3', 'Kris');

        $this->assertSame(self::FALLBACK_PROFILE, $result);
        Http::assertNothingSent();
    }

    // --- B: AuditProjectService ---------------------------------------------

    private const DATA = ['category' => 'Sport', 'invoiced' => 1000];

    private const METRICS = ['total_profit' => 10, 'margin' => 1, 'meta_labor' => 5, 'efficiency_score' => 50];

    public function test_audit_project_returns_parsed_json(): void
    {
        $this->token();
        Http::fake([self::URL => Http::sequence()
            ->pushFailedConnection('blip')
            ->push($this->answer("```json\n{\"user_display\":\"ok\"}\n```"))]);

        $result = app(AuditProjectService::class)->auditProject(self::DATA, self::METRICS);

        $this->assertSame(['user_display' => 'ok'], $result);
        Http::assertSent($this->generationConfigIs(['temperature' => 0.1, 'responseMimeType' => 'application/json']));
    }

    public function test_audit_project_reports_api_error_on_http_failure(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response('boom', 500)]);

        $result = app(AuditProjectService::class)->auditProject(self::DATA, self::METRICS);

        $this->assertSame('Audit mislukt: API Fout.', $result['user_display']);
        Http::assertSentCount(1);
    }

    public function test_audit_project_reports_api_error_without_token(): void
    {
        $this->token(null);
        Http::fake();

        $result = app(AuditProjectService::class)->auditProject(self::DATA, self::METRICS);

        $this->assertSame('Audit mislukt: API Fout.', $result['user_display']);
        Http::assertNothingSent();
    }

    public function test_audit_project_reports_system_error_on_transport_failure(): void
    {
        $this->token();
        Http::fake([self::URL => Http::sequence()->pushFailedConnection('down')->pushFailedConnection('down')]);

        $result = app(AuditProjectService::class)->auditProject(self::DATA, self::METRICS);

        $this->assertSame('Audit mislukt: Systeemfout tijdens de audit.', $result['user_display']);
    }

    // --- CLA-703: each caller attributes its usage event to its feature ------

    public function test_technician_analysis_records_the_technician_archetype_feature(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer('{"archetype_label":"Workhorse"}'))]);

        app(TechnicianAnalysisService::class)->analyzeTechnician('E1', 'Jan');

        $this->assertSame(AiFeature::TechnicianArchetype, AiUsageEvent::query()->sole()->feature);
    }

    public function test_audit_project_records_the_legacy_project_audit_feature(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer('{"user_display":"ok"}'))]);

        app(AuditProjectService::class)->auditProject(self::DATA, self::METRICS);

        $this->assertSame(AiFeature::ProjectAuditLegacy, AiUsageEvent::query()->sole()->feature);
    }

    public function test_cash_flow_watchdog_records_the_cash_flow_watchdog_feature(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer('{"risky_projects":[]}'))]);
        $method = new \ReflectionMethod(CashFlowWatchdogService::class, 'buildAndSendStructuredPrompt');

        $method->invoke(app(CashFlowWatchdogService::class), collect([
            ['id' => 'P1', 'name' => 'N', 'client_name' => null, 'wip' => 3000.0, 'stale_days' => 40, 'risk_level' => 'MEDIUM'],
        ]));

        $this->assertSame(AiFeature::CashFlowWatchdog, AiUsageEvent::query()->sole()->feature);
    }

    public function test_project_strategy_records_the_project_strategy_feature(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer('{"user_summary":"s"}'))]);
        Schema::connection('sqlsrv')->create('project', function ($table): void {
            $table->string('id')->primary();
            $table->string('name')->nullable();
            $table->string('descr')->nullable();
            $table->string('relation_id')->nullable();
        });
        DB::connection('sqlsrv')->table('project')->insert(['id' => 'P1', 'name' => 'Client', 'descr' => 'Pitch']);

        $result = app(ProjectStrategyService::class)->generateSwotAnalysis('P1');

        $this->assertTrue($result['success']);
        $this->assertSame(AiFeature::ProjectStrategy, AiUsageEvent::query()->sole()->feature);
    }
}
