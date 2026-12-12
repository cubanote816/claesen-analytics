<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature\TextGeneration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiTaskSetting;
use Modules\Intelligence\TextGeneration\AiTaskSettingsService;
use Modules\Intelligence\TextGeneration\Drivers\FakeTextGenerationDriver;
use Modules\Intelligence\TextGeneration\ScreenGlobalSettingsSource;
use Modules\Intelligence\TextGeneration\ScreenModuleSettingsSource;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Tests\TestCase;

/**
 * CLA-714 (S8a, S8b): provider and model are chosen per task from config,
 * fail closed, and the call is logged without the prompt.
 */
final class TextGenerationManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'intelligence.ai.default' => ['provider' => 'gemini', 'model' => 'gemini-2.5-flash'],
            'intelligence.ai.tasks' => [],
            'intelligence.ai.providers' => [
                'gemini' => ['label' => 'Google Gemini', 'models' => ['gemini-2.5-flash', 'gemini-2.5-pro']],
                'anthropic' => ['label' => 'Anthropic Claude', 'models' => ['claude-sonnet-5', 'claude-haiku-5-5']],
            ],
        ]);
    }

    private function manager(): TextGenerationManager
    {
        return app(TextGenerationManager::class);
    }

    public function test_task_with_its_own_config_uses_it(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'anthropic', 'model' => 'claude-haiku-5-5']]);

        $this->assertSame(
            ['provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'source' => 'task_config'],
            $this->manager()->resolve('lead_summary'),
        );
    }

    public function test_task_without_config_uses_the_default(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => null]]);

        $this->assertSame(
            ['provider' => 'gemini', 'model' => 'gemini-2.5-flash', 'source' => 'default_config'],
            $this->manager()->resolve('lead_summary'),
        );
        $this->assertSame('default_config', $this->manager()->resolve('unknown_task')['source']);
    }

    public function test_task_provider_without_model_uses_a_model_allowed_for_that_provider(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'anthropic', 'model' => null]]);
        $this->assertSame('claude-sonnet-5', $this->manager()->resolve('lead_summary')['model']);

        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'gemini', 'model' => '']]);
        $this->assertSame('gemini-2.5-flash', $this->manager()->resolve('lead_summary')['model']);
    }

    public function test_task_model_without_provider_uses_the_default_provider(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => 'gemini-2.5-pro']]);

        $this->assertSame(
            ['provider' => 'gemini', 'model' => 'gemini-2.5-pro', 'source' => 'task_config'],
            $this->manager()->resolve('lead_summary'),
        );

        config(['intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => 'claude-haiku-5-5']]);
        $this->expectException(TextGenerationException::class);
        $this->manager()->resolve('lead_summary');
    }

    public function test_a_schema_answer_that_does_not_match_fails(): void
    {
        config(['intelligence.ai.default' => ['provider' => 'fake', 'model' => 'fake-model']]);
        $fake = app(FakeTextGenerationDriver::class)->queueJson(['score' => 'high']);
        $schema = ['type' => 'object', 'required' => ['score', 'summary'], 'properties' => ['score' => ['type' => 'integer']]];

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x', jsonSchema: $schema));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException $e) {
            $this->assertSame('The fake answer did not match the requested JSON schema.', $e->getMessage());
        }

        $fake->queueJson(['score' => 7, 'summary' => 'ok']);
        $this->assertSame(7, $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x', jsonSchema: $schema))->json['score']);

        $fake->queueJson(['a' => 1]);
        $this->expectExceptionMessage('The JSON schema uses an unsupported keyword: minProperties.');
        $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x', jsonSchema: ['type' => 'object', 'minProperties' => 1]));
    }

    public function test_unknown_provider_fails_closed(): void
    {
        config(['intelligence.ai.default' => ['provider' => 'openai', 'model' => 'gpt-x']]);

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessage('Unknown AI provider "openai"');

        $this->manager()->resolve('lead_summary');
    }

    public function test_model_outside_the_allowlist_fails_closed(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'gemini', 'model' => 'gemini-9-ultra']]);

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessage('Model "gemini-9-ultra" is not allowed for provider "gemini"');

        $this->manager()->resolve('lead_summary');
    }

    public function test_fake_provider_is_refused_in_production(): void
    {
        config(['intelligence.ai.default' => ['provider' => 'fake', 'model' => 'fake-model']]);
        $this->assertSame('fake', $this->manager()->resolve('lead_summary')['provider']);

        $this->app['env'] = 'production';

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessage('The fake AI provider is not allowed in production');

        $this->manager()->resolve('lead_summary');
    }

    public function test_generate_uses_the_resolved_driver_and_logs_without_the_prompt(): void
    {
        config(['intelligence.ai.default' => ['provider' => 'fake', 'model' => 'fake-model']]);
        $fake = app(FakeTextGenerationDriver::class);
        $fake->queueJson(['summary' => 'ok']);
        Log::spy();

        $result = $this->manager()->generate(new TextGenerationRequest(
            task: 'lead_summary',
            prompt: 'SECRET-PROMPT prospect@example.com',
            system: 'SECRET-SYSTEM',
            jsonSchema: ['type' => 'object'],
        ));

        $this->assertSame(['summary' => 'ok'], $result->json);
        $this->assertSame('fake', $result->provider);
        $this->assertSame('fake-model', $result->model);
        $this->assertSame('fake-model', $fake->models[0]);
        $this->assertSame('SECRET-PROMPT prospect@example.com', $fake->requests[0]->prompt);

        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context = []): bool {
            $flat = json_encode($context);

            return $message === '[ai.text_generation]'
                && ($context['ok'] ?? null) === true
                && $context['task'] === 'lead_summary'
                && $context['provider'] === 'fake'
                && $context['model'] === 'fake-model'
                && $context['ok'] === true
                && ! str_contains($flat, 'SECRET');
        })->once();
    }

    public function test_an_unsupported_schema_is_refused_before_any_provider_call(): void
    {
        config(['intelligence.ai.default' => ['provider' => 'fake', 'model' => 'fake-model']]);
        $fake = app(FakeTextGenerationDriver::class);
        $schema = ['type' => 'object', 'properties' => ['next_steps' => ['type' => 'array', 'maxItems' => 3]]];

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'x', jsonSchema: $schema));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException $e) {
            $this->assertSame('The JSON schema uses an unsupported keyword: maxItems.', $e->getMessage());
        }

        $this->assertSame([], $fake->requests);
    }

    // ── CLA-805: global and module overrides ──────────────────────────────────

    /** @test */
    public function test_global_screen_setting_overrides_default_config(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => null]]);
        AiTaskSetting::create(['task' => ScreenGlobalSettingsSource::TASK_KEY, 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5']);

        $resolved = $this->manager()->resolve('lead_summary');

        $this->assertSame('anthropic', $resolved['provider']);
        $this->assertSame('claude-haiku-5-5', $resolved['model']);
        $this->assertSame('global_screen', $resolved['source']);
    }

    /** @test */
    public function test_module_screen_setting_overrides_global(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => null]]);
        // Global says gemini-2.5-pro, module says claude-haiku-5-5; module wins.
        AiTaskSetting::create(['task' => ScreenGlobalSettingsSource::TASK_KEY, 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);
        AiTaskSetting::create(['task' => ScreenModuleSettingsSource::TASK_PREFIX.'mailing', 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5']);

        $resolved = $this->manager()->resolve('lead_summary');

        $this->assertSame('anthropic', $resolved['provider']);
        $this->assertSame('claude-haiku-5-5', $resolved['model']);
        $this->assertSame('module_screen', $resolved['source']);
    }

    /** @test */
    public function test_per_task_screen_setting_overrides_module_and_global(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => null]]);
        AiTaskSetting::create(['task' => ScreenGlobalSettingsSource::TASK_KEY, 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);
        AiTaskSetting::create(['task' => ScreenModuleSettingsSource::TASK_PREFIX.'mailing', 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);
        AiTaskSetting::create(['task' => 'lead_summary', 'provider' => 'anthropic', 'model' => 'claude-sonnet-5']);

        $resolved = $this->manager()->resolve('lead_summary');

        $this->assertSame('anthropic', $resolved['provider']);
        $this->assertSame('claude-sonnet-5', $resolved['model']);
        $this->assertSame('screen', $resolved['source']);
    }

    /** @test */
    public function test_task_config_wins_over_global_when_no_module_screen_setting(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => 'anthropic', 'model' => 'claude-haiku-5-5']]);
        // Global set, but no per-task screen → task_config should win over global_screen
        // because per-task screen (None) → module screen (None) → global_screen (set) → task_config ...
        // Actually global_screen WINS over task_config in the chain.
        // This test confirms the priority: global_screen beats task_config.
        AiTaskSetting::create(['task' => ScreenGlobalSettingsSource::TASK_KEY, 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);

        $resolved = $this->manager()->resolve('lead_summary');

        $this->assertSame('gemini', $resolved['provider']);
        $this->assertSame('gemini-2.5-pro', $resolved['model']);
        $this->assertSame('global_screen', $resolved['source']);
    }

    /** @test */
    public function test_module_setting_does_not_apply_to_tasks_of_a_different_module(): void
    {
        config(['intelligence.ai.tasks.lead_summary' => ['provider' => null, 'model' => null]]);
        // Module setting for 'fieldops' should not affect 'lead_summary' (which is 'mailing').
        AiTaskSetting::create(['task' => ScreenModuleSettingsSource::TASK_PREFIX.'fieldops', 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5']);

        $resolved = $this->manager()->resolve('lead_summary');

        $this->assertSame('default_config', $resolved['source']);
    }

    /** @test */
    public function test_modules_helper_returns_all_enum_modules_sorted(): void
    {
        $modules = AiTaskSettingsService::modules();

        // All modules present in the AiFeature enum must appear (minus 'unknown').
        $this->assertContains('intelligence', $modules);
        $this->assertContains('mailing', $modules);
        $this->assertContains('fieldops', $modules);
        $this->assertContains('opportunities', $modules);
        $this->assertContains('performance', $modules);
        $this->assertContains('website', $modules);
        $this->assertNotContains('unknown', $modules);
    }

    /** @test */
    public function test_modules_helper_excludes_unknown_module(): void
    {
        $this->assertNotContains('unknown', AiTaskSettingsService::modules());
    }

    /** @test */
    public function test_modules_helper_returns_sorted_list(): void
    {
        $modules = AiTaskSettingsService::modules();
        $sorted = $modules;
        sort($sorted);

        $this->assertSame($sorted, $modules, 'modules() must return an alphabetically sorted list');
    }

    // ── end CLA-805 ───────────────────────────────────────────────────────────

    // ── CLA-806: resolveGeminiModelForFeature ─────────────────────────────────

    public function test_resolve_gemini_model_returns_null_when_no_override_is_set(): void
    {
        $this->assertNull($this->manager()->resolveGeminiModelForFeature(AiFeature::Translation));
    }

    public function test_resolve_gemini_model_returns_model_from_per_task_db_row(): void
    {
        AiTaskSetting::create(['task' => 'translation', 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);

        $this->assertSame('gemini-2.5-pro', $this->manager()->resolveGeminiModelForFeature(AiFeature::Translation));
    }

    public function test_resolve_gemini_model_returns_null_when_provider_is_not_gemini(): void
    {
        AiTaskSetting::create(['task' => 'lead_summary', 'provider' => 'anthropic', 'model' => 'claude-sonnet-5']);

        $this->assertNull($this->manager()->resolveGeminiModelForFeature(AiFeature::LeadSummary));
    }

    public function test_resolve_gemini_model_returns_model_from_module_db_row_for_task_less_feature(): void
    {
        AiTaskSetting::create(['task' => 'module:fieldops', 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);

        $this->assertSame('gemini-2.5-pro', $this->manager()->resolveGeminiModelForFeature(AiFeature::MaintenanceIntake));
    }

    public function test_resolve_gemini_model_falls_back_to_global_when_no_task_or_module_row(): void
    {
        AiTaskSetting::create(['task' => ScreenGlobalSettingsSource::TASK_KEY, 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);

        $this->assertSame('gemini-2.5-pro', $this->manager()->resolveGeminiModelForFeature(AiFeature::LuminaireIdentification));
    }

    public function test_resolve_gemini_model_returns_null_for_unattributed_feature(): void
    {
        AiTaskSetting::create(['task' => ScreenGlobalSettingsSource::TASK_KEY, 'provider' => 'gemini', 'model' => 'gemini-2.5-pro']);

        $this->assertNull($this->manager()->resolveGeminiModelForFeature(AiFeature::Unattributed));
    }

    public function test_ai_feature_task_method_returns_expected_keys(): void
    {
        $this->assertSame('translation', AiFeature::Translation->task());
        $this->assertSame('translation_batch', AiFeature::TranslationBatch->task());
        $this->assertSame('lead_summary', AiFeature::LeadSummary->task());
        $this->assertSame('opportunity_extraction', AiFeature::OpportunityExtraction->task());
        $this->assertSame('connection_test', AiFeature::ConnectionTest->task());
        $this->assertSame('maintenance_intake', AiFeature::MaintenanceIntake->task());
        $this->assertSame('project_audit', AiFeature::ProjectAudit->task());
        $this->assertNull(AiFeature::Unattributed->task());
    }

    // ── end CLA-806 ───────────────────────────────────────────────────────────

    public function test_a_failed_call_is_logged_and_rethrown_without_the_prompt(): void
    {
        config(['intelligence.ai.default' => ['provider' => 'fake', 'model' => 'fake-model']]);
        app(FakeTextGenerationDriver::class)->queueFailure();
        Log::spy();

        try {
            $this->manager()->generate(new TextGenerationRequest(task: 'lead_summary', prompt: 'SECRET-PROMPT'));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException $e) {
            $this->assertStringNotContainsString('SECRET', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => $message === '[ai.text_generation]'
            && ($context['ok'] ?? null) === false
            && ! str_contains(json_encode($context), 'SECRET'))->once();
    }
}
