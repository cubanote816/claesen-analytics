<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Jobs\GenerateBudgetSimulationJob;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Models\OfferSimulation;
use Modules\Intelligence\Services\BudgetAssistantService;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\MaterialIntelligenceService;
use Modules\Intelligence\Services\ProjectSimilarityService;
use Modules\Performance\Models\Mirror\MirrorMaterial;
use Tests\TestCase;

/**
 * CLA-702: Intelligence callers (material brain, budget assistant, budget job)
 * go through GeminiService and keep their behavior.
 */
final class GeminiCallersTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/models/gemini-2.5-flash:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.url' => self::URL]);
        Sleep::fake();
        Http::preventStrayRequests();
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

    private function material(): MirrorMaterial
    {
        // `tags` has no array cast on MirrorMaterial (pre-existing), so a real
        // save of the AI tag list would fail; cast it here to test the flow.
        $material = new class extends MirrorMaterial
        {
            protected $casts = ['tags' => 'array', 'cost_price' => 'float'];
        };
        $material->id = 1;
        $material->description = 'LED mast 12m';
        $material->cost_price = 100;

        return $material;
    }

    // --- C: MaterialIntelligenceService -------------------------------------

    public function test_material_learn_stores_ai_classification(): void
    {
        $this->token();
        Http::fake([self::URL => Http::sequence()
            ->pushFailedConnection('blip')
            ->push($this->answer('{"category_ai":"Masten","tags":["LED","buiten"]}'))]);

        $material = $this->material();
        $learned = app(MaterialIntelligenceService::class)->learn($material);

        $this->assertTrue($learned);
        $this->assertSame('Masten', $material->category_ai);
        $this->assertSame(['LED', 'buiten'], $material->tags);
        Http::assertSent(fn (Request $r) => ! isset($r->data()['generationConfig'])
            && ! isset($r->data()['system_instruction'])
            && ! isset($r->data()['systemInstruction']));
    }

    public function test_material_learn_returns_false_on_http_failure(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response('boom', 500)]);

        $this->assertFalse(app(MaterialIntelligenceService::class)->learn($this->material()));
        Http::assertSentCount(1);
    }

    public function test_material_learn_returns_false_without_token(): void
    {
        $this->token(null);
        Http::fake();

        $this->assertFalse(app(MaterialIntelligenceService::class)->learn($this->material()));
        Http::assertNothingSent();
    }

    // --- D: BudgetAssistantService ------------------------------------------

    private function budgetService(): BudgetAssistantService
    {
        $this->mock(ProjectSimilarityService::class, function ($mock): void {
            $mock->shouldReceive('findSimilar')->andReturn(new Collection);
        });

        return app(BudgetAssistantService::class);
    }

    private const DESCRIPTION = 'LED sportveld verlichting hockey met masten';

    public function test_budget_assistant_sends_system_instruction_and_returns_ai_result(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer(json_encode([
            'projected_cost' => 120000,
            'breakdown' => ['MATERIEEL (E)' => 0],
            'budget_sections' => [],
        ])))]);

        $result = $this->budgetService()->simulate(self::DESCRIPTION, 'Sport', '2490');

        $this->assertFalse($result['is_fallback']);
        $this->assertSame(120000, $result['projected_cost']);
        $this->assertSame(1, OfferSimulation::count());
        Http::assertSent(function (Request $r): bool {
            $body = $r->data();

            return ($body['generationConfig'] ?? []) === ['temperature' => 0.1]
                && str_contains($body['systemInstruction']['parts'][0]['text'] ?? '', 'Lead Architect')
                && str_contains($body['contents'][0]['parts'][0]['text'], 'TECHNISCH ADN');
        });
    }

    public function test_budget_assistant_falls_back_on_http_failure_without_saving(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response('boom', 500)]);

        $result = $this->budgetService()->simulate(self::DESCRIPTION, 'Sport', '2490');

        $this->assertTrue($result['is_fallback']);
        $this->assertSame(5000, $result['projected_cost']);
        $this->assertSame(0, OfferSimulation::count());
        Http::assertSentCount(1);
    }

    public function test_budget_assistant_falls_back_without_token(): void
    {
        $this->token(null);
        Http::fake();
        Log::spy();

        $result = $this->budgetService()->simulate(self::DESCRIPTION, 'Sport', '2490');

        $this->assertTrue($result['is_fallback']);
        $this->assertSame(0, OfferSimulation::count());
        Http::assertNothingSent();
        // The no-token path returns the full-context fallback before the generic "Gemini Error" handler runs.
        Log::shouldNotHaveReceived('error', fn (string $message): bool => str_starts_with($message, 'Gemini Error'));
    }

    // --- E: GenerateBudgetSimulationJob -------------------------------------

    private function runJob(): void
    {
        (new GenerateBudgetSimulationJob(['zipcode' => '2490', 'category' => 'Sport'], 'en', 'job-key'))
            ->handle(app(TextGenerationManager::class));
    }

    public function test_budget_job_caches_plain_text_analysis(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer('Low risk.'))]);

        $this->runJob();

        $this->assertSame('Low risk.', Cache::get('job-key'));
        Http::assertSent(fn (Request $r) => ($r->data()['generationConfig']['temperature'] ?? null) === 0.1
            && ! isset($r->data()['system_instruction']));
    }

    public function test_budget_job_caches_error_when_answer_is_missing(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response(['candidates' => []])]);

        $this->runJob();

        // generateContent() throws on empty answer (unlike the old generateText() null path).
        $this->assertSame('Error during analysis execution.', Cache::get('job-key'));
    }

    public function test_budget_job_caches_a_fixed_error_on_http_failure(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response('boom', 500)]);

        $this->runJob();

        // CLA-773 (S5): a fixed text, never the exception message.
        $this->assertSame('Error during analysis execution.', Cache::get('job-key'));
        Http::assertSentCount(1);
    }

    // --- CLA-703: each caller attributes its usage event to its feature ------

    public function test_material_learn_records_the_material_brain_feature(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer('{"category_ai":"Masten","tags":["LED"]}'))]);

        app(MaterialIntelligenceService::class)->learn($this->material());

        $this->assertSame(AiFeature::MaterialBrain, AiUsageEvent::query()->sole()->feature);
    }

    public function test_budget_assistant_records_the_budget_assistant_feature(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer(json_encode([
            'projected_cost' => 1, 'breakdown' => [], 'budget_sections' => [],
        ])))]);

        $this->budgetService()->simulate(self::DESCRIPTION, 'Sport', '2490');

        $this->assertSame(AiFeature::BudgetAssistant, AiUsageEvent::query()->sole()->feature);
    }

    public function test_budget_job_records_the_budget_simulation_feature(): void
    {
        $this->token();
        Http::fake([self::URL => Http::response($this->answer('Low risk.'))]);

        $this->runJob();

        $this->assertSame(AiFeature::BudgetSimulation, AiUsageEvent::query()->sole()->feature);
    }
}
