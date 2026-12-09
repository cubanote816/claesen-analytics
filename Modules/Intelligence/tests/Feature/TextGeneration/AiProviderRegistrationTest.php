<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature\TextGeneration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiProvider;
use Modules\Intelligence\TextGeneration\AiTaskSettingsService;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Tests\TestCase;

/**
 * CLA-811 (S1–S4): DB-registered providers appear in the manager and
 * the task settings service, and can generate text end-to-end.
 */
final class AiProviderRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function deepSeekProvider(): AiProvider
    {
        return AiProvider::create([
            'key' => 'deepseek',
            'label' => 'DeepSeek',
            'driver' => 'openai_compat',
            'base_url' => 'https://api.deepseek.com',
            'api_key_env_var' => 'DEEPSEEK_API_KEY',
            'models' => ['deepseek-chat', 'deepseek-reasoner'],
            'is_active' => true,
        ]);
    }

    public function test_active_db_provider_appears_in_provider_options(): void
    {
        $this->deepSeekProvider();

        $options = AiTaskSettingsService::providerOptions();

        $this->assertArrayHasKey('deepseek', $options);
        $this->assertSame('DeepSeek', $options['deepseek']);
    }

    public function test_inactive_db_provider_does_not_appear_in_provider_options(): void
    {
        $this->deepSeekProvider()->update(['is_active' => false]);

        $this->assertArrayNotHasKey('deepseek', AiTaskSettingsService::providerOptions());
    }

    public function test_models_returns_db_provider_models(): void
    {
        $this->deepSeekProvider();

        $this->assertSame(['deepseek-chat', 'deepseek-reasoner'], AiTaskSettingsService::models('deepseek'));
    }

    public function test_manager_validates_db_provider_and_model(): void
    {
        $this->deepSeekProvider();

        config([
            'intelligence.ai.default' => ['provider' => 'gemini', 'model' => 'gemini-2.5-flash'],
            'intelligence.ai.providers' => [
                'gemini' => ['label' => 'Gemini', 'models' => ['gemini-2.5-flash']],
            ],
        ]);

        $manager = app(TextGenerationManager::class);

        $resolved = $manager->resolve('lead_summary', skipSource: null);
        // Default is still Gemini.
        $this->assertSame('gemini', $resolved['provider']);

        // Directly validate a DB provider+model — no exception.
        $reflection = new \ReflectionMethod($manager, 'validated');
        $reflection->setAccessible(true);
        $result = $reflection->invoke($manager, 'deepseek', 'deepseek-chat', 'test');

        $this->assertSame(['provider' => 'deepseek', 'model' => 'deepseek-chat', 'source' => 'test'], $result);
    }

    public function test_manager_rejects_unknown_db_provider(): void
    {
        config([
            'intelligence.ai.default' => ['provider' => 'gemini', 'model' => 'gemini-2.5-flash'],
            'intelligence.ai.providers' => [
                'gemini' => ['label' => 'Gemini', 'models' => ['gemini-2.5-flash']],
            ],
        ]);

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessageMatches('/Unknown AI provider/');

        app(TextGenerationManager::class)->test('nonexistent_provider', 'some-model');
    }

    public function test_manager_rejects_disallowed_model_for_db_provider(): void
    {
        $this->deepSeekProvider();

        config([
            'intelligence.ai.default' => ['provider' => 'gemini', 'model' => 'gemini-2.5-flash'],
            'intelligence.ai.providers' => [
                'gemini' => ['label' => 'Gemini', 'models' => ['gemini-2.5-flash']],
            ],
        ]);

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessageMatches('/not allowed/');

        $manager = app(TextGenerationManager::class);
        $reflection = new \ReflectionMethod($manager, 'validated');
        $reflection->setAccessible(true);
        $reflection->invoke($manager, 'deepseek', 'gpt-4', 'test');
    }

    public function test_manager_generates_via_db_provider(): void
    {
        putenv('DEEPSEEK_API_KEY=ds-test-key');
        $this->deepSeekProvider();

        Http::fake([
            'https://api.deepseek.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Deep answer']]],
                'usage' => ['prompt_tokens' => 8, 'completion_tokens' => 3],
            ], 200),
        ]);

        config([
            'intelligence.ai.default' => ['provider' => 'gemini', 'model' => 'gemini-2.5-flash'],
            'intelligence.ai.providers' => [
                'gemini' => ['label' => 'Gemini', 'models' => ['gemini-2.5-flash']],
            ],
        ]);

        $result = app(TextGenerationManager::class)->test('deepseek', 'deepseek-chat');

        $this->assertSame('Deep answer', $result->text);
        $this->assertSame('deepseek', $result->provider);
        $this->assertDatabaseCount('ai_usage_events', 1);
        $this->assertDatabaseHas('ai_usage_events', ['provider' => 'openai', 'status' => 'success']);
    }
}
